<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Cart;

use Lohndruckerei\Mensura\Service\Calculation\CalculationResult;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\PrintSpec;
use Lohndruckerei\Mensura\Service\Calculation\ShippingClass;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Baut die Warenkorbposition einer Konfiguration: normale Produktposition (`type = product`, referenziert das
 * Shopware-Produkt), Menge = Gesamtmenge der Konfiguration, Payload `ldMensura` laut INTEGRATION.md Abschnitt 1
 * plus `configuration` (normalisierte Vertragsform, daraus rechnet der CartProcessor neu) und `ldDeliveryDate`.
 * Keine Preise im Payload.
 */
final class LineItemFactory
{
    public const PAYLOAD_KEY = 'ldMensura';

    /**
     * Hinweise, die eine Abweichung von der Eingabe des Kunden melden (verworfener Bezug, ersetzte Werte usw.). Sie
     * entstehen nur bei der ersten Berechnung aus der Eingabe (cart/add); danach steht im Payload die bereinigte
     * Konfiguration, und die Neuberechnung im Warenkorb kennt die ursprüngliche Eingabe nicht mehr. Damit sie in
     * `hints` erhalten bleiben (M29-1 a), übernimmt `hints()` sie aus dem vorigen Payload – je Feld höchstens einmal,
     * ein neu berechneter Hinweis desselben Felds geht vor.
     */
    public const INPUT_HINT_CODES = [
        'repeat.dropped', 'option.replaced', 'option.reset', 'option.fixed', 'option.excluded', 'option.removed',
        'option.unknown', 'material.reset', 'format.value_reset', 'quantity.reset', 'delivery.reset',
    ];

    /** Felder eines Hinweises im Payload (calculation-result.schema.json → $defs/message) */
    private const HINT_KEYS = ['code', 'message', 'field', 'fix', 'reason', 'requested', 'taken'];

    public static function create(CalculationResult $result, Catalog $catalog): LineItem
    {
        $lineItem = new LineItem(Uuid::randomHex(), LineItem::PRODUCT_LINE_ITEM_TYPE, $catalog->productId(), self::quantity($result, $catalog));
        $lineItem->setStackable(true);
        $lineItem->setRemovable(true);
        self::applyResult($lineItem, $result, $catalog);

        return $lineItem;
    }

    /** Payload und Menge aus einer (Neu-)Berechnung setzen. */
    public static function applyResult(LineItem $lineItem, CalculationResult $result, Catalog $catalog): void
    {
        $quantity = self::quantity($result, $catalog);
        if ($lineItem->getQuantity() !== $quantity) {
            $lineItem->setQuantity($quantity);
        }
        $previous = $lineItem->getPayloadValue(self::PAYLOAD_KEY);
        $previousHints = \is_array($previous) && \is_array($previous['hints'] ?? null) ? $previous['hints'] : [];
        $lineItem->setPayloadValue(self::PAYLOAD_KEY, self::payload($result, $catalog, $previousHints));
        $deliveryDate = self::deliveryDate($result, $catalog);
        if ($deliveryDate !== null) {
            $lineItem->setPayloadValue('ldDeliveryDate', $deliveryDate);
        }
    }

