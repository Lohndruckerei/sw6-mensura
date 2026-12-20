<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Repeat;

/**
 * „Einstellungen wie Best.-Nr. …“ (N3, INTEGRATION.md 1 `repeatOf`, Erweiterung 06.12.2026): reine Regeln ohne
 * Datenbank, damit sie im Unit-Test laufen. Eingabe lesen (`parse`), aus den gefundenen Zeilen entscheiden (`decide`)
 * und die Zeile der Liste früherer Positionen bauen (`listEntry`).
 */
final class RepeatOf
{
    public const SOURCE_CONFIGURATOR = 'configurator';
    public const SOURCE_REORDER = 'reorder';

    public const REASON_NOT_FOUND = 'not_found';
    public const REASON_FOREIGN = 'foreign';
    public const REASON_NOT_CONFIGURABLE = 'not_configurable';

    private const ID_PATTERN = '/^[0-9a-f]{32}$/';

    /**
     * Eingabe `configuration.repeatOf` lesen. `lineItemId` ist maßgeblich, sonst `orderNumber` + `position`.
     * Unbekannte `source` gilt als `configurator`; `filesReused` nur bei ausdrücklich angegebener `source` `reorder` oder
     * (seit 20.12.2026, F-5) `configurator`, jeweils mit Eingabe `filesReused: true`.
     * Ohne brauchbaren Bezug (keine gültige ID, keine Nummer + Position) kommt `lineItemId` und `orderNumber` null zurück
     * – das verwirft der Server als `not_found`.
     *
     * @return array{lineItemId: string|null, orderNumber: string|null, position: int|null, source: string, filesReused: bool}|null null = kein Feld
     */
    public static function parse(mixed $input): ?array
    {
        if (!\is_array($input)) {
            return null;
        }
        $source = ($input['source'] ?? null) === self::SOURCE_REORDER ? self::SOURCE_REORDER : self::SOURCE_CONFIGURATOR;
        $lineItemId = \is_string($input['lineItemId'] ?? null) ? strtolower(trim($input['lineItemId'])) : null;
        if ($lineItemId !== null && preg_match(self::ID_PATTERN, $lineItemId) !== 1) {
            $lineItemId = null;
        }
        $orderNumber = $input['orderNumber'] ?? null;
        $orderNumber = \is_string($orderNumber) || \is_int($orderNumber) ? mb_substr(trim((string) $orderNumber), 0, 64) : null;
        $orderNumber = $orderNumber === '' ? null : $orderNumber;
        $position = $input['position'] ?? null;
        $position = \is_int($position) || (\is_string($position) && ctype_digit($position)) ? (int) $position : null;
        $position = $position !== null && $position >= 1 ? $position : null;

        return [
            'lineItemId' => $lineItemId,
            'orderNumber' => $orderNumber,
            'position' => $position,
            'source' => $source,
            'filesReused' => \in_array($input['source'] ?? null, [self::SOURCE_REORDER, self::SOURCE_CONFIGURATOR], true)
                && ($input['filesReused'] ?? false) === true,
        ];
    }

    /** Eingabe sucht über die ID (Auswahl) oder über Nummer + Position (Eingabe von Hand); sonst nichts zu suchen. */
    public static function searchable(array $parsed): bool
    {
        return $parsed['lineItemId'] !== null || ($parsed['orderNumber'] !== null && $parsed['position'] !== null);
    }

