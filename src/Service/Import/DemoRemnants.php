<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Import;

/**
 * Demo-Reste nach dem Import echter Daten (G18 a, KONZEPT 3e): feste Liste von Werten, Gruppen und Optionssets aus der
 * Demo, die das echte Sortiment nicht kennt (sonst hätten acryl und aluverbund z. B. zwei Standardwerte bei der
 * Lieferzeit). Ohne Shopware-Abhängigkeit (Bestand als Array wie bei PrefixCleanup); gelöscht wird im Befehl
 * `mensura:import:cleanup --demo-remnants` über die DAL.
 *
 * Geschützt sind die Kalkulation `folie`, das Material `folie-a`, alles mit `cd-`/`muster-` (daran hängen Fixtures) und
 * Profile, die nicht zu SW-Artikeln gehören (Demo-Produkte). Nutzt Geschütztes einen Wert, eine Gruppe oder ein Set,
 * bleibt der Datensatz stehen (Hinweis), nur seine Zuordnungen an Ungeschütztes gehen – nie stilles Mitlöschen.
 */
final class DemoRemnants
{
    /** Werte je Gruppe (technische Namen) */
    public const VALUES = [
        'lieferzeit' => ['standard', 'express'],
        'farbigkeit' => ['4-0w'],
        'veredelung' => ['lam-matt', 'ag-2'],
    ];

    /** Gruppen samt ihren Werten */
    public const GROUPS = ['kanten'];

    /** Optionssets */
    public const SETS = ['plattenveredelung-alu', 'plattenveredelung-acryl'];

    /** Abhängige eines Werts: Entität → Felder, die auf Kalkulation bzw. Material zeigen */
    private const VALUE_USERS = [
        'ld_mensura_calculation_option_value' => ['calculationId', 'materialId'],
        'ld_mensura_logistics_rule' => ['calculationId', 'materialId'],
        'ld_mensura_accessory_rule' => ['materialId'],
        'ld_mensura_feature_value' => ['materialId'],
    ];

    /** Nutzer eines Sets (Start-Set): Entität → Art des Namens */
    private const SET_USERS = [
        'ld_mensura_calculation' => 'Kalkulation',
        'ld_mensura_material' => 'Material',
        'ld_mensura_option_value' => 'Wert',
    ];

    public static function isProtected(string $technicalName, string $kind): bool
    {
        if (str_starts_with($technicalName, 'cd-') || str_starts_with($technicalName, 'muster-')) {
            return true;
        }

        return $technicalName === ($kind === 'calculation' ? 'folie' : 'folie-a');
    }

    /** Profile echter Artikel (SW-Nummern) dürfen Regeln zu den Resten verlieren, alle anderen sind Demo-Produkte */
    public static function isProtectedProfile(string $label): bool
    {
        return preg_match('/^SW\d/', $label) !== 1;
    }

