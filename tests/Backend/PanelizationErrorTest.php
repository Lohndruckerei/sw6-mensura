<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use PHPUnit\Framework\TestCase;

/**
 * Fehler `panelization.not_allowed` bei Platten (Rohformat 1.500 × 3.050 mm, Teilung nicht erlaubt): Ist die kürzere
 * Seite zu breit, nennt der Fehler sie und schlägt sie als `fix` vor (Vertrag). Passt die kürzere Seite schon und ist
 * nur die längere zu lang, nennt der Text die längere Seite, und es gibt keinen irreführenden `fix` an der kürzeren
 * (Probelauf Testphase 09.12.2026: 400 × 5.000 mm meldete „kürzere Seite höchstens 1.500 mm“).
 */
final class PanelizationErrorTest extends TestCase
{
    public function testShorterSideTooWideKeepsTheFixOnTheShorterSide(): void
    {
        $error = $this->panelizationError(1600, 1600);

        self::assertSame('format.width', $error['field']);
        self::assertSame(['format.width' => 1500], $error['fix']);
        self::assertStringContainsString('kürzere Seite höchstens 1.500 mm', $error['message']);
    }

    public function testOnlyTheLongerSideTooLongNamesTheLongerSideWithoutFix(): void
    {
        foreach ([[400, 5000, 'format.height'], [5000, 400, 'format.width']] as [$width, $height, $field]) {
            $error = $this->panelizationError($width, $height);

            self::assertSame($field, $error['field'], "$width × $height");
            self::assertArrayNotHasKey('fix', $error, "$width × $height: kein fix an der kürzeren Seite");
            self::assertStringContainsString('längere Seite höchstens 3.050 mm', $error['message']);
        }

        $en = $this->panelizationError(400, 5000, 'en');
        self::assertStringContainsString('longer side at most 3,050 mm', $en['message']);
    }

    public function testFittingPlateHasNoPanelizationError(): void
    {
        self::assertNull($this->panelizationError(1000, 3000, allowNone: true));
    }

    /** @return array<string, mixed>|null */
    private function panelizationError(int $width, int $height, string $language = 'de', bool $allowNone = false): ?array
    {
        $catalog = new Catalog(DemoCatalog::catalog($language, DemoCatalog::PRODUCT_ID));
        $request = [
            'schema' => 1,
            'productId' => DemoCatalog::PRODUCT_ID,
            'materialId' => DemoCatalog::MATERIAL_ALU,
            'format' => ['width' => $width, 'height' => $height],
            'motifs' => 1,
            'perMotif' => 1,
            'options' => ['farbigkeit' => '4-0', 'veredelung' => 'keine', 'schnitt' => 'recht', 'bohrung' => 'nein', 'datencheck' => 'check'],
            'deliveryValue' => 'at-5',
        ];
        $context = ContractTest::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE, $language);
        $api = json_decode((string) json_encode((new PriceEngine())->calculate($request, $catalog, $context)->toStoreApi()), true);

        foreach ($api['errors'] as $error) {
            if ($error['code'] === 'panelization.not_allowed') {
                return $error;
            }
        }
        if (!$allowNone) {
            self::fail("kein Fehler panelization.not_allowed für $width × $height");
        }

        return null;
    }
}
