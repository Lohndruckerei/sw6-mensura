<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder;
use Lohndruckerei\Mensura\Service\Calculation\OptionInput;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Cart\LineItemFactory;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use Lohndruckerei\Mensura\Service\Repeat\RepeatOf;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Farbfelder und freie Eingabe (Vertrag swatches/input, M31-1 Punkt 3): Prüfung des Texts, sichere Muster (kein ReDoS),
 * Engine (inputs, Fehler, Preis unverändert), Payload, Schnappschuss und repeatOf. Demo-Produkt Folienplott.
 */
final class OptionInputTest extends TestCase
{
    private const SONDER = ['folienfarbe' => 'sonderfarbe'];

    /** @return iterable<string, array{string}> */
    public static function safePatterns(): iterable
    {
        foreach ([
            '[0-9]{3}-[0-9]{3}', '751-\d{3}', 'RAL ?[0-9]{4}', '(RAL|ral) ?\d{4}', '([A-Z]{2}-)?[0-9]+', '[A-Za-z0-9 .\-/]{1,30}',
            '(?:Pantone|PMS) \d{3,4} ?C', '\w+', '.*', '[^<>]+', 'x\.y', 'a{2,}',
        ] as $pattern) {
            yield $pattern => [$pattern];
        }
    }

    #[DataProvider('safePatterns')]
    public function testSafePatternAccepted(string $pattern): void
    {
        self::assertNull(OptionInput::patternViolation($pattern));
    }

    /** @return iterable<string, array{string}> */
    public static function unsafePatterns(): iterable
    {
        foreach ([
            '(a+)+', '(a|aa)*', '(\d+)*x', '((ab)*)+', '(a|b){2,}', '(.*a){20}', // verschachtelte Wiederholung (ReDoS)
            '(a)\1', '(?=a)a', '(?<n>a)', '(?i)abc', 'a++', '[[:alpha:]]', '[]a]', '\p{L}', '\x{41}', '\Aabc', // nicht ECMAScript/PCRE-gleich
            '(abc', 'abc)', '*a', 'a{1001}', 'a{3,1}', '{', 'a]', str_repeat('a', 201), "a\nb",
        ] as $pattern) {
            yield $pattern => [$pattern];
        }
    }

    #[DataProvider('unsafePatterns')]
    public function testUnsafePatternRejected(string $pattern): void
    {
        self::assertNotNull(OptionInput::patternViolation($pattern), $pattern);
        self::assertNull(OptionInput::settings(['input' => ['pattern' => $pattern]])['pattern'], 'zur Laufzeit ignoriert');
    }

    public function testCheckTrimsAndValidates(): void
    {
        $settings = ['required' => true, 'maxLength' => 10, 'pattern' => '[0-9]{3}-[0-9]{3}'];
        self::assertSame(['text' => '751-031', 'error' => null, 'reason' => null], OptionInput::check("  751-031\t ", $settings));
        self::assertSame(OptionInput::ERROR_REQUIRED, OptionInput::check('   ', $settings)['error']);
        self::assertSame(OptionInput::ERROR_REQUIRED, OptionInput::check(null, $settings)['error']);
        self::assertSame(['text' => null, 'error' => null, 'reason' => null], OptionInput::check('', ['required' => false] + $settings));
        self::assertSame(OptionInput::REASON_PATTERN, OptionInput::check('751-31', $settings)['reason'], 'ganzer Text muss passen');
        self::assertSame(OptionInput::REASON_PATTERN, OptionInput::check('x751-031', $settings)['reason']);
        self::assertSame(OptionInput::REASON_TOO_LONG, OptionInput::check('751-031-999', $settings)['reason']);
        self::assertSame(OptionInput::REASON_CHARACTERS, OptionInput::check("751\n031", $settings)['reason']);
        self::assertSame(OptionInput::REASON_CHARACTERS, OptionInput::check("751\u{200B}031", $settings)['reason'], 'unsichtbare Formatzeichen');
        self::assertSame(OptionInput::REASON_CHARACTERS, OptionInput::check("\xff\xfe", $settings)['reason'], 'kein UTF-8');
        self::assertSame('Größe 3', OptionInput::check('Größe 3', ['required' => true, 'maxLength' => 7, 'pattern' => null])['text'], 'Länge in Zeichen');
    }

