<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Offer;

use Lohndruckerei\Mensura\Service\Calculation\CalculationResult;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\Messages;

/**
 * Inhalt eines Angebots nach docs/contract/schema/offer.schema.json (reines PHP, ohne Shopware).
 *
 * Grundlage ist ausschließlich das frisch gerechnete Ergebnis der Engine für die Kundengruppe der Sitzung
 * (nie Werte vom Client) – also genau der Preis, den `calculate` derselben Sitzung liefert. Enthält nie EK:
 * gelesen werden nur `toStoreApi()` und Namen aus dem Katalog.
 */
final class OfferBuilder
{
    /**
     * @param array{
     *     number: string,
     *     date: \DateTimeImmutable,
     *     validDays: int,
     *     language: string,
     *     currency: string,
     *     taxRate: float|null,
     *     product: array{id: string, productNumber: string, name: string},
     *     customer: array<string, mixed>|null
     * } $meta
     *
     * @return array<string, mixed>
     */
    public static function build(CalculationResult $result, Catalog $catalog, array $meta): array
    {
        if (!$result->isValid()) {
            throw new \InvalidArgumentException('Angebot nur für gültige Konfigurationen');
        }
        $messages = new Messages(str_starts_with(strtolower($meta['language']), 'en') ? 'en' : 'de');
        $api = $result->toStoreApi();
        $configuration = $api['configuration'];
        $price = $api['price'];
        $validUntil = $meta['date']->modify(\sprintf('+%d days', max(0, $meta['validDays'])));

        $position = [
            'position' => 1,
            'product' => $meta['product'],
            'material' => [
                'id' => $configuration['materialId'],
                'name' => (string) ($catalog->material($configuration['materialId'])['name'] ?? ''),
            ],
            'format' => [
                'width' => (int) $configuration['format']['width'],
                'height' => (int) $configuration['format']['height'],
                'name' => isset($configuration['format']['formatValueId'])
                    ? ($catalog->value($configuration['format']['formatValueId'])['name'] ?? null)
                    : null,
            ],
            'motifs' => (int) $configuration['motifs'],
            'perMotif' => (int) $configuration['perMotif'],
            'quantity' => (int) $price['quantity'],
            'area' => (float) $price['area'],
            'options' => self::options($api, $catalog),
            'delivery' => self::delivery($api, $catalog),
            'notes' => self::notes($configuration, $messages),
            'configuration' => $configuration,
            'total' => round((float) $price['total'], 2),
        ];

        $net = $position['total'];
        $taxes = [];
        if ($meta['taxRate'] !== null) {
            $taxes[] = ['rate' => (float) $meta['taxRate'], 'amount' => round($net * $meta['taxRate'] / 100, 2)];
        }
        $gross = round($net + array_sum(array_column($taxes, 'amount')), 2);

        return [
            'apiVersion' => 1,
            'number' => $meta['number'],
            'date' => $meta['date']->format('Y-m-d'),
            'validUntil' => $validUntil->format('Y-m-d'),
            'language' => $meta['language'],
            'currency' => $meta['currency'],
            'customer' => $meta['customer'],
            'positions' => [$position],
            'totals' => ['net' => $net, 'taxes' => $taxes, 'gross' => $gross],
            'notices' => [
                self::notice($messages, 'offer.plus_tax'),
                self::notice($messages, 'offer.plus_costs'),
                self::notice($messages, 'offer.non_binding', ['date' => $messages->date($validUntil)]),
            ],
        ];
    }

    /**
     * Gewählte Optionen in der Reihenfolge der aktiven Gruppen, ohne Format- und Lieferzeit-Gruppe.
     *
     * @param array<string, mixed> $api
     *
     * @return list<array{group: string, groupName: string, value: string, valueName: string}>
     */
    private static function options(array $api, Catalog $catalog): array
    {
        // die Engine liefert leere Optionen als Objekt (JSON {})
        $chosen = (array) ($api['configuration']['options'] ?? []);
        $order = $api['activeGroups'] ?? [];
        // Gruppen, die gewählt, aber nicht in activeGroups gemeldet sind, hinten anhängen
        foreach (array_keys($chosen) as $name) {
            if (!\in_array($name, $order, true)) {
                $order[] = $name;
            }
        }
        $groupIds = [];
        foreach ($catalog->groups() as $id => $group) {
            $groupIds[$group['technicalName']] = (string) $id;
        }
        $options = [];
        foreach ($order as $name) {
            if (!isset($chosen[$name], $groupIds[$name])) {
                continue;
            }
            $group = $catalog->group($groupIds[$name]) ?? [];
            if (\in_array($group['type'] ?? 'standard', ['format', 'delivery'], true)) {
                continue;
            }
            $valueId = $catalog->valueIdByName($groupIds[$name], (string) $chosen[$name]);
            $options[] = [
                'group' => (string) $name,
                'groupName' => (string) ($group['name'] ?? $name),
                'value' => (string) $chosen[$name],
                'valueName' => (string) ($catalog->value($valueId)['name'] ?? $chosen[$name]),
            ];
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $api
     *
     * @return array{value: string, name: string, date: string|null}
     */
    private static function delivery(array $api, Catalog $catalog): array
    {
        $value = (string) ($api['configuration']['deliveryValue'] ?? '');
        $name = $value;
        foreach ($catalog->groups() as $groupId => $group) {
            if (($group['type'] ?? null) === 'delivery') {
                $name = (string) ($catalog->value($catalog->valueIdByName((string) $groupId, $value))['name'] ?? $value);
                break;
            }
        }
        $date = null;
        foreach ($api['delivery'] ?? [] as $row) {
            if ($row['value'] === $value) {
                $date = $row['date'] ?? null;
            }
        }

        return ['value' => $value, 'name' => $name, 'date' => $date];
    }

    /**
     * Notizen der Position: Referenz des Kunden und Kommentar zur Teilung.
     *
     * @param array<string, mixed> $configuration
     *
     * @return list<array{type: string, label: string, text: string}>
     */
    private static function notes(array $configuration, Messages $messages): array
    {
        $notes = [];
        $reference = trim((string) ($configuration['reference'] ?? ''));
        if ($reference !== '') {
            $notes[] = ['type' => 'reference', 'label' => $messages->text('offer.note.reference'), 'text' => $reference];
        }
        $comment = trim((string) ($configuration['panelization']['comment'] ?? ''));
        if ($comment !== '') {
            $notes[] = ['type' => 'panelization', 'label' => $messages->text('offer.note.panelization'), 'text' => $comment];
        }

        return $notes;
    }

    /**
     * @param array<string, string> $params
     *
     * @return array{code: string, message: string}
     */
    private static function notice(Messages $messages, string $code, array $params = []): array
    {
        return ['code' => $code, 'message' => $messages->text($code, $params)];
    }
}
