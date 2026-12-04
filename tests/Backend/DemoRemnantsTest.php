<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Import\DemoRemnants;
use Lohndruckerei\Mensura\Service\Import\ImportCleanup;
use PHPUnit\Framework\TestCase;

/** Demo-Reste (G18 a): feste Liste, Geschütztes (folie, cd-*, muster-*, Demo-Produkte) hält Datensätze fest, nie stilles Mitlöschen. */
final class DemoRemnantsTest extends TestCase
{
    public function testRemovesListedRemnantsButKeepsWhatProtectedRecordsUse(): void
    {
        $plan = DemoRemnants::plan($this->rows());

        self::assertSame([
            'ld_mensura_product_profile_option' => ['ppo-sw-kanten'],
            'ld_mensura_calculation_option_value' => ['cov-acryl-standard', 'cov-acryl-express', 'cov-acryl-kanten'],
            'ld_mensura_option_set_group' => ['osg-alu-kanten'],
            'ld_mensura_option_value' => ['v-express', 'v-kanten-nein', 'v-lam-matt'],
            'ld_mensura_option_group' => ['g-kanten'],
            'ld_mensura_option_set' => ['s-alu'],
        ], $plan['delete']);
        self::assertSame([], $plan['conflicts']);
        self::assertContains('Wert lieferzeit|standard bleibt, genutzt von folie', $plan['kept'], 'folie hält den Wert, nur die Zuordnung an acryl geht');
        self::assertContains('Optionsset plattenveredelung-acryl bleibt, genutzt von Material cd-acryl-3mm', $plan['kept']);
        self::assertContains('Material alu-3mm: Optionsset plattenveredelung-alu entfällt (Feld wird leer)', $plan['hints']);
        self::assertContains('Profil MENSURA-DEMO-ALU (Demo-Produkt) nutzt acryl – die entfernten Werte fallen dort mit weg', $plan['hints']);
        self::assertNotContains('v-other', $plan['delete']['ld_mensura_option_value'], 'nicht gelistete Werte bleiben');
    }

    public function testRulesOfRealArticlesNamingARemnantAreAConflict(): void
    {
        $rows = $this->rows();
        $rows['ld_mensura_product_profile_option'][] = ['id' => 'ppo-sw-rule', 'productProfileId' => 'p-sw', 'optionGroupId' => 'g-veredelung', 'materialId' => null, 'valueIds' => ['v-lam-matt'], 'defaultValueId' => null];
        $rows['ld_mensura_product_profile_option'][] = ['id' => 'ppo-demo-rule', 'productProfileId' => 'p-demo', 'optionGroupId' => 'g-lieferzeit', 'materialId' => null, 'valueIds' => null, 'defaultValueId' => 'v-express'];

        $plan = DemoRemnants::plan($rows);

        self::assertSame(['Profil SW10300: Regel zu „veredelung“ nennt veredelung|lam-matt – Regel erst anpassen'], $plan['conflicts']);
        self::assertContains('Wert lieferzeit|express bleibt, genutzt von Profil MENSURA-DEMO-ALU', $plan['kept'], 'Demo-Produkt hält den Wert');
        self::assertNotContains('v-express', $plan['delete']['ld_mensura_option_value']);
    }

    public function testDemoProfilesKeepTheKantenGroup(): void
    {
        $rows = $this->rows();
        $rows['ld_mensura_product_profile_option'][] = ['id' => 'ppo-demo-kanten', 'productProfileId' => 'p-demo', 'optionGroupId' => 'g-kanten', 'materialId' => null, 'valueIds' => null, 'defaultValueId' => null];

        $plan = DemoRemnants::plan($rows);

        self::assertArrayNotHasKey('ld_mensura_option_group', $plan['delete']);
        self::assertContains('Gruppe kanten bleibt (Werte oder Sets bleiben)', $plan['kept']);
        self::assertNotContains('ppo-demo-kanten', $plan['delete']['ld_mensura_product_profile_option'], 'Regel des Demo-Produkts bleibt');
        self::assertSame(['ppo-sw-kanten'], $plan['delete']['ld_mensura_product_profile_option']);
    }

    public function testProtectedNames(): void
    {
        foreach ([['folie', 'calculation'], ['folie-a', 'material'], ['cd-acryl', 'calculation'], ['muster-x', 'material']] as [$name, $kind]) {
            self::assertTrue(DemoRemnants::isProtected($name, $kind), $name);
        }
        foreach ([['acryl', 'calculation'], ['folie-a', 'calculation'], ['folie', 'material'], ['alu-3mm', 'material']] as [$name, $kind]) {
            self::assertFalse(DemoRemnants::isProtected($name, $kind), $name);
        }
        self::assertFalse(DemoRemnants::isProtectedProfile('SW10300'));
        self::assertTrue(DemoRemnants::isProtectedProfile('MENSURA-DEMO-ALU'));
    }

