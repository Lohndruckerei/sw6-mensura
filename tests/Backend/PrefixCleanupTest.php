<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Import\PrefixCleanup;
use PHPUnit\Framework\TestCase;

/** Aufräumen nach Präfix (G18 a): nur Datensätze mit Präfix und was daran hängt, Profile bleiben. */
final class PrefixCleanupTest extends TestCase
{
    public function testRemovesPrefixedRecordsAndDependentsOnly(): void
    {
        $plan = PrefixCleanup::plan('ld-', $this->rows(), false);

        self::assertSame([
            'ld_mensura_product_profile_material' => ['ppm-ld'],
            'ld_mensura_product_profile_option' => ['ppo-ld'],
            'ld_mensura_feature_value' => ['fv-ld'],
            'ld_mensura_customer_group_tier' => ['cgt-ld'],
            'ld_mensura_calculation_option_value' => ['cov-ld', 'cov-demo-ld-value'],
            'ld_mensura_option_set_group' => ['osg-ld'],
            'ld_mensura_option_value' => ['val-ld'],
            'ld_mensura_calculation' => ['calc-ld'],
            'ld_mensura_material' => ['mat-ld'],
            'ld_mensura_option_set' => ['set-ld'],
            'ld_mensura_option_group' => ['grp-ld'],
        ], $plan['delete'], 'Profil-Materialien zuerst (Datenbank: RESTRICT), Wurzeln zuletzt; Demo-Datensätze bleiben');
        self::assertSame(['ld_mensura_calculation_material' => 1], $plan['cascade']);
        self::assertSame([], $plan['emptyProfiles'], 'Profile nur mit --empty-profiles');
    }

    public function testEmptyProfilesOnlyOnRequest(): void
    {
        $plan = PrefixCleanup::plan('ld-', $this->rows(), true);

        self::assertSame(['prof-empty'], $plan['delete']['ld_mensura_product_profile']);
        self::assertSame(['SW10501'], $plan['emptyProfiles'], 'Profil mit (ld-)Materialien bleibt, nur das leere geht');
    }

    public function testRejectsMissingOrUnsafePrefix(): void
    {
        foreach (['', '-', 'ld', '%', 'LD-'] as $prefix) {
            try {
                PrefixCleanup::plan($prefix, $this->rows(), false);
                self::fail('Präfix „' . $prefix . '“ angenommen');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function rows(): array
    {
        return [
            'ld_mensura_calculation' => [['id' => 'calc-ld', 'technicalName' => 'ld-folie'], ['id' => 'calc-demo', 'technicalName' => 'aluverbund']],
            'ld_mensura_material' => [['id' => 'mat-ld', 'technicalName' => 'ld-emblem'], ['id' => 'mat-demo', 'technicalName' => 'alu-3mm']],
            'ld_mensura_option_set' => [['id' => 'set-ld', 'technicalName' => 'ld-folie'], ['id' => 'set-demo', 'technicalName' => 'platte']],
            'ld_mensura_option_group' => [['id' => 'grp-ld', 'technicalName' => 'ld-druck'], ['id' => 'grp-demo', 'technicalName' => 'farbigkeit']],
            'ld_mensura_option_value' => [['id' => 'val-ld', 'optionGroupId' => 'grp-ld'], ['id' => 'val-demo', 'optionGroupId' => 'grp-demo']],
            'ld_mensura_product_profile_material' => [
                ['id' => 'ppm-ld', 'calculationId' => 'calc-ld', 'materialId' => 'mat-ld', 'productProfileId' => 'prof-sw'],
                ['id' => 'ppm-demo', 'calculationId' => 'calc-demo', 'materialId' => null, 'productProfileId' => 'prof-demo'],
            ],
            'ld_mensura_product_profile_option' => [
                ['id' => 'ppo-ld', 'optionGroupId' => 'grp-ld', 'materialId' => null],
                ['id' => 'ppo-demo', 'optionGroupId' => 'grp-demo', 'materialId' => 'mat-demo'],
            ],
            'ld_mensura_feature_value' => [['id' => 'fv-ld', 'materialId' => 'mat-ld', 'optionValueId' => null], ['id' => 'fv-demo', 'materialId' => 'mat-demo', 'optionValueId' => null]],
            'ld_mensura_customer_group_tier' => [['id' => 'cgt-ld', 'calculationId' => null, 'materialId' => 'mat-ld']],
            'ld_mensura_calculation_option_value' => [
                ['id' => 'cov-ld', 'calculationId' => 'calc-ld', 'materialId' => null, 'optionValueId' => 'val-ld'],
                ['id' => 'cov-demo', 'calculationId' => 'calc-demo', 'materialId' => null, 'optionValueId' => 'val-demo'],
                ['id' => 'cov-demo-ld-value', 'calculationId' => 'calc-demo', 'materialId' => null, 'optionValueId' => 'val-ld'],
            ],
            'ld_mensura_option_set_group' => [['id' => 'osg-ld', 'optionSetId' => 'set-ld', 'optionGroupId' => 'grp-ld'], ['id' => 'osg-demo', 'optionSetId' => 'set-demo', 'optionGroupId' => 'grp-demo']],
            'ld_mensura_product_profile' => [['id' => 'prof-sw', 'label' => 'SW10300'], ['id' => 'prof-demo', 'label' => 'MENSURA-DEMO-ALU'], ['id' => 'prof-empty', 'label' => 'SW10501']],
            'ld_mensura_calculation_material' => [['calculationId' => 'calc-ld', 'materialId' => 'mat-ld'], ['calculationId' => 'calc-demo', 'materialId' => 'mat-demo']],
        ];
    }
}
