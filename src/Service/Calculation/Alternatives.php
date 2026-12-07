<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

/**
 * Preise je Kachel (P1 c, P2 a; Vertrag README „Kacheln“, calculate mit `alternatives: true`):
 * - `materials[]`: Gesamtpreis der Position, wenn nur das Material wechselt – Optionen wie beim echten Wechsel im Shop
 *   (gemeinsame Werte bleiben, solange das neue Material sie anbietet, sonst `materials[].defaults`, sonst Standard der Engine),
 * - `options.<gruppe>[]`: Aufpreis je Wert der sichtbaren Auswahlgruppen gegenüber `price.total`.
 *
 * Gerechnet wird mit derselben Engine wie `price` (keine Näherung), je Möglichkeit ein Aufruf auf demselben, einmal
 * geladenen Katalog. Nicht bestellbar = `null` mit `reason` (Code des ersten Fehlers bzw. des Hinweises, mit dem die
 * Engine den Wert ersetzt hat). Nie EK, Kosten oder Marge – nur Verkaufspreise aus `toStoreApi()`.
 */
final class Alternatives
{
    public function __construct(
        private readonly PriceEngine $engine = new PriceEngine(),
        private readonly ConfiguratorBuilder $builder = new ConfiguratorBuilder(),
    ) {
    }

    /**
     * @return array{materials: list<array<string, mixed>>, options: object}|null null = Konfiguration ungültig
     */
    public function build(CalculationResult $result, Catalog $catalog, CalculationContext $context): ?array
    {
        $current = $result->toStoreApi();
        if (!$current['valid'] || !isset($current['price']['total'])) {
            return null;
        }
        $total = (float) $current['price']['total'];
        $config = $result->getConfiguration();
        // Grundlage: die normalisierte Konfiguration; Felder ohne Einfluss auf den Preis weglassen (repeatOf fragt sonst
        // je Aufruf die Datenbank)
        $base = $current['configuration'];
        $base['options'] = (array) $base['options'];
        unset($base['repeatOf'], $base['artwork'], $base['reference']);

        return [
            'materials' => $this->materials($base, $config, $catalog, $context, $total),
            'options' => (object) $this->options($base, $config, $catalog, $context, $total),
        ];
    }

    /**
     * @param array<string, mixed> $base
     *
     * @return list<array<string, mixed>>
     */
    private function materials(array $base, NormalizedConfiguration $config, Catalog $catalog, CalculationContext $context, float $total): array
    {
        $rows = [];
        foreach ($catalog->profileMaterials() as $entry) {
            $materialId = $entry['materialId'];
            if ($materialId === $config->materialId) {
                $rows[] = ['id' => $materialId, 'total' => $total];
                continue;
            }
            $request = $base;
            $request['materialId'] = $materialId;
            $request['options'] = $this->switchOptions($base['options'], $entry, $catalog);
            $api = $this->engine->calculate($request, $catalog, $context)->toStoreApi();
            $rows[] = $api['valid'] && isset($api['price']['total'])
                ? ['id' => $materialId, 'total' => (float) $api['price']['total']]
                : ['id' => $materialId, 'total' => null, 'reason' => self::firstErrorCode($api)];
        }

        return $rows;
    }

    /**
     * Optionen beim Materialwechsel wie im Shop (state.js syncOptions): ein Wert bleibt, wenn das neue Material ihn
     * anbietet; sonst die Vorbelegung des Materials (materials[].defaults, günstigster Fall); was dann noch fehlt,
     * ergänzt die Engine mit ihrem Standard.
     *
     * @param array<string, string>                                $options
     * @param array{materialId: string, calculationId: string}     $entry
     *
     * @return array<string, string>
     */
    private function switchOptions(array $options, array $entry, Catalog $catalog): array
    {
        $result = $this->builder->materialDefaults($catalog, $entry);
        foreach ($options as $groupName => $valueName) {
            $group = $catalog->groupByName((string) $groupName);
            if ($group === null || !PriceEngine::isChoiceGroup($group)) {
                // Format-Gruppe u. Ä.: unverändert weitergeben, die Engine prüft sie
                $result[$groupName] = $valueName;
                continue;
            }
            $valueId = $catalog->valueIdByName($group['id'], (string) $valueName);
            $allowed = $this->engine->allowedValues($catalog, $entry['calculationId'], $entry['materialId'], $group['id'], $catalog->profileRule($group['id'], $entry['materialId']));
            if ($valueId !== null && \in_array($valueId, $allowed, true)) {
                $result[$groupName] = $valueName;
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $base
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function options(array $base, NormalizedConfiguration $config, Catalog $catalog, CalculationContext $context, float $total): array
    {
        if (!ConfiguratorBuilder::display($catalog->profile(), $context)['showPriceHints']) {
            return [];
        }
        $groups = [];
        foreach ($config->activeGroupIds as $groupId) {
            $group = $catalog->group($groupId);
            // nur Auswahlgruppen (keine Lieferzeit, kein Format), keine Zahlenfelder, nicht bei ausgeblendeten Aufpreisen
            if ($group === null || !PriceEngine::isChoiceGroup($group) || ($group['displayType'] ?? 'select') === 'number'
                || ($group['showPriceHint'] ?? true) === false) {
                continue;
            }
            $technicalName = (string) $group['technicalName'];
            $currentValue = $config->options[$groupId] ?? null;
            $rows = [];
            $rule = $catalog->profileRule($groupId, (string) $config->materialId);
            foreach ($this->engine->allowedValues($catalog, (string) $config->calculationId, (string) $config->materialId, $groupId, $rule) as $valueId) {
                $valueName = (string) ($catalog->value($valueId)['technicalName'] ?? '');
                if ($valueId === $currentValue) {
                    $rows[] = ['value' => $valueName, 'delta' => 0.0];
                    continue;
                }
                $request = $base;
                $request['options'][$technicalName] = $valueName;
                $api = $this->engine->calculate($request, $catalog, $context)->toStoreApi();
                $taken = ((array) $api['configuration']['options'])[$technicalName] ?? null;
                if ($api['valid'] && isset($api['price']['total']) && $taken === $valueName) {
                    $rows[] = ['value' => $valueName, 'delta' => round((float) $api['price']['total'] - $total, 2)];
                } else {
                    $rows[] = ['value' => $valueName, 'delta' => null, 'reason' => $taken !== $valueName ? self::hintCode($api, 'options.' . $technicalName) : self::firstErrorCode($api)];
                }
            }
            $groups[$technicalName] = $rows;
        }

        return $groups;
    }

    /** @param array<string, mixed> $api */
    private static function firstErrorCode(array $api): string
    {
        return (string) ($api['errors'][0]['code'] ?? 'price.not_available');
    }

    /**
     * Code, mit dem die Engine den Wert ersetzt hat (z. B. option.excluded), sonst der erste Fehler.
     *
     * @param array<string, mixed> $api
     */
    private static function hintCode(array $api, string $field): string
    {
        foreach (array_merge($api['errors'], $api['hints']) as $message) {
            if (($message['field'] ?? null) === $field) {
                return (string) $message['code'];
            }
        }

        return self::firstErrorCode($api);
    }
}