    public function testCombinedPlanKeepsOneDeleteOrder(): void
    {
        $rows = $this->rows();
        $rows['ld_mensura_calculation'][] = ['id' => 'c-ld', 'technicalName' => 'ld-folie', 'optionSetId' => null];
        $rows['ld_mensura_calculation_option_value'][] = ['id' => 'cov-ld', 'calculationId' => 'c-ld', 'materialId' => null, 'optionValueId' => 'v-other'];

        $plan = ImportCleanup::plan($rows, 'ld-', false, true);

        self::assertSame(['cov-ld', 'cov-acryl-standard', 'cov-acryl-express', 'cov-acryl-kanten'], $plan['delete']['ld_mensura_calculation_option_value']);
        self::assertSame([
            'ld_mensura_product_profile_option', 'ld_mensura_calculation_option_value', 'ld_mensura_option_set_group', 'ld_mensura_option_value',
            'ld_mensura_calculation', 'ld_mensura_option_set', 'ld_mensura_option_group',
        ], array_keys($plan['delete']), 'Abhängige vor Werten, Werte vor Wurzeln');
        self::assertSame(['c-ld'], $plan['delete']['ld_mensura_calculation']);
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function rows(): array
    {
        return [
            'ld_mensura_calculation' => [
                ['id' => 'c-acryl', 'technicalName' => 'acryl', 'optionSetId' => null],
                ['id' => 'c-folie', 'technicalName' => 'folie', 'optionSetId' => null],
            ],
            'ld_mensura_material' => [
                ['id' => 'm-alu', 'technicalName' => 'alu-3mm', 'optionSetId' => 's-alu'],
                ['id' => 'm-cd', 'technicalName' => 'cd-acryl-3mm', 'optionSetId' => 's-acryl'],
            ],
            'ld_mensura_option_set' => [
                ['id' => 's-alu', 'technicalName' => 'plattenveredelung-alu'],
                ['id' => 's-acryl', 'technicalName' => 'plattenveredelung-acryl'],
            ],
            'ld_mensura_option_group' => [
                ['id' => 'g-lieferzeit', 'technicalName' => 'lieferzeit'],
                ['id' => 'g-kanten', 'technicalName' => 'kanten'],
                ['id' => 'g-veredelung', 'technicalName' => 'veredelung'],
            ],
            'ld_mensura_option_value' => [
                ['id' => 'v-standard', 'optionGroupId' => 'g-lieferzeit', 'technicalName' => 'standard', 'optionSetId' => null],
                ['id' => 'v-express', 'optionGroupId' => 'g-lieferzeit', 'technicalName' => 'express', 'optionSetId' => null],
                ['id' => 'v-other', 'optionGroupId' => 'g-lieferzeit', 'technicalName' => 'at-5', 'optionSetId' => null],
                ['id' => 'v-kanten-nein', 'optionGroupId' => 'g-kanten', 'technicalName' => 'nein', 'optionSetId' => null],
                ['id' => 'v-lam-matt', 'optionGroupId' => 'g-veredelung', 'technicalName' => 'lam-matt', 'optionSetId' => null],
            ],
            'ld_mensura_calculation_option_value' => [
                ['id' => 'cov-acryl-standard', 'calculationId' => 'c-acryl', 'materialId' => null, 'optionValueId' => 'v-standard'],
                ['id' => 'cov-acryl-express', 'calculationId' => 'c-acryl', 'materialId' => null, 'optionValueId' => 'v-express'],
                ['id' => 'cov-acryl-kanten', 'calculationId' => 'c-acryl', 'materialId' => null, 'optionValueId' => 'v-kanten-nein'],
                ['id' => 'cov-acryl-other', 'calculationId' => 'c-acryl', 'materialId' => null, 'optionValueId' => 'v-other'],
                ['id' => 'cov-folie-standard', 'calculationId' => 'c-folie', 'materialId' => null, 'optionValueId' => 'v-standard'],
            ],
            'ld_mensura_option_set_group' => [
                ['id' => 'osg-alu-kanten', 'optionSetId' => 's-alu', 'optionGroupId' => 'g-kanten'],
            ],
            'ld_mensura_product_profile_option' => [
                ['id' => 'ppo-sw-kanten', 'productProfileId' => 'p-sw', 'optionGroupId' => 'g-kanten', 'materialId' => null, 'valueIds' => null, 'defaultValueId' => null],
            ],
            'ld_mensura_product_profile_material' => [
                ['id' => 'ppm-demo', 'productProfileId' => 'p-demo', 'calculationId' => 'c-acryl', 'materialId' => null],
            ],
            'ld_mensura_product_profile' => [['id' => 'p-sw', 'label' => 'SW10300'], ['id' => 'p-demo', 'label' => 'MENSURA-DEMO-ALU']],
        ];
    }
}
