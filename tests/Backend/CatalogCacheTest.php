<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\CatalogCache;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use PHPUnit\Framework\TestCase;

/**
 * Katalog-Cache (M26-1 a): was gespeichert wird (nie EK), Schlüssel und wann er verworfen wird. Im laufenden Shop
 * zusätzlich tests/Backend/Shop/katalog-cache.php (Cache greift, Admin-Änderung wirkt sofort auf den Preis).
 */
final class CatalogCacheTest extends TestCase
{
    public function testStoresOnlyPartsWithoutPurchasePrices(): void
    {
        $data = EngineCatalog::catalog();
        $shared = CatalogCache::shareable(array_intersect_key($data, array_flip(CatalogCache::SHAREABLE)));
        self::assertSame(CatalogCache::SHAREABLE, array_values(array_intersect(CatalogCache::SHAREABLE, array_keys($shared))));
        self::assertDoesNotMatchRegularExpression('/purchase|margin|cost/i', json_encode($shared, \JSON_THROW_ON_ERROR), 'kein EK im Cache');

        // Teile mit EK, Kosten oder Aufschlägen werden abgewiesen
        foreach (['calculations', 'materials', 'customerGroupTiers', 'customerGroupRules', 'logisticsRules'] as $part) {
            try {
                CatalogCache::shareable(['profile' => [], $part => []]);
                self::fail($part . ' darf nicht in den Cache');
            } catch (\LogicException $e) {
                self::assertStringContainsString($part, $e->getMessage());
            }
        }
    }

    public function testRemovesPurchaseKeysAndRejectsObjects(): void
    {
        $shared = CatalogCache::shareable(['profile' => [
            'surchargePercent' => 5,
            'priceComponents' => [['type' => 'fixed', 'purchase' => 2.0, 'sale' => 3.0]],
            'pricePurchase' => 1.0,
            'goodsContributionMargin' => 1.0,
        ]]);
        self::assertSame(['profile' => ['surchargePercent' => 5, 'priceComponents' => [['type' => 'fixed', 'sale' => 3.0]]]], $shared);

        $this->expectException(\LogicException::class);
        CatalogCache::shareable(['values' => ['a' => ['validFrom' => new \DateTimeImmutable()]]]);
    }

    public function testSalePriceUnchangedWithCachedParts(): void
    {
        // Der Verkaufspreis rechnet mit dem bereinigten Teil genauso wie mit dem vollständigen Katalog
        $data = EngineCatalog::catalog();
        $data['profile']['priceComponents'] = [['type' => 'fixed', 'purchase' => 4.0, 'sale' => 7.5]];
        $cached = CatalogCache::shareable(array_intersect_key($data, array_flip(CatalogCache::SHAREABLE))) + $data;
        $config = [
            'schema' => 1,
            'productId' => EngineCatalog::PRODUCT_ID,
            'materialId' => EngineCatalog::MATERIAL_ALU,
            'format' => ['width' => 600, 'height' => 400],
            'motifs' => 1,
            'perMotif' => 3,
            'options' => ['farbigkeit' => '4-0', 'veredelung' => 'keine', 'bohrung' => 'nein', 'schnitt' => 'recht'],
            'deliveryValue' => 'standard',
        ];
        $engine = new PriceEngine();
        $full = $engine->calculate($config, new Catalog($data), ContractTest::context())->toStoreApi();
        $fromCache = $engine->calculate($config, new Catalog($cached), ContractTest::context())->toStoreApi();
        self::assertTrue($full['valid'], json_encode($full['errors'] ?? [], \JSON_UNESCAPED_UNICODE) ?: '');
        self::assertGreaterThan(0, $full['price']['total']);
        self::assertSame($full['price'], $fromCache['price']);
    }

    public function testKeyPerProductSalesChannelLanguageCustomerGroupAndSchema(): void
    {
        $base = ['p1', 'sc1', ['de', 'en'], 'cg1', 'live', '17-2026-12-07'];
        $key = CatalogCache::key(...$base);
        self::assertSame($key, CatalogCache::key(...$base));
        foreach ([0 => 'p2', 1 => 'sc2', 2 => ['en'], 3 => 'cg2', 4 => 'draft', 5 => '18-2026-12-07'] as $index => $other) {
            $changed = $base;
            $changed[$index] = $other;
            self::assertNotSame($key, CatalogCache::key(...$changed), 'Teil ' . $index);
        }
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_.-]+$/', $key, 'gültiger PSR-6-Schlüssel');
    }

    public function testInvalidatedByMasterDataProductsAndMediaNotByOrders(): void
    {
        $entities = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../src/Core/Content')) as $file) {
            if (!str_ends_with((string) $file, 'Definition.php')) {
                continue;
            }
            preg_match("/ENTITY_NAME = '([a-z_]+)'/", (string) file_get_contents((string) $file), $match);
            if (!isset($match[1]) || str_starts_with($match[1], 'ld_mensura_order_line_item')) {
                continue;
            }
            self::assertTrue(CatalogCache::invalidates([$match[1]]), $match[1]);
            ++$entities;
        }
        self::assertGreaterThan(20, $entities, 'alle Mensura-Stammdaten-Entities gefunden');
        foreach (['ld_mensura_option_value', 'ld_mensura_option_value_translation', 'ld_mensura_option_set_group', 'ld_mensura_product_profile', 'product', 'media'] as $entity) {
            self::assertTrue(CatalogCache::invalidates([$entity]), $entity);
        }
        self::assertFalse(CatalogCache::invalidates(['ld_mensura_order_line_item', 'ld_mensura_order_line_item_logistics', 'order', 'order_line_item']));
        self::assertFalse(CatalogCache::invalidates([]));
    }
}
