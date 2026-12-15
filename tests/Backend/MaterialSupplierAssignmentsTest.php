<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Integration\MaterialSupplierAssignments;
use PHPUnit\Framework\TestCase;

/**
 * Standard-Lieferant beim Sortiment-Import (INTEGRATION.md 11, M-NA-1): Mensura meldet die Zuordnungen nur über den
 * Dienst `MaterialSupplierAssigner::assign()` des LieferLotse. Der Dienst wird durch ein einfaches Objekt ersetzt, das
 * sich wie der LieferLotse verhält (Regeln 1–5 der Abstimmung vom 15.12.2026), mit und ohne LieferLotse.
 */
final class MaterialSupplierAssignmentsTest extends TestCase
{
    private const A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const C = 'cccccccccccccccccccccccccccccccc';

    public function testWithoutLieferLotseNothingIsSent(): void
    {
        $service = new MaterialSupplierAssignments(null);

        self::assertFalse($service->isAvailable());
        self::assertSame(['Lieferanten-Zuordnung: LieferLotse nicht installiert, nichts übertragen.'], $service->assign(self::rows(), false));
        self::assertSame([], $service->assign([], false), 'ohne Quelle im Template kein Bericht');
        self::assertFalse((new MaterialSupplierAssignments(new \stdClass()))->isAvailable(), 'Dienst ohne assign() zählt als fehlend');
    }

    public function testDryRunWritesNothingAndReportsWhatWouldHappen(): void
    {
        $lieferLotse = self::fakeLieferLotse();
        $lines = (new MaterialSupplierAssignments($lieferLotse))->assign(self::rows(), true);

        self::assertSame([], $lieferLotse->stored, 'Probelauf schreibt nichts');
        self::assertTrue($lieferLotse->calls[0]['dryRun']);
        self::assertSame([
            ['materialId' => self::A, 'supplierNumber' => 'COMDATEK', 'code' => '29.1', 'isDefault' => true],
            ['materialId' => self::B, 'supplierNumber' => 'INTERN', 'code' => null, 'isDefault' => true],
            ['materialId' => self::C, 'supplierNumber' => 'LINEA', 'code' => '7', 'isDefault' => true],
        ], $lieferLotse->calls[0]['rows'], 'nur Vertragsfelder, ohne Bezeichnung');
        self::assertSame([
            'Lieferanten-Zuordnung (LieferLotse, Probelauf – nichts geschrieben): 3 Materialien · neu 2, ergänzt 0, unverändert 0',
            'Warnung: Lieferant „LINEA“ nicht im LieferLotse, keine Zuordnung (1): mat-c',
        ], $lines);
    }

    public function testWriteCreatesOnceAndRepeatedRunsChangeNothing(): void
    {
        $lieferLotse = self::fakeLieferLotse();
        $service = new MaterialSupplierAssignments($lieferLotse);

        $first = $service->assign(self::rows(), false);
        self::assertSame('Lieferanten-Zuordnung (LieferLotse): 3 Materialien · neu 2, ergänzt 0, unverändert 0', $first[0]);
        self::assertSame([
            self::A . '|COMDATEK' => ['code' => '29.1', 'isDefault' => true],
            self::B . '|INTERN' => ['code' => null, 'isDefault' => true],
        ], $lieferLotse->stored);

        $second = $service->assign(self::rows(), false);
        self::assertSame('Lieferanten-Zuordnung (LieferLotse): 3 Materialien · neu 0, ergänzt 0, unverändert 2', $second[0]);
        self::assertCount(2, $lieferLotse->stored, 'nichts doppelt');
    }

    public function testHandMaintainedAssignmentsStayAndAreReported(): void
    {
        $lieferLotse = self::fakeLieferLotse();
        // von Hand: A bei COMDATEK mit anderem Code, B hat INTERN-Zuordnung ohne Code und COMDATEK als Standard
        $lieferLotse->stored = [
            self::A . '|COMDATEK' => ['code' => '30', 'isDefault' => true],
            self::B . '|INTERN' => ['code' => null, 'isDefault' => false],
            self::B . '|COMDATEK' => ['code' => '5', 'isDefault' => true],
        ];
        $rows = self::rows();
        $rows[1]['code'] = '12';

        $lines = (new MaterialSupplierAssignments($lieferLotse))->assign($rows, false);

        self::assertSame(['code' => '30', 'isDefault' => true], $lieferLotse->stored[self::A . '|COMDATEK'], 'abweichender Code bleibt');
        self::assertSame(['code' => '12', 'isDefault' => false], $lieferLotse->stored[self::B . '|INTERN'], 'nur leerer Code ergänzt, Standard bleibt bei COMDATEK');
        self::assertSame([
            'Lieferanten-Zuordnung (LieferLotse): 3 Materialien · neu 0, ergänzt 1, unverändert 1',
            'Warnung: Lieferantencode im LieferLotse weicht ab (bleibt) (1): mat-a → COMDATEK',
            'Warnung: anderer Standard-Lieferant im LieferLotse gepflegt (bleibt) (1): mat-b → INTERN',
            'Warnung: Lieferant „LINEA“ nicht im LieferLotse, keine Zuordnung (1): mat-c',
        ], $lines);
    }