    /**
     * @param array<string, list<array<string, mixed>>> $rows Bestand wie bei PrefixCleanup, zusätzlich: Kalkulationen und
     *        Materialien mit `optionSetId`, Werte mit `technicalName`/`optionSetId`, Gruppen und Sets mit `technicalName`,
     *        Profiloptionen mit `productProfileId`/`valueIds`/`defaultValueId`, Profile mit `label`
     *
     * @return array{delete: array<string, list<string>>, kept: list<string>, hints: list<string>, conflicts: list<string>}
     *         delete: IDs je Entität (Reihenfolge: Abhängige vor Werten, Gruppen, Sets); kept: bleibt wegen Geschütztem;
     *         hints: was sich bei anderen ändert; conflicts: verhindert das Löschen (--write bricht ab)
     */
    public static function plan(array $rows): array
    {
        $calcs = self::names($rows['ld_mensura_calculation'] ?? []);
        $mats = self::names($rows['ld_mensura_material'] ?? []);
        $groups = self::names($rows['ld_mensura_option_group'] ?? []);
        $sets = self::names($rows['ld_mensura_option_set'] ?? []);
        $profiles = [];
        foreach ($rows['ld_mensura_product_profile'] ?? [] as $row) {
            $profiles[(string) $row['id']] = (string) ($row['label'] ?? $row['id']);
        }
        $user = static function (array $row, array $fields) use ($calcs, $mats): ?array {
            foreach ($fields as $field) {
                $id = (string) ($row[$field] ?? '');
                if ($id === '') {
                    continue;
                }
                $name = $field === 'calculationId' ? ($calcs[$id] ?? $id) : ($mats[$id] ?? $id);

                return [$name, self::isProtected($name, $field === 'calculationId' ? 'calculation' : 'material')];
            }

            return null;
        };

        // Zielwerte: feste Liste plus alle Werte der Zielgruppen
        $targetGroups = array_flip(array_keys(array_intersect($groups, self::GROUPS)));
        $values = [];
        foreach ($rows['ld_mensura_option_value'] ?? [] as $row) {
            $group = $groups[(string) ($row['optionGroupId'] ?? '')] ?? '';
            $name = (string) ($row['technicalName'] ?? '');
            if (isset($targetGroups[(string) ($row['optionGroupId'] ?? '')]) || \in_array($name, self::VALUES[$group] ?? [], true)) {
                $values[(string) $row['id']] = $group . '|' . $name;
            }
        }

        $delete = [];
        $kept = [];
        $hints = [];
        $conflicts = [];
        $keptValues = [];

        // Zuordnungen der Werte: an Geschütztes → Wert bleibt; an Ungeschütztes → gehen
        $touchedCalcs = [];
        foreach (self::VALUE_USERS as $entity => $fields) {
            foreach ($rows[$entity] ?? [] as $row) {
                $valueId = (string) ($row['optionValueId'] ?? '');
                if (!isset($values[$valueId])) {
                    continue;
                }
                $by = $user($row, $fields);
                if ($by !== null && $by[1]) {
                    $keptValues[$valueId][$by[0]] = true;
                    continue;
                }
                $delete[$entity][] = (string) $row['id'];
                if ($by !== null && $entity === 'ld_mensura_calculation_option_value') {
                    $touchedCalcs[$by[0]] = true;
                }
            }
        }

        // Profiloptionen: Gruppe kanten bzw. Werte in Regeln
        foreach ($rows['ld_mensura_product_profile_option'] ?? [] as $row) {
            $label = $profiles[(string) ($row['productProfileId'] ?? '')] ?? (string) ($row['productProfileId'] ?? '?');
            $protectedProfile = self::isProtectedProfile($label);
            $groupId = (string) ($row['optionGroupId'] ?? '');
            if (isset($targetGroups[$groupId])) {
                if ($protectedProfile) {
                    foreach (array_keys($values) as $valueId) {
                        if (str_starts_with($values[$valueId], $groups[$groupId] . '|')) {
                            $keptValues[$valueId]['Profil ' . $label] = true;
                        }
                    }
                } else {
                    $delete['ld_mensura_product_profile_option'][] = (string) $row['id'];
                }
                continue;
            }
            $ruleValues = array_merge(\is_array($row['valueIds'] ?? null) ? $row['valueIds'] : [], [(string) ($row['defaultValueId'] ?? '')]);
            foreach ($ruleValues as $valueId) {
                if (isset($values[(string) $valueId])) {
                    if ($protectedProfile) {
                        $keptValues[(string) $valueId]['Profil ' . $label] = true;
                    } else {
                        $conflicts[] = \sprintf('Profil %s: Regel zu „%s“ nennt %s – Regel erst anpassen', $label, $groups[$groupId] ?? $groupId, $values[(string) $valueId]);
                    }
                }
            }
        }

        // Werte: löschen oder (wegen Geschütztem) stehen lassen
        $keptGroups = [];
        foreach ($values as $valueId => $label) {
            if (isset($keptValues[$valueId])) {
                $kept[] = \sprintf('Wert %s bleibt, genutzt von %s', $label, implode(', ', self::sorted($keptValues[$valueId])));
                $keptGroups[strstr($label, '|', true)] = true;
                continue;
            }
            $delete['ld_mensura_option_value'][] = $valueId;
        }

        // Gruppen: bleiben, wenn ein Wert bleibt oder sie in einem Set stehen, das bleibt
        $targetSets = array_flip(array_keys(array_intersect($sets, self::SETS)));
        foreach ($rows['ld_mensura_option_set_group'] ?? [] as $row) {
            $groupId = (string) ($row['optionGroupId'] ?? '');
            $setId = (string) ($row['optionSetId'] ?? '');
            if (isset($targetGroups[$groupId]) && !isset($targetSets[$setId])) {
                $keptGroups[$groups[$groupId]] = true;
                $kept[] = \sprintf('Gruppe %s bleibt, steht im Optionsset %s', $groups[$groupId], $sets[$setId] ?? $setId);
            }
        }

        // Sets: Nutzer prüfen (Start-Set); Geschützte → Set bleibt, sonst entfällt das Start-Set beim Nutzer
        $keptSets = [];
        foreach (self::SET_USERS as $entity => $kind) {
            foreach ($rows[$entity] ?? [] as $row) {
                $setId = (string) ($row['optionSetId'] ?? '');
                if (!isset($targetSets[$setId])) {
                    continue;
                }
                $name = (string) ($row['technicalName'] ?? $row['id']);
                if ($entity === 'ld_mensura_option_value') {
                    $name = $values[(string) $row['id']] ?? (($groups[(string) ($row['optionGroupId'] ?? '')] ?? '?') . '|' . $name);
                    $protected = isset($keptValues[(string) $row['id']]) || !isset($values[(string) $row['id']]);
                } else {
                    $protected = self::isProtected($name, $entity === 'ld_mensura_calculation' ? 'calculation' : 'material');
                }
                if ($protected) {
                    $keptSets[$setId][] = $kind . ' ' . $name;
                } elseif ($entity !== 'ld_mensura_option_value') {
                    $hints[] = \sprintf('%s %s: Optionsset %s entfällt (Feld wird leer)', $kind, $name, $sets[$setId]);
                }
            }
        }
        foreach (array_keys($targetSets) as $setId) {
            if (isset($keptSets[$setId])) {
                $kept[] = \sprintf('Optionsset %s bleibt, genutzt von %s', $sets[$setId], implode(', ', $keptSets[$setId]));
            }
        }

        // Set-Zuordnungen der gelöschten Sets und Gruppen
        foreach ($rows['ld_mensura_option_set_group'] ?? [] as $row) {
            $setId = (string) ($row['optionSetId'] ?? '');
            $groupId = (string) ($row['optionGroupId'] ?? '');
            $setGoes = isset($targetSets[$setId]) && !isset($keptSets[$setId]);
            $groupGoes = isset($targetGroups[$groupId]) && !isset($keptGroups[$groups[$groupId]]);
            if ($setGoes || $groupGoes) {
                $delete['ld_mensura_option_set_group'][] = (string) $row['id'];
            }
        }
        foreach (array_keys($targetGroups) as $groupId) {
            if (!isset($keptGroups[$groups[$groupId]])) {
                $delete['ld_mensura_option_group'][] = $groupId;
            } else {
                $kept[] = \sprintf('Gruppe %s bleibt (Werte oder Sets bleiben)', $groups[$groupId]);
            }
        }
        foreach (array_keys($targetSets) as $setId) {
            if (!isset($keptSets[$setId])) {
                $delete['ld_mensura_option_set'][] = $setId;
            }
        }

        // Demo-Produkte, deren Kalkulation Optionen verliert
        $calcIds = array_flip(array_keys(array_intersect($calcs, array_keys($touchedCalcs))));
        $demoProfiles = [];
        foreach ($rows['ld_mensura_product_profile_material'] ?? [] as $row) {
            $label = $profiles[(string) ($row['productProfileId'] ?? '')] ?? null;
            if ($label !== null && isset($calcIds[(string) ($row['calculationId'] ?? '')]) && self::isProtectedProfile($label)) {
                $demoProfiles[$label][$calcs[(string) $row['calculationId']]] = true;
            }
        }
        foreach ($demoProfiles as $label => $byCalc) {
            $hints[] = \sprintf('Profil %s (Demo-Produkt) nutzt %s – die entfernten Werte fallen dort mit weg', $label, implode(', ', self::sorted($byCalc)));
        }
        if ($touchedCalcs !== []) {
            $hints[] = 'Zuordnungen entfernt bei: ' . implode(', ', self::sorted($touchedCalcs));
        }

        $ordered = [];
        foreach (array_merge(array_keys(PrefixCleanup::DEPENDENTS), ['ld_mensura_option_group', 'ld_mensura_option_set']) as $entity) {
            if (isset($delete[$entity])) {
                $ordered[$entity] = array_values(array_unique($delete[$entity]));
            }
        }

        return ['delete' => $ordered, 'kept' => $kept, 'hints' => $hints, 'conflicts' => array_values(array_unique($conflicts))];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, string> id → technischer Name
     */
    private static function names(array $rows): array
    {
        $names = [];
        foreach ($rows as $row) {
            $names[(string) $row['id']] = (string) ($row['technicalName'] ?? '');
        }

        return $names;
    }

    /**
     * @param array<string, true> $keys
     *
     * @return list<string>
     */
    private static function sorted(array $keys): array
    {
        $list = array_map('strval', array_keys($keys));
        sort($list);

        return $list;
    }
}
