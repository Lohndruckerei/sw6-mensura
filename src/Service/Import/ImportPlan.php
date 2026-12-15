<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Import;

/**
 * Ergebnis eines Import-Laufs (Probelauf oder Grundlage für `--write`): Bericht je Blatt und die Schreibaufträge.
 *
 * Bericht je Blatt: Zeilen gesamt, bestätigt, übersprungen (Status ≠ „bestätigt“), Datensätze neu / geändert /
 * unverändert, Fehler und Hinweise. Geänderte Datensätze mit Feld alt → neu.
 */
final class ImportPlan
{
    /** @var array<string, array{rows: int, confirmed: int, skipped: int, new: list<string>, changed: array<string, list<array{field: string, old: mixed, new: mixed}>>, unchanged: int, errors: list<string>, hints: list<string>}> */
    private array $sheets = [];

    /** @var list<array{entity: string, payload: list<array<string, mixed>>}> */
    private array $writes = [];

    /** @var array<string, array<string, array<string, true>>> */
    private array $collected = [];

    /** @var array<string, array{materialId: string, label: string, supplierNumber: string, code: ?string, isDefault: bool}> Material-ID => Lieferant (INTEGRATION.md 11) */
    private array $supplierAssignments = [];

    public function sheet(string $name): void
    {
        $this->sheets[$name] ??= ['rows' => 0, 'confirmed' => 0, 'skipped' => 0, 'new' => [], 'changed' => [], 'unchanged' => 0, 'errors' => [], 'hints' => []];
    }

    public function countRow(string $sheet, bool $confirmed): void
    {
        $this->sheet($sheet);
        ++$this->sheets[$sheet]['rows'];
        $confirmed ? ++$this->sheets[$sheet]['confirmed'] : ++$this->sheets[$sheet]['skipped'];
    }

    public function error(string $sheet, string $message): void
    {
        $this->sheet($sheet);
        $this->sheets[$sheet]['errors'][] = $message;
    }

    public function hint(string $sheet, string $message): void
    {
        $this->sheet($sheet);
        if (!\in_array($message, $this->sheets[$sheet]['hints'], true)) {
            $this->sheets[$sheet]['hints'][] = $message;
        }
    }

    /** Gleichartige Hinweise sammeln: „Thema (n): a, b, c“ */
    public function collect(string $sheet, string $topic, string $item): void
    {
        $this->sheet($sheet);
        $this->collected[$sheet][$topic][$item] = true;
    }

    public function added(string $sheet, string $label): void
    {
        $this->sheet($sheet);
        $this->sheets[$sheet]['new'][] = $label;
    }

    /** @param list<array{field: string, old: mixed, new: mixed}> $changes */
    public function changed(string $sheet, string $label, array $changes): void
    {
        $this->sheet($sheet);
        $this->sheets[$sheet]['changed'][$label] = array_merge($this->sheets[$sheet]['changed'][$label] ?? [], $changes);
    }

    public function unchanged(string $sheet): void
    {
        $this->sheet($sheet);
        ++$this->sheets[$sheet]['unchanged'];
    }

    /** @param list<array<string, mixed>> $payload */
    public function write(string $entity, array $payload): void
    {
        if ($payload !== []) {
            $this->writes[] = ['entity' => $entity, 'payload' => $payload];
        }
    }

    /**
     * Standard-Lieferant eines Materials für den LieferLotse (INTEGRATION.md 11). Zählt nicht als Mensura-Änderung.
     */
    public function supplierAssignment(string $materialId, string $label, string $supplierNumber, ?string $code): void
    {
        $this->supplierAssignments[strtolower($materialId)] = [
            'materialId' => strtolower($materialId),
            'label' => $label,
            'supplierNumber' => $supplierNumber,
            'code' => $code,
            'isDefault' => true,
        ];
    }

    /** @return list<array{materialId: string, label: string, supplierNumber: string, code: ?string, isDefault: bool}> */
    public function supplierAssignments(): array
    {
        return array_values($this->supplierAssignments);
    }

    /** @return array<string, array{rows: int, confirmed: int, skipped: int, new: list<string>, changed: array<string, list<array{field: string, old: mixed, new: mixed}>>, unchanged: int, errors: list<string>, hints: list<string>}> */
    public function sheets(): array
    {
        $sheets = $this->sheets;
        foreach ($this->collected as $name => $topics) {
            foreach ($topics as $topic => $items) {
                $sheets[$name]['hints'][] = \sprintf('%s (%d): %s', $topic, \count($items), implode(', ', array_keys($items)));
            }
        }

        return $sheets;
    }

    /** @return list<array{entity: string, payload: list<array<string, mixed>>}> */
    public function writes(): array
    {
        return $this->writes;
    }

    public function errorCount(): int
    {
        return array_sum(array_map(static fn (array $sheet) => \count($sheet['errors']), $this->sheets));
    }

    public function changeCount(): int
    {
        return array_sum(array_map(static fn (array $sheet) => \count($sheet['new']) + \count($sheet['changed']), $this->sheets));
    }

    /**
     * Bericht als Textzeilen (Konsole).
     *
     * @return list<string>
     */
    public function lines(): array
    {
        $lines = [];
        foreach ($this->sheets as $name => $sheet) {
            $lines[] = \sprintf(
                '%s: %d Zeilen, %d bestätigt, %d übersprungen · neu %d, geändert %d, unverändert %d, Fehler %d',
                $name,
                $sheet['rows'],
                $sheet['confirmed'],
                $sheet['skipped'],
                \count($sheet['new']),
                \count($sheet['changed']),
                $sheet['unchanged'],
                \count($sheet['errors']),
            );
            foreach ($sheet['new'] as $label) {
                $lines[] = '  + neu: ' . $label;
            }
            foreach ($sheet['changed'] as $label => $changes) {
                $lines[] = '  ~ geändert: ' . $label;
                foreach ($changes as $change) {
                    $lines[] = \sprintf('      %s: %s → %s', $change['field'], self::show($change['old']), self::show($change['new']));
                }
            }
            foreach ($sheet['errors'] as $message) {
                $lines[] = '  ! Fehler: ' . $message;
            }
            foreach ($sheet['hints'] as $message) {
                $lines[] = '  i ' . $message;
            }
            foreach ($this->collected[$name] ?? [] as $topic => $items) {
                $lines[] = \sprintf('  i %s (%d): %s', $topic, \count($items), implode(', ', array_keys($items)));
            }
        }

        return $lines;
    }

    private static function show(mixed $value): string
    {
        if ($value === null) {
            return '–';
        }
        if (\is_bool($value)) {
            return $value ? 'ja' : 'nein';
        }
        if (\is_array($value)) {
            $json = (string) json_encode($value, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION);

            return mb_strlen($json) > 160 ? mb_substr($json, 0, 157) . '…' : $json;
        }

        $text = (string) $value;

        return mb_strlen($text) > 80 ? mb_substr($text, 0, 77) . '…' : $text;
    }
}