    public function testFailureIsOnlyAWarning(): void
    {
        $broken = new class {
            /** @param list<array<string, mixed>> $rows */
            public function assign(array $rows, bool $dryRun = false): array
            {
                throw new \RuntimeException('Tabelle fehlt');
            }
        };

        self::assertSame(
            ['Warnung: Lieferanten-Zuordnung im LieferLotse fehlgeschlagen (Tabelle fehlt). Mensura-Daten bleiben; ein zweiter Lauf holt die Zuordnung nach.'],
            (new MaterialSupplierAssignments($broken))->assign(self::rows(), false),
        );
    }

    public function testMissingOrUnknownAnswersAreWarnings(): void
    {
        $lines = MaterialSupplierAssignments::report(self::rows(), [['status' => 'invalid'], 'kaputt'], false);

        self::assertSame([
            'Lieferanten-Zuordnung (LieferLotse): 3 Materialien · neu 0, ergänzt 0, unverändert 0',
            'Warnung: Zuordnung vom LieferLotse abgelehnt (ungültig) (1): mat-a',
            'Warnung: keine Antwort des LieferLotse (2): mat-b, mat-c',
        ], $lines);
    }

    /** @return list<array{materialId: string, label: string, supplierNumber: string, code: ?string, isDefault: bool}> */
    private static function rows(): array
    {
        return [
            ['materialId' => self::A, 'label' => 'mat-a', 'supplierNumber' => 'COMDATEK', 'code' => '29.1', 'isDefault' => true],
            ['materialId' => self::B, 'label' => 'mat-b', 'supplierNumber' => 'INTERN', 'code' => null, 'isDefault' => true],
            ['materialId' => self::C, 'label' => 'mat-c', 'supplierNumber' => 'LINEA', 'code' => '7', 'isDefault' => true],
        ];
    }

    /**
     * Testdoppel des LieferLotse-Dienstes nach den vereinbarten Regeln (Lieferanten COMDATEK und INTERN bekannt).
     */
    private static function fakeLieferLotse(): object
    {
        return new class {
            /** @var array<string, array{code: ?string, isDefault: bool}> "materialId|NUMMER" => Zuordnung */
            public array $stored = [];

            /** @var list<array{rows: list<array<string, mixed>>, dryRun: bool}> */
            public array $calls = [];

            /**
             * @param list<array<string, mixed>> $rows
             *
             * @return list<array<string, mixed>>
             */
            public function assign(array $rows, bool $dryRun = false): array
            {
                $this->calls[] = ['rows' => $rows, 'dryRun' => $dryRun];
                $stored = $this->stored;
                $results = [];
                foreach ($rows as $row) {
                    $material = (string) $row['materialId'];
                    $number = strtoupper((string) $row['supplierNumber']);
                    $code = $row['code'];
                    $result = ['materialId' => $material, 'supplierNumber' => $number, 'supplierId' => null, 'status' => 'unchanged', 'note' => null];
                    if (!\in_array($number, ['COMDATEK', 'INTERN'], true)) {
                        $results[] = ['status' => 'unknown_supplier'] + $result;
                        continue;
                    }
                    $result['supplierId'] = md5($number);
                    $hasDefault = false;
                    foreach ($stored as $key => $assignment) {
                        $hasDefault = $hasDefault || (str_starts_with($key, $material . '|') && $assignment['isDefault']);
                    }
                    $key = $material . '|' . $number;
                    if (!isset($stored[$key])) {
                        $stored[$key] = ['code' => $code, 'isDefault' => $row['isDefault'] && !$hasDefault];
                        $result['status'] = 'created';
                    } else {
                        if ($stored[$key]['code'] === null && $code !== null) {
                            $stored[$key]['code'] = $code;
                            $result['status'] = 'updated';
                        } elseif ($code !== null && $stored[$key]['code'] !== $code) {
                            $result['note'] = 'code_differs';
                        }
                        if ($row['isDefault'] && !$stored[$key]['isDefault']) {
                            if ($hasDefault) {
                                $result['note'] = 'other_default';
                            } else {
                                $stored[$key]['isDefault'] = true;
                                $result['status'] = 'updated';
                            }
                        }
                    }
                    $results[] = $result;
                }
                if (!$dryRun) {
                    $this->stored = $stored;
                }

                return $results;
            }
        };
    }
}
