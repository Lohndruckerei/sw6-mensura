<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Integration\VocabularyProvider;
use PHPUnit\Framework\TestCase;

/**
 * Vokabular-Dienst für Opus (INTEGRATION.md 5.1): Aufbau der Antwort aus Datenbankzeilen, ohne Datenbank.
 * Die SQL-Abfragen (aktiv, Sprache mit Rückfall, Sortierung) liefern die Zeilen; hier zählt, was daraus wird.
 */
final class VocabularyProviderTest extends TestCase
{
    public function testShapeAndSchema(): void
    {
        $vocabulary = VocabularyProvider::assemble(
            [['k' => 'acryl', 'label' => 'Acrylglasplatten']],
            [['k' => 'alu-3mm', 'label' => 'Alu-Verbund 3 mm']],
            [['k' => 'laminat', 'label' => 'Laminat'], ['k' => 'druck', 'label' => 'Druck']],
            [
                ['g' => 'laminat', 'k' => 'matt', 'label' => 'Matt'],
                ['g' => 'laminat', 'k' => 'glanz', 'label' => 'Glanz'],
            ],
        );

        self::assertSame([
            'schema' => VocabularyProvider::SCHEMA,
            'calculations' => ['acryl' => 'Acrylglasplatten'],
            'materials' => ['alu-3mm' => 'Alu-Verbund 3 mm'],
            'optionGroups' => [
                'laminat' => ['label' => 'Laminat', 'values' => ['matt' => 'Matt', 'glanz' => 'Glanz']],
                'druck' => ['label' => 'Druck', 'values' => []],
            ],
        ], $vocabulary);
        self::assertSame(1, VocabularyProvider::SCHEMA);
    }

    public function testEmptyNameFallsBackToTechnicalName(): void
    {
        $vocabulary = VocabularyProvider::assemble(
            [['k' => 'acryl', 'label' => '  ']],
            [['k' => 'alu-3mm', 'label' => null]],
            [['k' => 'laminat', 'label' => '']],
            [['g' => 'laminat', 'k' => 'matt', 'label' => null]],
        );

        self::assertSame(['acryl' => 'acryl'], $vocabulary['calculations']);
        self::assertSame(['alu-3mm' => 'alu-3mm'], $vocabulary['materials']);
        self::assertSame(['label' => 'laminat', 'values' => ['matt' => 'matt']], $vocabulary['optionGroups']['laminat']);
    }

    public function testFirstEntryWinsOnDuplicateTechnicalName(): void
    {
        $vocabulary = VocabularyProvider::assemble(
            [['k' => 'acryl', 'label' => 'Erste'], ['k' => 'acryl', 'label' => 'Zweite']],
            [['k' => 'alu', 'label' => 'Erstes'], ['k' => 'alu', 'label' => 'Zweites']],
            [['k' => 'laminat', 'label' => 'Erste Gruppe'], ['k' => 'laminat', 'label' => 'Zweite Gruppe']],
            [['g' => 'laminat', 'k' => 'matt', 'label' => 'Matt'], ['g' => 'laminat', 'k' => 'matt', 'label' => 'Matt 2']],
        );

        self::assertSame(['acryl' => 'Erste'], $vocabulary['calculations']);
        self::assertSame(['alu' => 'Erstes'], $vocabulary['materials']);
        self::assertSame(['label' => 'Erste Gruppe', 'values' => ['matt' => 'Matt']], $vocabulary['optionGroups']['laminat']);
    }

    public function testSameValueNameInDifferentGroupsAndUnknownOrEmptyKeysSkipped(): void
    {
        $vocabulary = VocabularyProvider::assemble(
            [['k' => '', 'label' => 'ohne Schlüssel'], ['k' => null, 'label' => 'null']],
            [],
            [['k' => 'laminat', 'label' => 'Laminat'], ['k' => 'kaschierung', 'label' => 'Kaschierung']],
            [
                ['g' => 'laminat', 'k' => 'keins', 'label' => 'Kein Laminat'],
                ['g' => 'kaschierung', 'k' => 'keins', 'label' => 'Keine Kaschierung'],
                ['g' => 'unbekannt', 'k' => 'x', 'label' => 'Gruppe fehlt'],
                ['g' => 'laminat', 'k' => ' ', 'label' => 'leer'],
            ],
        );

        self::assertSame([], $vocabulary['calculations']);
        self::assertSame([], $vocabulary['materials']);
        self::assertSame(['keins' => 'Kein Laminat'], $vocabulary['optionGroups']['laminat']['values']);
        self::assertSame(['keins' => 'Keine Kaschierung'], $vocabulary['optionGroups']['kaschierung']['values']);
        self::assertArrayNotHasKey('unbekannt', $vocabulary['optionGroups']);
    }

    public function testNoDataGivesEmptyVocabulary(): void
    {
        self::assertSame(
            ['schema' => 1, 'calculations' => [], 'materials' => [], 'optionGroups' => []],
            VocabularyProvider::assemble([], [], [], []),
        );
    }
}