    public function testSettingsDefaultsAndLimits(): void
    {
        self::assertNull(OptionInput::settings(['input' => null]));
        self::assertSame(['required' => false, 'maxLength' => 60, 'pattern' => null], OptionInput::settings(['input' => []]));
        self::assertSame(200, OptionInput::settings(['input' => ['maxLength' => 5000]])['maxLength']);
        self::assertNull(OptionInput::settingsViolation(['required' => true, 'maxLength' => 200, 'pattern' => '']));
        self::assertNotNull(OptionInput::settingsViolation(['maxLength' => 201]));
        self::assertNotNull(OptionInput::settingsViolation(['maxLength' => 0]));
        self::assertNotNull(OptionInput::settingsViolation(['required' => 'ja']));
        self::assertNotNull(OptionInput::settingsViolation(['label' => 'x']), 'Texte gehören in die Übersetzung');
        self::assertNotNull(OptionInput::settingsViolation(['pattern' => '(a+)+']));
        self::assertNotNull(OptionInput::settingsViolation(['a', 'b']));
        self::assertNull(OptionInput::colorViolation('#D4202C'));
        self::assertNotNull(OptionInput::colorViolation('d4202c'));
        self::assertNotNull(OptionInput::colorViolation('#d4202'));
    }

    /** Muster, das ohne Schutz katastrophal zurücksetzt: Laufzeit bleibt klein, Ergebnis „passt nicht“. */
    public function testRuntimeGuardAgainstBacktracking(): void
    {
        $start = microtime(true);
        self::assertFalse(OptionInput::matches('(a+)+b', str_repeat('a', 200)));
        self::assertLessThan(1.0, microtime(true) - $start);
    }

    public function testEngineRequiredInvalidAndPriceUnchanged(): void
    {
        $catalog = $this->catalog();
        $missing = $this->calculate(['inputs' => []], $catalog);
        self::assertFalse($missing['valid']);
        self::assertSame([['code' => 'option.input_required', 'message' => 'Sonderfarbe: Bitte „Farbnummer“ angeben', 'field' => 'inputs.folienfarbe']], $missing['errors']);

        $a = $this->calculate(['inputs' => ['folienfarbe' => ' 751-031 ']], $catalog);
        $b = $this->calculate(['inputs' => ['folienfarbe' => 'RAL 3020']], $catalog);
        self::assertTrue($a['valid']);
        self::assertSame(['folienfarbe' => '751-031'], (array) $a['configuration']['inputs']);
        self::assertSame($a['price'], $b['price'], 'der Text ändert den Preis nie');

        // nicht Pflicht: ohne Eingabe gültig, derselbe Preis wie mit Eingabe
        $optional = $this->catalog(['required' => false, 'maxLength' => 30]);
        $none = $this->calculate([], $optional);
        self::assertTrue($none['valid']);
        self::assertArrayNotHasKey('inputs', $none['configuration']);
        self::assertSame($a['price'], $none['price']);

        $tooLong = $this->calculate(['inputs' => ['folienfarbe' => str_repeat('9', 31)]], $catalog);
        self::assertSame('option.input_invalid', $tooLong['errors'][0]['code']);
        self::assertSame('Sonderfarbe: „Farbnummer“ – höchstens 30 Zeichen', $tooLong['errors'][0]['message']);
        self::assertArrayNotHasKey('inputs', $tooLong['configuration'], 'ungültiger Text wird nicht übernommen');

        $pattern = $this->catalog(['required' => true, 'maxLength' => 30, 'pattern' => '751-\d{3}']);
        $wrong = $this->calculate(['inputs' => ['folienfarbe' => 'RAL 3020']], $pattern);
        self::assertSame('Sonderfarbe: „Farbnummer“ – die Angabe passt nicht zum erwarteten Format (Beispiel: z. B. 751-031 oder RAL 3020)', $wrong['errors'][0]['message']);
        $en = $this->calculate(['inputs' => ['folienfarbe' => "751\n031"]], $this->catalog(null, 'en'), 'en');
        self::assertSame(['code' => 'option.input_invalid', 'message' => 'Special colour: “Colour number” – control characters such as line breaks are not allowed', 'field' => 'inputs.folienfarbe'], $en['errors'][0]);
    }