    /**
     * @param array<mixed> $previousHints `hints` aus dem bisherigen Payload der Position (fehlend = [])
     *
     * @return array<string, mixed>
     */
    public static function payload(CalculationResult $result, Catalog $catalog, array $previousHints = []): array
    {
        $config = $result->getConfiguration();
        $api = $result->toStoreApi();
        $calculation = $catalog->calculation($config->calculationId) ?? [];
        $material = $catalog->material($config->materialId) ?? [];
        $options = [];
        $codes = [];
        foreach ($config->options as $groupId => $valueId) {
            $group = $catalog->group($groupId) ?? [];
            $value = $catalog->value($valueId) ?? [];
            $options[] = [
                'group' => $group['technicalName'] ?? null,
                'groupName' => $group['name'] ?? null,
                'value' => $value['technicalName'] ?? null,
                'valueName' => $value['name'] ?? null,
            ] + (isset($config->inputs[$groupId]) ? [
                // freie Eingabe (Vertrag input): geprüfter Text des Kunden, nie in der sku
                'input' => $config->inputs[$groupId],
            ] : []);
            if (!empty($value['code'])) {
                $codes[] = $value['code'];
            }
        }
        $shipping = ShippingClass::forConfiguration($config, $catalog);
        $print = PrintSpec::forConfiguration($config, $catalog);
        $areas = $result->getAreas();
        $weight = $result->getWeight();
        $sku = implode('-', array_filter([
            $material['code'] ?? $material['technicalName'] ?? null,
            $config->width . 'x' . $config->height,
            ...$codes,
        ]));

        return [
            'schema' => 1,
            'calculation' => $calculation['technicalName'] ?? null,
            'material' => ['id' => $config->materialId, 'key' => $material['technicalName'] ?? null, 'name' => $material['name'] ?? null],
            'format' => ['width' => $config->width, 'height' => $config->height, 'rotated' => $config->rotated, 'unit' => 'mm'],
            // piece/total = Länge × Breite (× Stück) inkl. Formatzugaben; billed = abgerechnet (Mindestfläche, Schrittweite)
            'area' => [
                'piece' => $areas['piece'] ?? null,
                'total' => $areas['total'] ?? null,
                'billed' => $areas['billed'] ?? null,
            ],
            // Gewicht in kg (Gewicht je m² des Materials × Fläche) – für ein späteres Versand-Plugin
            'weight' => $weight !== null ? $weight + ['unit' => 'kg'] : null,
            'motifs' => $config->motifs,
            'perMotif' => $config->perMotif,
            'options' => $options,
            'delivery' => $config->deliveryValueId !== null ? ($catalog->value($config->deliveryValueId)['technicalName'] ?? null) : null,
            // Produktionszeit in Arbeitstagen (Vertrag 16.12.2026, Ordo A7): deliveryDays des Lieferzeit-Werts, sonst null
            'productionDays' => $result->productionDays(),
            'reference' => $config->reference,
            'sku' => $sku,
            // Versand (INTEGRATION.md 1): Versandklasse, Paketlänge in mm, Abholung erlaubt – je null = nicht gepflegt
            'shippingClass' => $shipping['shippingClass'],
            'longestSide' => $shipping['longestSide'],
            'pickupAllowed' => $shipping['pickupAllowed'],
        ] + ($print !== null ? [
            // Druckangaben (M25-1): Seiten, Weißdruck, Weiß-Reihenfolge; fehlt, wenn nichts bestimmt ist
            'print' => $print,
        ] : []) + ($config->holes !== null ? [
            // Bohrungen (I8), derselbe Block wie in calculate
            'holes' => $config->holes,
        ] : []) + ($config->repeatOf !== null ? [
            // „Einstellungen wie Best.-Nr. …“ (N3): nur geprüft und vom Server gesetzt; verworfen = Feld fehlt
            'repeatOf' => $config->repeatOf,
        ] : []) + [
            // Hinweise der letzten Berechnung (M29-1 a): ersetzt bei jeder Warenkorbberechnung, nie null; keine errors
            'hints' => self::hints($api['hints'], $previousHints),
            'configuration' => json_decode((string) json_encode($api['configuration']), true),
        ];
    }

    /**
     * `hints` für den Payload: alle Hinweise dieser Berechnung, davor die Eingabe-Hinweise (INPUT_HINT_CODES) der
     * vorigen Berechnung, sofern diese Berechnung für dasselbe Feld keinen eigenen Eingabe-Hinweis hat. Nur die Felder
     * aus dem Vertrag; ohne Hinweise [].
     *
     * @param array<mixed> $current  Hinweise dieser Berechnung (toStoreApi()['hints'])
     * @param array<mixed> $previous `hints` aus dem bisherigen Payload
     *
     * @return list<array<string, mixed>>
     */
    public static function hints(array $current, array $previous = []): array
    {
        $current = array_values(array_filter(array_map(self::cleanHint(...), $current)));
        // Felder, für die diese Berechnung selbst einen Eingabe-Hinweis hat
        $covered = [];
        foreach ($current as $hint) {
            if (\in_array($hint['code'], self::INPUT_HINT_CODES, true)) {
                $covered[(string) $hint['field']] = true;
            }
        }
        $carried = [];
        $seen = [];
        foreach (array_filter(array_map(self::cleanHint(...), $previous)) as $hint) {
            $key = $hint['code'] . '|' . $hint['field'];
            if (!\in_array($hint['code'], self::INPUT_HINT_CODES, true) || isset($covered[(string) $hint['field']]) || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $carried[] = $hint;
        }

        return [...$carried, ...$current];
    }

    /** @return array<string, mixed>|null */
    private static function cleanHint(mixed $hint): ?array
    {
        if (!\is_array($hint) || !\is_string($hint['code'] ?? null) || !\is_string($hint['message'] ?? null)) {
            return null;
        }
        $hint = array_intersect_key($hint, array_flip(self::HINT_KEYS));
        $hint['field'] ??= null;

        return $hint;
    }

    private static function quantity(CalculationResult $result, Catalog $catalog): int
    {
        $config = $result->getConfiguration();
        $calculation = $catalog->calculation($config->calculationId) ?? [];

        return max(1, $config->quantity((string) ($calculation['motifMode'] ?? 'multiply')));
    }

    private static function deliveryDate(CalculationResult $result, Catalog $catalog): ?string
    {
        $value = $result->getConfiguration()->deliveryValueId;
        $technicalName = $value !== null ? ($catalog->value($value)['technicalName'] ?? null) : null;
        foreach ($result->toStoreApi()['delivery'] ?? [] as $row) {
            if ($row['value'] === $technicalName) {
                return $row['date'];
            }
        }

        return null;
    }
}
