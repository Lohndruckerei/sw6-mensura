<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Calculation\CalculationContext;
use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder;
use Lohndruckerei\Mensura\Service\Calculation\Layout;
use Lohndruckerei\Mensura\Service\Demo\DemoCatalog;
use PHPUnit\Framework\TestCase;

/**
 * Darstellung je Material (KONZEPT 3c, 04.12.2026): `layout` beim Start = Startmaterial vor Produktprofil vor
 * Plugin-Einstellung; `materials[].layout` je Material (null = nicht gesetzt). Unbekannte Werte zählen als nicht gesetzt.
 */
final class ConfiguratorLayoutTest extends TestCase
{
    private const ALU = '0194e1a0000070008000000000000b01';   // Startmaterial von a01
    private const ACRYL = '0194e1a0000070008000000000000b02';

    public function testPluginSettingWhenNothingElseIsSet(): void
    {
        $data = $this->build([], null, Layout::GUIDED);
        self::assertSame('guided', $data['layout']);
        self::assertSame('guided', $data['profileLayout']);
        self::assertSame([null, null], array_column($data['materials'], 'layout'));
    }

    public function testProductProfileBeforePluginSetting(): void
    {
        $data = $this->build([], 'compact', Layout::GUIDED);
        self::assertSame(['compact', 'compact'], [$data['layout'], $data['profileLayout']]);
    }

    public function testStartMaterialBeforeProductProfile(): void
    {
        $data = $this->build([self::ALU => 'simple'], 'guided', Layout::COMPACT);
        self::assertSame('simple', $data['layout']);
        self::assertSame('guided', $data['profileLayout'], 'Wechsel auf ein Material ohne eigenes layout: Profil');
        self::assertSame(['simple', null], array_column($data['materials'], 'layout'));
    }

    public function testOtherMaterialOnlyInItsOwnEntry(): void
    {
        $data = $this->build([self::ACRYL => 'simple'], 'guided', Layout::COMPACT);
        self::assertSame('guided', $data['layout'], 'Start mit Alu: Darstellung des Profils');
        self::assertSame('guided', $data['profileLayout']);
        self::assertSame([null, 'simple'], array_column($data['materials'], 'layout'), 'Wechsel auf Acryl: Frontend schaltet auf simple');
    }

    public function testTilesEverywhere(): void
    {
        // P1 c (07.12.2026): vierte Darstellung „Kacheln“ an Material, Produktprofil und Plugin-Einstellung
        $plugin = $this->build([], null, Layout::TILES);
        self::assertSame(['tiles', 'tiles'], [$plugin['layout'], $plugin['profileLayout']]);
        $data = $this->build([self::ACRYL => 'tiles'], 'tiles', Layout::SIMPLE);
        self::assertSame(['tiles', 'tiles'], [$data['layout'], $data['profileLayout']]);
        self::assertSame([null, 'tiles'], array_column($data['materials'], 'layout'));
    }

    public function testUnknownValuesCountAsNotSet(): void
    {
        $data = $this->build([self::ALU => 'kachel'], 'kachel', 'kachel');
        self::assertSame(['compact', 'compact'], [$data['layout'], $data['profileLayout']]);
        self::assertSame([null, null], array_column($data['materials'], 'layout'));
    }

    /**
     * @param array<string, string> $materialLayouts
     *
     * @return array<string, mixed>
     */
    private function build(array $materialLayouts, ?string $profileLayout, string $pluginLayout): array
    {
        $data = DemoCatalog::catalog('de', DemoCatalog::PRODUCT_ID);
        foreach ($materialLayouts as $id => $layout) {
            $data['materials'][$id]['layout'] = $layout;
        }
        $data['profile']['layout'] = $profileLayout;
        $context = new CalculationContext(
            customerGroupId: DemoCatalog::CUSTOMER_GROUP_GEWERBE,
            language: 'de',
            now: new \DateTimeImmutable('2026-11-06 10:00', new \DateTimeZone('Europe/Berlin')),
            storefrontLayout: $pluginLayout,
        );

        return (new ConfiguratorBuilder())->build(new Catalog($data), $context);
    }
}
