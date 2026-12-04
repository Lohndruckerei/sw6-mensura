<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Import;

/**
 * Aufräumen importierter Daten nach Präfix des technischen Namens (G18 a, KONZEPT 3e): plant, welche Mensura-Datensätze
 * gelöscht werden – Kalkulationen, Materialien, Optionssets und Optionsgruppen mit dem Präfix und alles, was daran hängt.
 * Ohne Shopware-Abhängigkeit (Bestand kommt als Array), damit die Planung im Unit-Test läuft; gelöscht wird im Befehl
 * `mensura:import:cleanup --prefix=…` über die DAL.
 *
 * Nicht gelöscht: Produktprofile (der Import befüllt sie wieder), Merkmale, alles ohne Präfix. Ausnahme: Profile ganz
 * ohne Profil-Materialien (nicht konfigurierbar, z. B. Handelsware aus dem ersten Import) – nur mit `$emptyProfiles`.
 */
final class PrefixCleanup
{
    /** Datensätze mit eigenem technischen Namen (Wurzeln) → Art */
    public const ROOTS = [
        'ld_mensura_calculation' => 'calculation',
        'ld_mensura_material' => 'material',
        'ld_mensura_option_set' => 'set',
        'ld_mensura_option_group' => 'group',
    ];

    /**
     * Abhängige Datensätze: Feld → Art der Wurzel. Reihenfolge = Löschreihenfolge (Profil-Materialien zuerst, die
     * Datenbank verbietet dort das Löschen der Kalkulation bzw. des Materials).
     */
    public const DEPENDENTS = [
        'ld_mensura_product_profile_material' => ['calculationId' => 'calculation', 'materialId' => 'material'],
        'ld_mensura_product_profile_option' => ['optionGroupId' => 'group', 'materialId' => 'material'],
        'ld_mensura_feature_value' => ['materialId' => 'material', 'optionValueId' => 'value'],
        'ld_mensura_customer_group_tier' => ['calculationId' => 'calculation', 'materialId' => 'material'],
        'ld_mensura_customer_group_rule' => ['calculationId' => 'calculation'],
        'ld_mensura_calculation_option_value' => ['calculationId' => 'calculation', 'materialId' => 'material', 'optionValueId' => 'value'],
        'ld_mensura_logistics_rule' => ['calculationId' => 'calculation', 'materialId' => 'material', 'optionValueId' => 'value'],
        'ld_mensura_price_table' => ['calculationId' => 'calculation', 'materialId' => 'material'],
        'ld_mensura_accessory_rule' => ['materialId' => 'material', 'optionValueId' => 'value'],
        'ld_mensura_use_case_assignment' => ['materialId' => 'material'],
        'ld_mensura_option_set_group' => ['optionSetId' => 'set', 'optionGroupId' => 'group'],
        'ld_mensura_option_value' => ['optionGroupId' => 'group'],
    ];

    /** Löschreihenfolge der Wurzeln (nach den Abhängigen) */
    private const ROOT_ORDER = ['ld_mensura_calculation', 'ld_mensura_material', 'ld_mensura_option_set', 'ld_mensura_option_group'];

    /**
     * @param array<string, list<array<string, mixed>>> $rows Bestand je Entität: `id`, `technicalName` (Wurzeln) bzw. die
     *        Fremdschlüssel aus DEPENDENTS; Profile mit `id` und `label`; `ld_mensura_calculation_material` mit
     *        calculationId/materialId (nur gezählt, die Datenbank löscht die Zuordnung mit)
     *
     * @return array{delete: array<string, list<string>>, cascade: array<string, int>, emptyProfiles: list<string>}
     *         delete: IDs je Entität in Löschreihenfolge; cascade: nur mitgelöschte Zuordnungen; emptyProfiles: Bezeichnungen
     */
    public static function plan(string $prefix, array $rows, bool $emptyProfiles): array
    {
        if (preg_match('/^[a-z0-9]+[-_]$/', $prefix) !== 1) {
            throw new \InvalidArgumentException(\sprintf('Präfix „%s“ ungültig (erwartet z. B. „ld-“: Buchstaben/Ziffern und „-“ oder „_“ am Ende)', $prefix));
        }
        $ids = ['calculation' => [], 'material' => [], 'set' => [], 'group' => [], 'value' => []];
        foreach (self::ROOTS as $entity => $kind) {
            foreach ($rows[$entity] ?? [] as $row) {
                if (str_starts_with((string) ($row['technicalName'] ?? ''), $prefix)) {
                    $ids[$kind][(string) $row['id']] = true;
                }
            }
        }
        // Werte gehören über ihre Gruppe dazu (eigene technische Namen ohne Präfix)
        foreach ($rows['ld_mensura_option_value'] ?? [] as $row) {
            if (isset($ids['group'][(string) ($row['optionGroupId'] ?? '')])) {
                $ids['value'][(string) $row['id']] = true;
            }
        }

        $delete = [];
        foreach (self::DEPENDENTS as $entity => $fields) {
            foreach ($rows[$entity] ?? [] as $row) {
                foreach ($fields as $field => $kind) {
                    if (isset($ids[$kind][(string) ($row[$field] ?? '')])) {
                        $delete[$entity][] = (string) $row['id'];
                        break;
                    }
                }
            }
        }
        foreach (self::ROOT_ORDER as $entity) {
            $kindIds = array_keys($ids[self::ROOTS[$entity]]);
            if ($kindIds !== []) {
                $delete[$entity] = $kindIds;
            }
        }

        $cascade = 0;
        foreach ($rows['ld_mensura_calculation_material'] ?? [] as $row) {
            if (isset($ids['calculation'][(string) ($row['calculationId'] ?? '')]) || isset($ids['material'][(string) ($row['materialId'] ?? '')])) {
                ++$cascade;
            }
        }

        // Profile ohne jedes Profil-Material (vor dem Aufräumen) – nur auf Wunsch
        $empty = [];
        if ($emptyProfiles) {
            $withMaterials = [];
            foreach ($rows['ld_mensura_product_profile_material'] ?? [] as $row) {
                $withMaterials[(string) ($row['productProfileId'] ?? '')] = true;
            }
            foreach ($rows['ld_mensura_product_profile'] ?? [] as $row) {
                if (!isset($withMaterials[(string) $row['id']])) {
                    $delete['ld_mensura_product_profile'][] = (string) $row['id'];
                    $empty[] = (string) ($row['label'] ?? $row['id']);
                }
            }
        }

        return [
            'delete' => $delete,
            'cascade' => $cascade > 0 ? ['ld_mensura_calculation_material' => $cascade] : [],
            'emptyProfiles' => $empty,
        ];
    }
}
