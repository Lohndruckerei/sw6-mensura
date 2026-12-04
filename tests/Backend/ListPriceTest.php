<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use Lohndruckerei\Mensura\Service\ListPrice\ListPrice;
use PHPUnit\Framework\TestCase;

/** Listenpreis „ab“ (F2): Preis der Startkonfiguration als Shopware-Preis, nur bei gültigem Ergebnis, nur bei Änderung. */
final class ListPriceTest extends TestCase
{
    public function testStartConfigurationPriceNetAndGross(): void
    {
        // a01 mit den Vorgaben des Profils (Aluverbund 600 × 400, 1 Stück), Standardgruppe Gewerbe – wie der Konfigurator beim Start
        $defaults = DemoCatalog::catalog('de', DemoCatalog::PRODUCT_ID)['profile']['defaults'];
        $defaults['productId'] = DemoCatalog::PRODUCT_ID;
        $api = (new PriceEngine())->calculate($defaults, new Catalog(DemoCatalog::catalog('de', DemoCatalog::PRODUCT_ID)), ContractTest::context(DemoCatalog::CUSTOMER_GROUP_GEWERBE))->toStoreApi();
        $price = ListPrice::fromResult($api, 19.0);

        self::assertNotNull($price);
        self::assertSame(round((float) $api['price']['total'], 2), $price['net']);
        self::assertSame(round($price['net'] * 1.19, 2), $price['gross']);
    }

    public function testNoPriceForInvalidOrEmptyResults(): void
    {
        self::assertNull(ListPrice::fromResult(['valid' => false, 'price' => ['total' => 10.0]], 19.0), 'ungültig');
        self::assertNull(ListPrice::fromResult(['valid' => true], 19.0), 'ohne Preis (z. B. Pflichtgruppe ohne Vorauswahl)');
        self::assertNull(ListPrice::fromResult(['valid' => true, 'price' => ['total' => 0]], 19.0), '0 € nie als Listenpreis');
        self::assertSame(['net' => 12.5, 'gross' => 14.88], ListPrice::fromResult(['valid' => true, 'price' => ['total' => 12.5]], 19.0));
    }

    public function testWritesOnlyOnChange(): void
    {
        self::assertTrue(ListPrice::changed(null, null, ['net' => 12.5, 'gross' => 14.88]), 'noch kein Preis');
        self::assertFalse(ListPrice::changed(12.5, 14.88, ['net' => 12.5, 'gross' => 14.88]));
        self::assertFalse(ListPrice::changed(12.501, 14.879, ['net' => 12.5, 'gross' => 14.88]), 'unter einem halben Cent');
        self::assertTrue(ListPrice::changed(12.5, 14.88, ['net' => 12.51, 'gross' => 14.89]));
    }
}
