<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\CalculationResult;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Cart\LineItemFactory;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use PHPUnit\Framework\TestCase;

/**
 * Produktionszeit `ldMensura.productionDays` (Vertrag 16.12.2026, INTEGRATION.md 1/2, für Ordo A7): `deliveryDays` des
 * gebuchten Werts der Lieferzeit-Gruppe (Typ `delivery`) in Arbeitstagen, im Payload und im Schnappschuss; ohne
 * Lieferzeit-Gruppe oder ohne Tage null. Kein EK.
 */
final class ProductionDaysTest extends TestCase
{
    public function testBookedDeliveryDaysInPayloadAndSnapshot(): void
    {
        foreach (['at-5' => 5, 'at-3' => 3] as $delivery => $days) {
            $result = $this->calculate($delivery);
            $payload = LineItemFactory::payload($result, new Catalog($this->data()));

            self::assertSame($delivery, $payload['delivery']);
            self::assertSame($days, $payload['productionDays'], $delivery);
            self::assertSame($days, $result->toSnapshot()['productionDays'], $delivery);
        }
    }

    public function testHalfDayStaysNumber(): void
    {
        $result = $this->calculate('at-5', $this->withDays(0.5));

        self::assertSame(0.5, $result->productionDays());
        self::assertStringContainsString('"productionDays":0.5', (string) json_encode(LineItemFactory::payload($result, new Catalog($this->withDays(0.5)))));
    }

    public function testNullWithoutDaysAtValue(): void
    {
        $data = $this->withDays(null);
        $payload = LineItemFactory::payload($this->calculate('at-5', $data), new Catalog($data));

        self::assertArrayHasKey('productionDays', $payload, 'Pflichtschlüssel, auch wenn null');
        self::assertNull($payload['productionDays']);
    }

    public function testNullWithoutDeliveryGroup(): void
    {
        $data = $this->data();
        foreach ($data['groups'] as $id => $group) {
            if (($group['type'] ?? null) === 'delivery') {
                $data['groups'][$id]['type'] = 'standard';
            }
        }
        $result = $this->calculate('at-5', $data);

        self::assertNull($result->productionDays());
        self::assertNull($result->toSnapshot()['productionDays']);
        self::assertNull(LineItemFactory::payload($result, new Catalog($data))['productionDays']);
    }

    public function testSnapshotFieldHasNoPurchaseData(): void
    {
        $snapshot = $this->calculate('at-5')->toSnapshot();

        self::assertIsInt($snapshot['productionDays']);
        self::assertStringNotContainsString('purchase', (string) json_encode(['productionDays' => $snapshot['productionDays']]));
    }

    /** @param array<string, mixed>|null $data */
    private function calculate(string $delivery, ?array $data = null): CalculationResult
    {
        $request = [
            'schema' => 1,
            'productId' => DemoCatalog::PRODUCT_ID,
            'materialId' => DemoCatalog::MATERIAL_ALU,
            'format' => ['width' => 500, 'height' => 500],
            'motifs' => 1,
            'perMotif' => 1,
            'options' => ['farbigkeit' => '4-0', 'veredelung' => 'keine', 'schnitt' => 'recht', 'bohrung' => 'nein', 'datencheck' => 'check'],
            'deliveryValue' => $delivery,
        ];

        return (new PriceEngine())->calculate($request, new Catalog($data ?? $this->data()), ContractTest::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE));
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        return DemoCatalog::catalog('de', DemoCatalog::PRODUCT_ID);
    }

    /** @return array<string, mixed> Katalog, in dem der Wert at-5 die angegebenen Tage hat */
    private function withDays(int|float|null $days): array
    {
        $data = $this->data();
        foreach ($data['values'] as $id => $value) {
            if ($value['technicalName'] === 'at-5') {
                $data['values'][$id]['deliveryDays'] = $days;
            }
        }

        return $data;
    }
}
