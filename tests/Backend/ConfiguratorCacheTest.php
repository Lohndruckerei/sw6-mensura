<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Storefront\ConfiguratorCache;
use PHPUnit\Framework\TestCase;

/** HTTP-Cache der Produktseite (ENTWICKLUNG „Cache“): Regeln für Cache-Hash (a) und Invalidierung (b). */
final class ConfiguratorCacheTest extends TestCase
{
    private const GEWERBE = 'd1b7cd1014c3482b93d50cef59cfe1de';
    private const OTHER = '4ec8a08bcf464de940d53fe716a08071';

    public function testCustomerGroupOnlyWhenDifferentFromDefault(): void
    {
        self::assertNull(ConfiguratorCache::customerGroupPart(self::GEWERBE, self::GEWERBE), 'Standardgruppe: Hash wie bei Shopware');
        self::assertSame(self::OTHER, ConfiguratorCache::customerGroupPart(self::OTHER, self::GEWERBE));
        self::assertNull(ConfiguratorCache::customerGroupPart(null, self::GEWERBE));
    }

    public function testMensuraWritesInvalidateExceptOrderSnapshots(): void
    {
        foreach (['ld_mensura_calculation', 'ld_mensura_material_translation', 'ld_mensura_customer_group_rule', 'ld_mensura_customer_group_tier', 'ld_mensura_product_profile', 'ld_mensura_logistics_rule'] as $entity) {
            self::assertTrue(ConfiguratorCache::invalidates([$entity]), $entity);
        }
        self::assertFalse(ConfiguratorCache::invalidates(['ld_mensura_order_line_item', 'ld_mensura_order_line_item_logistics']), 'Bestellung');
        self::assertFalse(ConfiguratorCache::invalidates(['product', 'order', 'ld_vectura_rule']), 'fremde Entities');
        self::assertTrue(ConfiguratorCache::invalidates(['order', 'ld_mensura_option_value']));
        self::assertFalse(ConfiguratorCache::invalidates([]));
    }
}
