<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Integration;

/**
 * Standard-Lieferant der Materialien im LieferLotse anlegen (INTEGRATION.md Abschnitt 11, M-NA-1), lose gekoppelt:
 * Der `MaterialSupplierAssigner` des LieferLotse wird nur als optionaler Dienst übergeben (`on-invalid="null"`) und
 * nur über seine öffentliche Methode `assign(array $rows, bool $dryRun)` aufgerufen (einfache Arrays). Mensura schreibt
 * nie selbst in `ld_supplier_*`; welche Zuordnung angelegt oder ergänzt wird, entscheidet der LieferLotse.
 *
 * Ohne LieferLotse ändert sich nichts. Fehler werden nie geworfen, sondern als Warnung zurückgegeben.
 */
class MaterialSupplierAssignments
{
    public function __construct(private readonly ?object $assigner = null)
    {
    }

    public function isAvailable(): bool
    {
        return $this->assigner !== null && method_exists($this->assigner, 'assign');
    }

    /**
     * @param list<array{materialId: string, label: string, supplierNumber: string, code: ?string, isDefault: bool}> $rows
     *
     * @return list<string> Berichtszeilen (Zusammenfassung, dann Warnungen mit „Warnung:“)
     */
    public function assign(array $rows, bool $dryRun): array
    {
        if ($rows === []) {
            return [];
        }
        if (!$this->isAvailable()) {
            return ['Lieferanten-Zuordnung: LieferLotse nicht installiert, nichts übertragen.'];
        }

        $request = array_map(static fn (array $row): array => [
            'materialId' => $row['materialId'],
            'supplierNumber' => $row['supplierNumber'],
            'code' => $row['code'],
            'isDefault' => $row['isDefault'],
        ], $rows);
        try {
            /** @var mixed $results */
            $results = $this->assigner->assign($request, $dryRun);
        } catch (\Throwable $e) {
            return [\sprintf('Warnung: Lieferanten-Zuordnung im LieferLotse fehlgeschlagen (%s). Mensura-Daten bleiben; ein zweiter Lauf holt die Zuordnung nach.', $e->getMessage())];
        }

        return self::report($rows, \is_array($results) ? array_values($results) : [], $dryRun);
    }

    /**
     * Bericht aus der Rückgabe des LieferLotse (Reihenfolge wie die Eingabe).
     *
     * @param list<array{materialId: string, label: string, supplierNumber: string, code: ?string, isDefault: bool}> $rows
     * @param list<mixed> $results
     *
     * @return list<string>
     */
    public static function report(array $rows, array $results, bool $dryRun): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0];
        /** @var array<string, list<string>> $warnings */
        $warnings = [];
        foreach ($rows as $index => $row) {
            $result = \is_array($results[$index] ?? null) ? $results[$index] : [];
            $status = (string) ($result['status'] ?? '');
            $note = (string) ($result['note'] ?? '');
            if (isset($counts[$status])) {
                ++$counts[$status];
            }
            $topic = match ($status) {
                'created', 'updated', 'unchanged' => null,
                'unknown_supplier' => \sprintf('Lieferant „%s“ nicht im LieferLotse, keine Zuordnung', $row['supplierNumber']),
                'invalid' => 'Zuordnung vom LieferLotse abgelehnt (ungültig)',
                default => 'keine Antwort des LieferLotse',
            };
            if ($topic !== null) {
                $warnings[$topic][] = $row['label'];
            }
            if ($note === 'other_default') {
                $warnings['anderer Standard-Lieferant im LieferLotse gepflegt (bleibt)'][] = $row['label'] . ' → ' . $row['supplierNumber'];
            } elseif ($note === 'code_differs') {
                $warnings['Lieferantencode im LieferLotse weicht ab (bleibt)'][] = $row['label'] . ' → ' . $row['supplierNumber'];
            }
        }

        $lines = [\sprintf(
            'Lieferanten-Zuordnung (LieferLotse%s): %d Materialien · neu %d, ergänzt %d, unverändert %d',
            $dryRun ? ', Probelauf – nichts geschrieben' : '',
            \count($rows),
            $counts['created'],
            $counts['updated'],
            $counts['unchanged'],
        )];
        foreach ($warnings as $topic => $items) {
            $lines[] = \sprintf('Warnung: %s (%d): %s', $topic, \count($items), implode(', ', $items));
        }

        return $lines;
    }
}
