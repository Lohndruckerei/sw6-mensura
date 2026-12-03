<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Calculation\ShippingClass;
use Lohndruckerei\Mensura\Service\Cart\LineItemFactory;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use PHPUnit\Framework\TestCase;

/**
 * Versandklasse, längste Seite und Abholung im Payload `ldMensura` (INTEGRATION.md 1, Vertrag 03.12.2026).
 */
final class ShippingClassTest extends TestCase
{
    public function testDemoPlateFromMaterialWithLongestSideAndPickup(): void
    {
        $shipping = $this->shipping(DemoCatalog::catalog(), $this->config(['format' => ['width' => 1500, 'height' => 1000]]));

        self::assertSame(['shippingClass' => 'plate', 'longestSide' => 1500, 'pickupAllowed' => true], $shipping);
    }

    public function testOriginOptionValueBeforeMaterialBeforeCalculation(): void
    {
        $data = DemoCatalog::catalog();
        $alu = DemoCatalog::MATERIAL_ALU;
        $calculationId = $this->calculationOf($data, $alu);
        $data['materials'][$alu]['shippingClass'] = null;
        $data['calculations'][$calculationId]['shippingClass'] = 'parcel';
        self::assertSame('parcel', $this->shipping($data, $this->config([]))['shippingClass'], 'Kalkulation als letzter Rückfall');

        $data['materials'][$alu]['shippingClass'] = 'plate';
        self::assertSame('plate', $this->shipping($data, $this->config([]))['shippingClass'], 'Material vor Kalkulation');

        // zwei gesetzte Optionswerte: der erste in Set-Reihenfolge gewinnt; unbekannte Werte zählen nicht
        $config = $this->config([]);
        [$first, $second] = $this->selectedValueIds($data, $config);
        $data['values'][$first]['shippingClass'] = 'unbekannt';
        $data['values'][$second]['shippingClass'] = 'flat';
        self::assertSame('flat', $this->shipping($data, $config)['shippingClass'], 'unbekannter Wert übersprungen');
        $data['values'][$first]['shippingClass'] = 'parcel';
        self::assertSame('parcel', $this->shipping($data, $config)['shippingClass'], 'erster Wert in Set-Reihenfolge');
    }

    public function testNothingMaintainedGivesNull(): void
    {
        $data = DemoCatalog::catalog();
        $alu = DemoCatalog::MATERIAL_ALU;
        $data['materials'][$alu]['shippingClass'] = null;
        $data['materials'][$alu]['pickupAllowed'] = null;
        $data['calculations'][$this->calculationOf($data, $alu)]['shippingClass'] = null;

        $shipping = $this->shipping($data, $this->config(['format' => ['width' => 600, 'height' => 400]]));
        self::assertNull($shipping['shippingClass']);
        self::assertSame(600, $shipping['longestSide'], 'ohne Klasse: längere Seite');
        self::assertNull($shipping['pickupAllowed']);
        self::assertFalse(ShippingClass::isValid(null));
        self::assertFalse(ShippingClass::isValid('Plate'));
    }

    public function testRollUsesShorterSideAndFormatAdditionsCount(): void
    {
        $data = DemoCatalog::catalog();
        $alu = DemoCatalog::MATERIAL_ALU;
        $data['materials'][$alu]['shippingClass'] = 'roll';
        $config = $this->config(['format' => ['width' => 1500, 'height' => 1000]]);
        self::assertSame(1000, $this->shipping($data, $config)['longestSide'], 'roll: kürzere Seite');

        // Formatzugabe am ersten gewählten Wert: +20 mm Breite, +30 mm Höhe
        [$first] = $this->selectedValueIds($data, $config);
        $data['values'][$first]['widthAdd'] = 20;
        $data['values'][$first]['heightAdd'] = 30;
        self::assertSame(1030, $this->shipping($data, $config)['longestSide'], 'roll mit Formatzugabe');
        $data['materials'][$alu]['shippingClass'] = 'plate';
        self::assertSame(1520, $this->shipping($data, $config)['longestSide'], 'plate mit Formatzugabe');
    }

    public function testPanelizationUsesLargestPiece(): void
    {
        $request = json_decode((string) file_get_contents(__DIR__ . '/../../docs/contract/fixtures/calculate/folie-muster-teilung-automatisch.request.json'), true);
        $catalog = new Catalog(DemoCatalog::catalog('de', $request['productId']));
        $result = (new PriceEngine())->calculate($request, $catalog, ContractTest::context());
        $pieces = $result->getConfiguration()->panelization['plan']['pieces'] ?? [];
        self::assertCount(2, $pieces, 'Beispielfall wird geteilt (3000 × 1008 und 3000 × 1007)');

        $payload = LineItemFactory::payload($result, $catalog);
        self::assertSame('roll', $payload['shippingClass']);
        self::assertSame(1008, $payload['longestSide'], 'roll: kürzere Seite des größten Teils');
        self::assertSame(3000, ShippingClass::longestSide($result->getConfiguration(), $catalog, 'plate'), 'plate: längere Seite des größten Teils');
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $config
     *
     * @return array{shippingClass: ?string, longestSide: ?int, pickupAllowed: ?bool}
     */
    private function shipping(array $data, array $config): array
    {
        $catalog = new Catalog($data);
        $result = (new PriceEngine())->calculate($config, $catalog, ContractTest::context());
        $payload = LineItemFactory::payload($result, $catalog);

        return ['shippingClass' => $payload['shippingClass'], 'longestSide' => $payload['longestSide'], 'pickupAllowed' => $payload['pickupAllowed']];
    }

    /**
     * Gewählte Optionswerte in Set-Reihenfolge (wie die Engine sie normalisiert).
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $config
     *
     * @return list<string>
     */
    private function selectedValueIds(array $data, array $config): array
    {
        $ids = array_values((new PriceEngine())->calculate($config, new Catalog($data), ContractTest::context())->getConfiguration()->options);
        self::assertGreaterThanOrEqual(2, \count($ids));

        return $ids;
    }

    /** @param array<string, mixed> $data */
    private function calculationOf(array $data, string $materialId): string
    {
        foreach ($data['calculations'] as $id => $calculation) {
            if (\in_array($materialId, $calculation['materialIds'] ?? [], true)) {
                return (string) $id;
            }
        }
        self::fail('Kalkulation fehlt');
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function config(array $overrides): array
    {
        return $overrides + [
            'schema' => 1,
            'productId' => DemoCatalog::PRODUCT_ID,
            'materialId' => DemoCatalog::MATERIAL_ALU,
            'format' => ['width' => 600, 'height' => 400],
            'motifs' => 1,
            'perMotif' => 1,
            'options' => ['farbigkeit' => '4-0', 'veredelung' => 'keine', 'bohrung' => 'nein', 'schnitt' => 'recht'],
            'deliveryValue' => 'standard',
        ];
    }
}
