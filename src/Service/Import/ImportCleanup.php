<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Import;

/**
 * Plan für `mensura:import:cleanup` (G18 a, KONZEPT 3e): PrefixCleanup und DemoRemnants zusammengeführt, ohne
 * Shopware-Abhängigkeit (Unit-Test).
 */
final class ImportCleanup
{
    /**
     * Beide Pläne zusammenführen, Löschreihenfolge: Abhängige, Wurzeln, Profile.
     *
     * @param array<string, list<array<string, mixed>>> $rows
     *
     * @return array{delete: array<string, list<string>>, cascade: array<string, int>, emptyProfiles: list<string>, kept: list<string>, hints: list<string>, conflicts: list<string>}
     */
    public static function plan(array $rows, ?string $prefix, bool $emptyProfiles, bool $demo): array
    {
        $parts = [];
        $plan = ['delete' => [], 'cascade' => [], 'emptyProfiles' => [], 'kept' => [], 'hints' => [], 'conflicts' => []];
        if ($prefix !== null) {
            $parts[] = $p = PrefixCleanup::plan($prefix, $rows, $emptyProfiles);
            $plan['cascade'] = $p['cascade'];
            $plan['emptyProfiles'] = $p['emptyProfiles'];
        }
        if ($demo) {
            $parts[] = $d = DemoRemnants::plan($rows);
            $plan['kept'] = $d['kept'];
            $plan['hints'] = $d['hints'];
            $plan['conflicts'] = $d['conflicts'];
        }
        $order = array_merge(array_keys(PrefixCleanup::DEPENDENTS), array_keys(PrefixCleanup::ROOTS), ['ld_mensura_product_profile']);
        foreach ($order as $entity) {
            $ids = [];
            foreach ($parts as $part) {
                $ids = array_merge($ids, $part['delete'][$entity] ?? []);
            }
            if ($ids !== []) {
                $plan['delete'][$entity] = array_values(array_unique($ids));
            }
        }

        return $plan;
    }
}