    /**
     * Aus den gefundenen Zeilen entscheiden. Je Zeile eine Bestellung mit der gesuchten Nummer bzw. der gesuchten
     * Position: `customerId` (Kunde der Bestellung, klein hex), `lineItemId`/`position` (null = Bestellung ohne diese
     * Position), `orderNumber`, `mensura` (Payload `ldMensura` vorhanden).
     * Reihenfolge der Prüfung: Gast → foreign; nichts gefunden → not_found; nur fremde Bestellungen → foreign;
     * eigene Bestellung ohne die Position → not_found; keine Mensura-Position → not_configurable.
     *
     * @param list<array{customerId: string|null, lineItemId: string|null, orderNumber: string, position: int|null, mensura: bool}> $rows
     * @param array{source: string, filesReused: bool} $parsed
     *
     * @return array{repeatOf: array{lineItemId: string, orderNumber: string, position: int, source: string, filesReused: bool}|null, reason: string|null}
     */
    public static function decide(array $parsed, array $rows, ?string $customerId): array
    {
        if ($customerId === null) {
            return ['repeatOf' => null, 'reason' => self::REASON_FOREIGN];
        }
        if ($rows === []) {
            return ['repeatOf' => null, 'reason' => self::REASON_NOT_FOUND];
        }
        $customerId = strtolower($customerId);
        $own = array_values(array_filter($rows, static fn (array $row) => $row['customerId'] !== null && strtolower($row['customerId']) === $customerId));
        if ($own === []) {
            return ['repeatOf' => null, 'reason' => self::REASON_FOREIGN];
        }
        $hits = array_values(array_filter($own, static fn (array $row) => $row['lineItemId'] !== null && $row['position'] !== null));
        if ($hits === []) {
            return ['repeatOf' => null, 'reason' => self::REASON_NOT_FOUND];
        }
        // gleiche Bestellnummer in mehreren Verkaufskanälen: zuerst eine Mensura-Position
        usort($hits, static fn (array $a, array $b) => (int) $b['mensura'] <=> (int) $a['mensura']);
        $hit = $hits[0];
        if (!$hit['mensura']) {
            return ['repeatOf' => null, 'reason' => self::REASON_NOT_CONFIGURABLE];
        }

        return ['repeatOf' => [
            'lineItemId' => strtolower((string) $hit['lineItemId']),
            'orderNumber' => (string) $hit['orderNumber'],
            'position' => (int) $hit['position'],
            'source' => $parsed['source'],
            'filesReused' => $parsed['filesReused'],
        ], 'reason' => null];
    }

    /** Anzeige „Best.-Nr. - Pos.“, z. B. „10362 - 1“; null, wenn Nummer oder Position fehlt. */
    public static function label(?string $orderNumber, ?int $position): ?string
    {
        return $orderNumber !== null && $orderNumber !== '' && $position !== null ? $orderNumber . ' - ' . $position : null;
    }

    /**
     * Eintrag der Liste früherer Positionen aus einer Zeile der Datenbank. Nur Felder aus dem eingefrorenen Payload
     * `ldMensura` (keine Preise, nie EK).
     *
     * @param array{lineItemId: string, orderNumber: string, position: int|string, orderDateTime: string|null, label: string|null, ldMensura: string|array|null} $row
     *
     * @return array<string, mixed>
     */
    public static function listEntry(array $row): array
    {
        $payload = $row['ldMensura'];
        if (\is_string($payload)) {
            $payload = json_decode($payload, true);
        }
        $payload = \is_array($payload) ? $payload : [];
        $material = \is_array($payload['material'] ?? null) ? $payload['material'] : [];
        $format = \is_array($payload['format'] ?? null) ? $payload['format'] : [];
        $options = [];
        foreach (\is_array($payload['options'] ?? null) ? $payload['options'] : [] as $option) {
            if (\is_array($option)) {
                $options[] = [
                    'group' => $option['group'] ?? null,
                    'groupName' => $option['groupName'] ?? null,
                    'value' => $option['value'] ?? null,
                    'valueName' => $option['valueName'] ?? null,
                ] + (\is_string($option['input'] ?? null) && $option['input'] !== '' ? [
                    // freie Eingabe der früheren Position (Vertrag input): „Einstellungen wie …“ übernimmt sie
                    'input' => $option['input'],
                ] : []);
            }
        }
        $position = (int) $row['position'];
        $date = null;
        if ($row['orderDateTime'] !== null && $row['orderDateTime'] !== '') {
            try {
                $date = (new \DateTimeImmutable((string) $row['orderDateTime'], new \DateTimeZone('UTC')))->format('Y-m-d');
            } catch (\Exception) {
                $date = null;
            }
        }

        return [
            'lineItemId' => strtolower($row['lineItemId']),
            'orderNumber' => (string) $row['orderNumber'],
            'position' => $position,
            'label' => self::label((string) $row['orderNumber'], $position),
            'orderDate' => $date,
            'productName' => $row['label'],
            'calculation' => \is_string($payload['calculation'] ?? null) ? $payload['calculation'] : null,
            'material' => [
                'id' => \is_string($material['id'] ?? null) ? $material['id'] : null,
                'key' => \is_string($material['key'] ?? null) ? $material['key'] : null,
                'name' => \is_string($material['name'] ?? null) ? $material['name'] : null,
            ],
            'format' => [
                'width' => is_numeric($format['width'] ?? null) ? (int) $format['width'] : null,
                'height' => is_numeric($format['height'] ?? null) ? (int) $format['height'] : null,
                'unit' => 'mm',
            ],
            'motifs' => \is_int($payload['motifs'] ?? null) ? $payload['motifs'] : null,
            'perMotif' => \is_int($payload['perMotif'] ?? null) ? $payload['perMotif'] : null,
            'options' => $options,
        ];
    }
}