    public function testInputsOnlyForChosenValueWithInput(): void
    {
        $result = $this->calculate(['options' => ['folienfarbe' => 'rot'], 'inputs' => ['folienfarbe' => '751-031', 'gibtsnicht' => 'x']], $this->catalog());
        self::assertTrue($result['valid']);
        self::assertArrayNotHasKey('inputs', $result['configuration'], 'Wert ohne input: Eingabe fällt still weg');
        self::assertSame([], $result['hints']);
        self::assertTrue($this->calculate(['inputs' => 'kaputt'], $this->catalog(['required' => false]))['valid']);
    }

    public function testPayloadSnapshotAndRepeat(): void
    {
        $catalog = new Catalog(DemoCatalog::catalog('de', DemoCatalog::PRODUCT_PLOTT));
        $request = $this->request(['inputs' => ['folienfarbe' => '751-031']]);
        $result = (new PriceEngine())->calculate($request, $catalog, ContractTest::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE));
        $payload = LineItemFactory::payload($result, $catalog);
        self::assertSame([['group' => 'folienfarbe', 'groupName' => 'Folienfarbe', 'value' => 'sonderfarbe', 'valueName' => 'Sonderfarbe', 'input' => '751-031']], $payload['options']);
        self::assertSame('O751-1000x500', $payload['sku'], 'Text nicht in der sku');
        self::assertSame(['folienfarbe' => '751-031'], $payload['configuration']['inputs']);
        self::assertSame(['folienfarbe' => '751-031'], $result->toSnapshot()['configuration']['inputs']);

        // ohne Eingabe (Standardfarbe) fehlt das Feld
        $plain = LineItemFactory::payload((new PriceEngine())->calculate($this->request(['options' => ['folienfarbe' => 'rot']]), $catalog, ContractTest::context()), $catalog);
        self::assertArrayNotHasKey('input', $plain['options'][0]);

        // „Einstellungen wie …“: Liste früherer Positionen trägt die Eingabe
        $entry = RepeatOf::listEntry(['lineItemId' => 'ABC', 'orderNumber' => '10400', 'position' => 1, 'orderDateTime' => null, 'label' => 'Folienplott', 'ldMensura' => json_encode($payload)]);
        self::assertSame('751-031', $entry['options'][0]['input']);
    }

    public function testConfiguratorSwatchesAndInput(): void
    {
        $data = (new ConfiguratorBuilder())->build($this->catalog(null, 'en'), ContractTest::context(null, 'en'));
        $group = $data['groups'][0];
        self::assertSame('swatches', $group['displayType']);
        $values = array_column($group['values'], null, 'technicalName');
        self::assertSame(['#d4202c', '751-031'], [$values['rot']['color'], $values['rot']['code']]);
        self::assertArrayNotHasKey('input', $values['rot']);
        self::assertSame(['label' => 'Colour number', 'placeholder' => 'e.g. 751-031 or RAL 3020', 'helpText' => 'Oracal number, RAL or Pantone – we produce in this colour.', 'required' => true, 'maxLength' => 30, 'pattern' => null], $values['sonderfarbe']['input']);
    }

    /**
     * @param array<string, mixed>|null $input Einstellung der Sonderfarbe (null = Demo)
     */
    private function catalog(?array $input = null, string $language = 'de'): Catalog
    {
        $data = DemoCatalog::catalog($language, DemoCatalog::PRODUCT_PLOTT);
        if ($input !== null) {
            $data['values'][DemoCatalog::valueId('folienfarbe', 'sonderfarbe')]['input'] = $input;
        }

        return new Catalog($data);
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private function request(array $extra = []): array
    {
        return $extra + [
            'schema' => 1,
            'productId' => DemoCatalog::PRODUCT_PLOTT,
            'materialId' => DemoCatalog::MATERIAL_PLOTT,
            'format' => ['width' => 1000, 'height' => 500],
            'motifs' => 1,
            'perMotif' => 4,
            'options' => self::SONDER,
        ];
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private function calculate(array $extra, Catalog $catalog, string $language = 'de'): array
    {
        $result = (new PriceEngine())->calculate($this->request($extra), $catalog, ContractTest::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE, $language));

        return json_decode((string) json_encode($result->toStoreApi(), \JSON_PRESERVE_ZERO_FRACTION), true);
    }
}
