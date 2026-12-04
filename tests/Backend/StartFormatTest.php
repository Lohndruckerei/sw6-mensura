<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use PHPUnit\Framework\TestCase;

/**
 * Startformat (Entscheidung I9, 04.12.2026): Produktprofil, dann Kalkulation (startWidth/startHeight), dann 500 × 500 –
 * immer auf die Grenzen des Startmaterials beschränkt. Feste Formate: PriceEngineTest (Standard der Format-Gruppe).
 */
final class StartFormatTest extends TestCase
{
    private const ALU_CALC = '836e95bf448859564bbbf8497a1c035f';
    private const ALU = '0194e1a0000070008000000000000b01';

    public function testProfileStartFormatFirst(): void
    {
        self::assertSame(['width' => 600, 'height' => 400], $this->start($this->catalog()));
    }

    public function testDefault500WithoutProfileOrCalculation(): void
    {
        $data = $this->catalog();
        unset($data['profile']['defaults']['format']);
        self::assertSame(['width' => 500, 'height' => 500], $this->start($data));
    }

    public function testCalculationStartFormat(): void
    {
        $data = $this->catalog();
        unset($data['profile']['defaults']['format']);
        $data['calculations'][self::ALU_CALC]['startWidth'] = 1000;
        $data['calculations'][self::ALU_CALC]['startHeight'] = 700;
        self::assertSame(['width' => 1000, 'height' => 700], $this->start($data));
    }

    public function testClampedToLimitsOfStartMaterial(): void
    {
        $data = $this->catalog();
        unset($data['profile']['defaults']['format']);
        $data['materials'][self::ALU]['widthMax'] = 300;                // Material schmaler als 500
        $data['calculations'][self::ALU_CALC]['heightMin'] = 800;       // Kalkulation verlangt mehr Höhe
        self::assertSame(['width' => 300, 'height' => 800], $this->start($data));

        $data['profile']['defaults']['format'] = ['width' => 2000, 'height' => 400];  // auch das Profil-Startformat
        self::assertSame(['width' => 300, 'height' => 800], $this->start($data));
    }

    public function testCustomerInputIsNeverClamped(): void
    {
        $data = $this->catalog();
        $data['materials'][self::ALU]['widthMax'] = 300;
        $request = ['schema' => 1, 'productId' => DemoCatalog::PRODUCT_ID, 'materialId' => self::ALU, 'format' => ['width' => 400, 'height' => 400]];
        $api = (new PriceEngine())->calculate($request, new Catalog($data), ContractTest::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE))->toStoreApi();
        self::assertSame(400, $api['configuration']['format']['width']);
        self::assertContains('format.width_max', array_column($api['errors'], 'code'), 'Fehler statt stiller Korrektur');
    }

    /** @return array<string, mixed> */
    private function catalog(): array
    {
        return DemoCatalog::catalog('de', DemoCatalog::PRODUCT_ID);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{width: int, height: int}
     */
    private function start(array $data): array
    {
        $out = (new ConfiguratorBuilder())->build(new Catalog($data), ContractTest::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE));

        return array_intersect_key($out['defaults']['format'], ['width' => 0, 'height' => 0]);
    }
}
