<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Integration;

/**
 * Lieferant und Lieferantencodes der Materialien aus dem LieferLotse (INTEGRATION.md Abschnitt 3), lose gekoppelt:
 * Der `MaterialSupplierProvider` des LieferLotse wird nur als optionaler Dienst übergeben (`on-invalid="null"`) und
 * nur über seine öffentliche Methode `forMaterials()` aufgerufen (einfache Arrays, keine LieferLotse-Klassen).
 *
 * Regeln (Rückfall = eigene Felder des Materials, `supplierId` und `supplierCodes`):
 * - Lieferantenvorschlag: Standard-Lieferant des Materials im LieferLotse, sonst das eigene Feld
 * - Codes je Lieferant: Code der Materialzuordnung im LieferLotse, sonst der eigene Code für diesen Lieferanten
 * - ohne LieferLotse (oder bei einem Fehler beim Lesen) bleibt alles wie gepflegt
 *
 * Kalkulation und Optionswerte behalten ihre eigenen Codes; der LieferLotse kennt nur Materialien.
 */
class MaterialSuppliers
{
    public const SOURCE_LIEFERLOTSE = 'lieferlotse';
    public const SOURCE_MENSURA = 'mensura';

    public function __construct(private readonly ?object $provider = null)
    {
    }

    public function isAvailable(): bool
    {
        return $this->provider !== null && method_exists($this->provider, 'forMaterials');
    }

    /**
     * Ergänzt Materialien (Katalog-Form, Schlüssel = Material-ID) um die Angaben aus dem LieferLotse.
     *
     * @param array<string, array<string, mixed>> $materials
     *
     * @return array<string, array<string, mixed>>
     */
    public function apply(array $materials): array
    {
        $lieferLotse = $this->load(array_map('strval', array_keys($materials)));
        foreach ($materials as $id => $material) {
            $materials[$id] = self::merge($material, $lieferLotse[strtolower((string) $id)] ?? null);
        }

        return $materials;
    }

    /**
     * Code des Materials bei genau diesem Lieferanten: LieferLotse, sonst eigene Codes.
     */
    public function code(string $materialId, string $supplierId, mixed $ownCodes): ?string
    {
        $merged = self::merge(['supplierCodes' => $ownCodes], $this->load([$materialId])[strtolower($materialId)] ?? null);

        return self::codeFor($merged['supplierCodes'], $supplierId);
    }

    /**
     * Reine Zusammenführung (ohne Datenbank, für Tests).
     *
     * @param array<string, mixed>      $material    eigene Felder `supplierId`, `supplierCodes`
     * @param array<string, mixed>|null $lieferLotse Eintrag aus `MaterialSupplierProvider::forMaterials()`
     *
     * @return array<string, mixed> Material mit `supplierId`, `supplierCodes` und `supplierSource`
     */
    public static function merge(array $material, ?array $lieferLotse): array
    {
        $own = self::codeMap($material['supplierCodes'] ?? null);
        $ownSupplier = \is_string($material['supplierId'] ?? null) && $material['supplierId'] !== '' ? $material['supplierId'] : null;
        $material['supplierSource'] = $ownSupplier !== null ? self::SOURCE_MENSURA : null;

        if ($lieferLotse === null) {
            return $material;
        }

        $codes = [];
        foreach (\is_array($lieferLotse['suppliers'] ?? null) ? $lieferLotse['suppliers'] : [] as $supplier) {
            $id = \is_array($supplier) ? strtolower((string) ($supplier['id'] ?? '')) : '';
            $code = \is_array($supplier) ? trim((string) ($supplier['code'] ?? '')) : '';
            if ($id !== '' && $code !== '') {
                $codes[$id] ??= $code;
            }
        }
        foreach ($own as $id => $code) {
            $codes[$id] ??= $code;
        }
        $material['supplierCodes'] = $codes === [] ? ($material['supplierCodes'] ?? null) : array_map(
            static fn (string $id, string $code): array => ['supplierId' => $id, 'code' => $code],
            array_keys($codes),
            array_values($codes),
        );

        $default = $lieferLotse['defaultSupplierId'] ?? null;
        if (\is_string($default) && $default !== '') {
            $material['supplierId'] = strtolower($default);
            $material['supplierSource'] = self::SOURCE_LIEFERLOTSE;
        }

        return $material;
    }

    /** @return array<string, string> Lieferanten-ID (klein) => Code */
    private static function codeMap(mixed $codes): array
    {
        $map = [];
        foreach (\is_array($codes) ? $codes : [] as $row) {
            $id = \is_array($row) ? strtolower((string) ($row['supplierId'] ?? '')) : '';
            $code = \is_array($row) ? trim((string) ($row['code'] ?? '')) : '';
            if ($id !== '' && $code !== '') {
                $map[$id] ??= $code;
            }
        }

        return $map;
    }

    private static function codeFor(mixed $codes, string $supplierId): ?string
    {
        return self::codeMap($codes)[strtolower($supplierId)] ?? null;
    }

    /**
     * Bei jedem Aufruf frisch gelesen (kein Zwischenspeicher: Worker laufen lange, Zuordnungen ändern sich im Admin).
     *
     * @param list<string> $ids
     *
     * @return array<string, array<string, mixed>> Material-ID (klein) => Eintrag des LieferLotse
     */
    private function load(array $ids): array
    {
        $ids = array_values(array_unique(array_map('strtolower', $ids)));
        if ($ids === [] || !$this->isAvailable()) {
            return [];
        }
        try {
            /** @var mixed $rows */
            $rows = $this->provider->forMaterials($ids);
        } catch (\Throwable) {
            // LieferLotse nicht lesbar (z. B. Tabelle fehlt nach Deinstallation): eigene Felder gelten
            return [];
        }

        return \is_array($rows) ? array_filter($rows, 'is_array') : [];
    }
}
