<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Import;

use Lohndruckerei\Mensura\Service\Calculation\Holes;
use Lohndruckerei\Mensura\Service\Calculation\Layout;
use Lohndruckerei\Mensura\Service\Calculation\PrintSpec;
use Lohndruckerei\Mensura\Service\Calculation\ShippingClass;

/**
 * Sortiment-Import aus dem Artikel-Template (KONZEPT 3e, Frage G16): vergleicht die Blätter mit dem Bestand und plant
 * die Schreibaufträge. Ohne Shopware-Abhängigkeit (Bestand kommt als Array, siehe ImportState), damit der Abgleich
 * im Unit-Test läuft; geschrieben wird im Befehl `mensura:import:xlsx`.
 *
 * Regeln:
 * - nur Zeilen mit Status „bestätigt“; Abgleich über stabile Schlüssel (technischer Name, Artikelnummer), nie über Namen
 * - schreibt nur Mensura-Daten; Kategorien und Artikel werden nur gelesen, ein Produktprofil nur für vorhandene Artikel
 * - wiederholbar: unveränderte Felder werden nicht geschrieben, gelöscht wird nichts (Hinweis „in Mensura, nicht im Template“)
 * - leere Zelle = Feld nicht setzen (neu: Standardwert, Bestand bleibt); Spalten ohne Zielfeld bleiben außen vor
 * - Pflichtfelder werden schon im Probelauf geprüft (REQUIRED)
 * - Positionen (Gruppen, Werte, Optionspreise): Spalte gefüllt → diese; sonst bleibt der Bestand, Neues kommt hinten an
 */
final class SortimentImport
{
    public const STATUS_CONFIRMED = 'bestätigt';

    private const CALCULATION_COLUMNS = [
        'Name' => ['name', 'string'],
        'Einheit' => ['unit', 'enum:unit'],
        'Formatmodus' => ['formatMode', 'enum:formatMode'],
        'Breite min' => ['widthMin', 'int'],
        'Breite max' => ['widthMax', 'int'],
        'Höhe min' => ['heightMin', 'int'],
        'Höhe max' => ['heightMax', 'int'],
        // Startformat im Konfigurator (I9), leer = nichts setzen (gilt dann 500 × 500)
        'Startbreite' => ['startWidth', 'int'],
        'Starthöhe' => ['startHeight', 'int'],
        'Drehen erlaubt' => ['allowRotation', 'bool'],
        'Mindestfläche m²' => ['minArea', 'float'],
        'Flächenbezug' => ['areaScope', 'string'],
        'Staffelbasis' => ['tierBasis', 'enum:tierBasis'],
        'Motive' => ['motifMode', 'enum:motifMode'],
        'Staffel über' => ['tierScope', 'enum:tierScope'],
        'Bestpreis' => ['bestPriceMode', 'enum:bestPriceMode'],
        'Mindestpreis EK' => ['minimumPricePurchase', 'float'],
        'Mindestpreis VK' => ['minimumPriceSale', 'float'],
        'Einrichten EK' => ['setupPricePurchase', 'float'],
        'Einrichten VK' => ['setupPriceSale', 'float'],
        'VK-Regel' => ['saleRule', 'enum:saleRule'],
        'VK-Regel Wert' => ['saleRuleValue', 'float'],
        'Marge min %' => ['marginMin', 'float'],
        'Marge max %' => ['marginMax', 'float'],
        'Mengenstufen' => ['quantitySteps', 'intlist'],
        'Versandklasse' => ['shippingClass', 'enum:shippingClass'],
    ];

    private const MATERIAL_COLUMNS = [
        'Name' => ['translations.de-DE.name', 'string'],
        'Kürzel' => ['code', 'string'],
        'EK je Einheit' => ['pricePurchase', 'float'],
        'VK je Einheit' => ['priceSale', 'float'],
        'Mindestpreis EK' => ['minimumPricePurchase', 'float'],
        'Mindestpreis VK' => ['minimumPriceSale', 'float'],
        'Mindestfläche m²' => ['minArea', 'float'],
        'Staffelbasis' => ['tierBasis', 'enum:tierBasis'],
        'Teilung erlaubt' => ['panelization', 'bool'],
        'Überlappung mm' => ['panelOverlap', 'int'],
        'Breite max' => ['widthMax', 'int'],
        'Höhe max' => ['heightMax', 'int'],
        'Badges' => ['translations.de-DE.badges', 'list'],
        'Kundentext' => ['translations.de-DE.description', 'string'],
        'Versandklasse' => ['shippingClass', 'enum:shippingClass'],
        'Abholung' => ['pickupAllowed', 'bool'],
        // Darstellung im Shop für dieses Material (KONZEPT 3c, seit 04.12.2026), leer = Produktprofil bzw. Plugin
        'Layout' => ['layout', 'enum:layout'],
    ];

    private const GROUP_COLUMNS = [
        'Gruppe Name' => ['translations.de-DE.name', 'string'],
        'Typ' => ['type', 'enum:groupType'],
        'Darstellung' => ['displayType', 'enum:displayType'],
        'Pflicht' => ['required', 'bool'],
        'Geltung' => ['scope', 'enum:scope'],
        'Sichtbar wenn' => ['visibleWhen', 'string'],
        'Hilfetext' => ['translations.de-DE.helpText', 'string'],
    ];

    private const VALUE_COLUMNS = [
        'Wert Name' => ['translations.de-DE.name', 'string'],
        'Kürzel' => ['code', 'string'],
        'Werktage' => ['deliveryDays', 'int'],
        'Breite mm' => ['width', 'int'],
        'Höhe mm' => ['height', 'int'],
        'Rand mm' => ['printMargin', 'int'],
        'Mind. Prod.-Tage' => ['minDeliveryDays', 'int'],
        'Versandklasse' => ['shippingClass', 'enum:shippingClass'],
        // Bohrungen (I8, nur Gruppe vom Typ holes): Bohrbild (Holes::PATTERNS) und feste Anzahl je Stück
        'Bohrbild' => ['holePattern', 'enum:holePattern'],
        'Bohrungen je Stk' => ['holeCount', 'int'],
        // Druckangaben (M25-1, INTEGRATION.md 1 „print“): leer = keine Angabe; Werte wie PrintSpec::FIELDS
        'Druck Seiten' => ['printSides', 'print:print_sides'],
        'Druck Weiß' => ['printWhite', 'print:print_white'],
        'Druck Weiß-Reihenfolge' => ['printWhiteOrder', 'print:print_white_order'],
    ];

    /**
     * Bohrungen (I8): Einstellungen an der Kalkulation (`holeSettings`, Holes::settings). Leere Zelle = Schlüssel bleibt,
     * wie er ist (sonst gilt Gruppe bzw. Vorgabe).
     */
    private const HOLE_SETTING_COLUMNS = [
        'Bohr-Ø mm' => ['diameters', 'floatlist'],
        'Bohr-Ø Standard' => ['defaultDiameterMm', 'float'],
        'Bohr-Ø min' => ['minDiameterMm', 'float'],
        'Bohr-Ø frei' => ['freeDiameter', 'bool'],
        'Bohr-Rand mm' => ['edgeMm', 'float'],
        'Bohr-Rand Faktor' => ['edgeMinFactor', 'float'],
        'Bohrungen gleichmäßig' => ['evenCount', 'range'],
        'Bohrung auto nur mit Datei' => ['autoRequiresFile', 'bool'],
    ];

    /** Gruppentypen wie OptionGroupDefinition::TYPES (hier ohne Shopware-Abhängigkeit, Import läuft im Unit-Test) */
    private const GROUP_TYPES = ['standard', 'delivery', 'format', 'holes'];

    /** Spalten „€/… EK/VK“ im Blatt Optionspreise → Typ des Preisanteils */
    private const COMPONENT_COLUMNS = [
        '€/m²' => 'per_area',
        '€/Stk' => 'per_piece',
        '€/Motiv' => 'per_motif',
        '€/Position' => 'per_order',
        '€/lfm' => 'per_perimeter',
        '€/Bohrung' => 'per_hole',
        '%' => 'percent',
    ];

    private const PROFILE_COLUMNS = [
        'Profil-Art' => ['type', 'enum:profileType'],
        'Darstellung' => ['layout', 'enum:layout'],
        'Breite min mm' => ['widthMin', 'int'],
        'Breite max mm' => ['widthMax', 'int'],
        'Höhe min mm' => ['heightMin', 'int'],
        'Höhe max mm' => ['heightMax', 'int'],
        'Mindestmenge' => ['minQuantity', 'int'],
        'Mindestpreis VK' => ['minimumPriceSale', 'float'],
        'Aufschlag %' => ['surchargePercent', 'float'],
        'Mengenstufen' => ['quantitySteps', 'intlist'],
    ];

    /** Modi einer Optionsregel am Produktprofil (ProductProfileOptionDefinition) */
    private const OPTION_MODES = ['inherit', 'restrict', 'fixed', 'hidden'];

    private const ENTITY_LABELS = [
        'ld_mensura_option_group' => 'Optionsgruppe',
        'ld_mensura_option_value' => 'Optionswert',
        'ld_mensura_option_set' => 'Optionsset',
        'ld_mensura_calculation' => 'Kalkulation',
        'ld_mensura_material' => 'Material',
        'ld_mensura_calculation_option_value' => 'Optionspreis',
        'ld_mensura_customer_group_tier' => 'Gruppenstaffel Gewerbe',
        'ld_mensura_product_profile' => 'Produktprofil',
        'ld_mensura_feature' => 'Merkmal',
        'ld_mensura_feature_value' => 'Merkmalswert',
    ];

    /** Schreibreihenfolge (Fremdschlüssel zuerst) */
    private const WRITE_ORDER = [
        'ld_mensura_option_group', 'ld_mensura_option_value', 'ld_mensura_option_set', 'ld_mensura_calculation', 'ld_mensura_feature',
        'ld_mensura_material', 'ld_mensura_feature_value', 'ld_mensura_calculation_option_value', 'ld_mensura_customer_group_tier', 'ld_mensura_product_profile',
    ];

    /**
     * Pflichtfelder (Required in der Definition) je Entität: `true` = ohne Standardwert, muss bei neuen Datensätzen
     * gefüllt sein; `false` = mit Standardwert (getDefaults), darf nur nicht geleert werden. Prüfung schon im Probelauf.
     */
    private const REQUIRED = [
        'ld_mensura_option_group' => ['technicalName' => true, 'translations.de-DE.name' => true, 'type' => false, 'scope' => false, 'displayType' => false],
        'ld_mensura_option_value' => ['technicalName' => true, 'optionGroupId' => true, 'translations.de-DE.name' => true],
        'ld_mensura_option_set' => ['technicalName' => true, 'name' => true],
        'ld_mensura_calculation' => [
            'technicalName' => true, 'name' => true, 'unit' => false, 'formatMode' => false, 'areaScope' => false, 'motifMode' => false,
            'tierScope' => false, 'bestPriceMode' => false, 'tierBasis' => false, 'saleRule' => false,
        ],
        'ld_mensura_material' => ['technicalName' => true, 'translations.de-DE.name' => true],
        'ld_mensura_calculation_option_value' => ['calculationId' => true, 'optionValueId' => true],
        'ld_mensura_customer_group_tier' => ['customerGroupId' => true],
        'ld_mensura_product_profile' => ['productId' => true, 'type' => false],
    ];

    private ImportPlan $plan;

    /** @var array<string, list<string>> Auswahlwerte aus dem Blatt Listen */
    private array $lists = [];

    /**
     * @var array<string, array<string, array{id: string, new: bool, label: string, sheet: string, current: array<string, mixed>, desired: array<string, mixed>, origin: array<string, string>, sheets: array<string, true>}>>
     */
    private array $records = [];

    /** @var list<array{calculationId: string, materialId: string}> neue Zuordnungen Kalkulation ↔ Material */
    private array $calculationMaterials = [];

    /** @var array<string, array<string, int>> zuletzt vergebene Position je Bereich (siehe position()) */
    private array $positions = [];

    /** @var \Closure(): string */
    private \Closure $newId;

    /**
     * @param array<string, mixed> $state Bestand, siehe ImportState::fromDatabase()
     * @param (\Closure(): string)|null $newId neue IDs (Test: feste Folge)
     */
    public function __construct(private readonly array $state, ?\Closure $newId = null)
    {
        $this->newId = $newId ?? static fn (): string => bin2hex(random_bytes(16));
    }

    /**
     * @param array<string, list<array<int, string>>> $sheets Ausgabe von XlsxReader::read()
     */
    public function plan(array $sheets): ImportPlan
    {
        $this->plan = new ImportPlan();
        $this->records = [];
        $this->calculationMaterials = [];
        $this->positions = [];
        $this->lists = $this->readLists($sheets['Listen'] ?? []);

        $this->readOnly($sheets, 'Kategorien', 'Kategorie-Pfad', 'Kategorien legt der Mensura-Import nicht an (Shopware Import/Export).');
        $this->options($this->table($sheets, 'Optionen'));
        $this->calculations($this->table($sheets, 'Kalkulationen'));
        $this->materials($this->table($sheets, 'Materialien'));
        $this->optionPrices($this->table($sheets, 'Optionspreise'));
        $this->tiers($this->table($sheets, 'Staffeln'));
        $this->articles($this->table($sheets, 'Artikel'));
        $this->requiredGroups();
        $this->notInTemplate($sheets);
        $this->finish();

        return $this->plan;
    }

    // ------------------------------------------------------------------------------------------------
    // Blätter
    // ------------------------------------------------------------------------------------------------

    /** @param list<array<string, string>>|null $rows */
    private function options(?array $rows): void
    {
        $sheet = 'Optionen';
        if ($rows === null) {
            return;
        }
        $defined = [];
        foreach ($rows as $row) {
            $confirmed = $this->confirmed($row);
            $this->plan->countRow($sheet, $confirmed);
            $groupName = $row['Gruppe'] ?? '';
            $valueName = $row['Wert'] ?? '';
            if ($groupName === '') {
                continue;
            }
            // Gruppenzeile = erste Zeile der Gruppe (Felder der Gruppe stehen nur dort)
            if (!isset($defined[$groupName])) {
                $defined[$groupName] = true;
                if ($confirmed) {
                    $record = &$this->record('ld_mensura_option_group', $groupName, $sheet, $this->state['groups'][$groupName] ?? null, ['technicalName' => $groupName]);
                    $this->apply($record, $sheet, $row, self::GROUP_COLUMNS);
                    $this->position($record, $sheet, $row, 'Gruppe Position', 'groups', $groupName);
                    unset($record);
                }
            }
            if (!$confirmed || $valueName === '') {
                continue;
            }
            $groupId = $this->groupId($groupName);
            if ($groupId === null) {
                $this->plan->error($sheet, \sprintf('Wert „%s“: Gruppe „%s“ fehlt (nicht bestätigt und nicht in Mensura)', $valueName, $groupName));
                continue;
            }
            $record = &$this->record('ld_mensura_option_value', $groupName . '|' . $valueName, $sheet, $this->state['values'][$groupName][$valueName] ?? null, ['technicalName' => $valueName, 'optionGroupId' => $groupId]);
            $this->apply($record, $sheet, $row, self::VALUE_COLUMNS);
            $this->position($record, $sheet, $row, 'Wert Position', 'values', $groupName, $valueName);
            unset($record);
        }
    }

    /**
     * Position eines Datensatzes (KONZEPT 3e „Positionen“, M31-1 a): Spalte gefüllt → diese Position; leer und vorhanden →
     * Position bleibt; leer und neu → hinten angefügt (höchste Position im Bereich + 1, in Blattreihenfolge). Datensätze,
     * die die Datei nicht enthält, behalten ihre Position immer. Der Bereich ist: alle Gruppen (`groups`), die Werte einer
     * Gruppe (`values`) bzw. die Optionspreise einer Kalkulation (`assignments`).
     *
     * @param array<string, mixed>  $record
     * @param array<string, string> $row
     */
    private function position(array &$record, string $sheet, array $row, string $column, string $area, string $scope, ?string $item = null): void
    {
        $label = $item === null ? $scope : $scope . '|' . $item;
        $raw = trim($row[$column] ?? '');
        if ($raw !== '') {
            $position = self::integer($raw);
            if ($position === null || $position < 0) {
                $this->plan->error($sheet, \sprintf('%s: Spalte „%s“ erwartet eine ganze Zahl ab 0, nicht „%s“', $record['label'], $column, $raw));

                return;
            }
            $this->set($record, $sheet, 'position', $position);
            $this->positions[$area][$scope] = max($this->positions[$area][$scope] ?? $this->maxPosition($area, $scope), $position);
            $old = $record['current']['position'] ?? null;
            if (!$record['new'] && $old !== $position) {
                $this->plan->collect($sheet, \sprintf('Position aus Spalte „%s“ geändert', $column), \sprintf('%s: %s → %d', $label, $old ?? '–', $position));
            }

            return;
        }
        if (!$record['new'] || isset($record['desired']['position'])) {
            return; // vorhanden (oder schon aus einer früheren Zeile gesetzt): Position bleibt
        }
        $position = ($this->positions[$area][$scope] ?? $this->maxPosition($area, $scope)) + 1;
        $this->positions[$area][$scope] = $position;
        $this->set($record, $sheet, 'position', $position);
        $this->plan->collect($sheet, 'neu, hinten angefügt (Position)', \sprintf('%s → %d', $label, $position));
    }

    /** Höchste Position im Bestand eines Bereichs (0, wenn leer). */
    private function maxPosition(string $area, string $scope): int
    {
        $rows = match ($area) {
            'groups' => $this->state['groups'] ?? [],
            'values' => $this->state['values'][$scope] ?? [],
            'assignments' => array_filter($this->state['assignments'] ?? [], static fn ($key) => str_starts_with((string) $key, $scope . '|'), \ARRAY_FILTER_USE_KEY),
            default => [],
        };
        $max = 0;
        foreach ($rows as $current) {
            $max = max($max, (int) ($current['position'] ?? 0));
        }

        return $max;
    }

    /** @param list<array<string, string>>|null $rows */
    private function calculations(?array $rows): void
    {
        $sheet = 'Kalkulationen';
        foreach ($rows ?? [] as $row) {
            $confirmed = $this->confirmed($row);
            $this->plan->countRow($sheet, $confirmed);
            $name = $row['Technischer Name'] ?? '';
            if (!$confirmed || $name === '') {
                continue;
            }
            $current = $this->state['calculations'][$name] ?? null;
            $record = &$this->record('ld_mensura_calculation', $name, $sheet, $current, ['technicalName' => $name, 'active' => true]);
            $this->apply($record, $sheet, $row, self::CALCULATION_COLUMNS);
            $this->set($record, $sheet, 'priceComponents', $this->perPiece($current['priceComponents'] ?? null, $row['Grundpreis/Stk EK'] ?? '', $row['Grundpreis/Stk VK'] ?? '', $sheet, $name));
            $this->holeSettings($record, $sheet, $row, $current['holeSettings'] ?? null, $name);

            // Lieferant (LieferLotse-Nummer) und Lieferantencode; ohne LieferLotse-Eintrag bleibt das Feld, wie es ist
            $supplierNumber = trim($row['Lieferant'] ?? '');
            if ($supplierNumber !== '') {
                $supplierId = $this->state['suppliers'][$supplierNumber] ?? null;
                if ($supplierId === null) {
                    $this->plan->collect($sheet, \sprintf('Lieferant „%s“ nicht im LieferLotse, Lieferant nicht gesetzt', $supplierNumber), $name);
                } else {
                    $this->set($record, $sheet, 'supplierId', $supplierId);
                    $code = trim($row['Lieferantencode'] ?? '');
                    $this->set($record, $sheet, 'supplierCodes', $code === '' ? null : [['supplierId' => $supplierId, 'code' => $code]]);
                }
            }

            // Start-Set: eigenes Optionsset mit dem technischen Namen der Kalkulation
            $groups = self::list($row['Optionsgruppen (Start-Set)'] ?? '');
            if ($groups !== []) {
                $missing = array_values(array_filter($groups, fn (string $group) => $this->groupId($group) === null));
                if ($missing !== []) {
                    $this->plan->error($sheet, \sprintf('%s: Optionsgruppen fehlen (%s)', $name, implode(', ', $missing)));
                } else {
                    $set = &$this->record('ld_mensura_option_set', $name, $sheet, $this->state['sets'][$name] ?? null, ['technicalName' => $name]);
                    $this->set($set, $sheet, 'name', self::string($row['Name'] ?? '') ?? $name);
                    $this->set($set, $sheet, '@groups', $groups);
                    $setId = $set['id'];
                    unset($set);
                    $this->set($record, $sheet, 'optionSetId', $setId);
                }
            }
            unset($record);
        }
    }

    /**
     * Bohrungs-Einstellungen der Kalkulation aus den Spalten HOLE_SETTING_COLUMNS: gefüllte Zellen setzen ihren Schlüssel,
     * die übrigen Schlüssel bleiben. Ohne gefüllte Zelle bleibt das Feld unberührt.
     *
     * @param array<string, mixed>  $record
     * @param array<string, string> $row
     */
    private function holeSettings(array &$record, string $sheet, array $row, mixed $current, string $label): void
    {
        $settings = \is_array($current) ? $current : [];
        $touched = false;
        foreach (self::HOLE_SETTING_COLUMNS as $column => [$key, $type]) {
            $raw = trim($row[$column] ?? '');
            if ($raw === '') {
                continue;
            }
            $value = match ($type) {
                'bool' => self::bool($raw),
                'float' => self::number($raw),
                'floatlist' => ($list = array_map(static fn (string $v) => self::number($v), self::list($raw))) === [] || \in_array(null, $list, true) ? null : $list,
                'range' => preg_match('/^\s*(\d+)\s*[-–]\s*(\d+)\s*$/u', $raw, $m) === 1 && (int) $m[1] >= 1 && (int) $m[1] <= (int) $m[2] ? ['min' => (int) $m[1], 'max' => (int) $m[2]] : null,
                default => null,
            };
            if ($value === null) {
                $expected = ['bool' => 'ja/nein', 'float' => 'eine Zahl', 'floatlist' => 'Zahlen mit Semikolon getrennt, z. B. 4,5;5,5;6,6;9;11', 'range' => 'von–bis, z. B. 2-40'][$type];
                $this->plan->error($sheet, \sprintf('%s: Spalte „%s“ erwartet %s, nicht „%s“', $label, $column, $expected, $raw));
                continue;
            }
            $settings[$key] = $value;
            $touched = true;
        }
        if ($touched) {
            $this->set($record, $sheet, 'holeSettings', $settings);
        }
    }

    /** @param list<array<string, string>>|null $rows */
    private function materials(?array $rows): void
    {
        $sheet = 'Materialien';
        $position = 0;
        foreach ($rows ?? [] as $row) {
            $confirmed = $this->confirmed($row);
            $this->plan->countRow($sheet, $confirmed);
            $name = $row['Technischer Name'] ?? '';
            ++$position;
            if (!$confirmed || $name === '') {
                continue;
            }
            $current = $this->state['materials'][$name] ?? null;
            $record = &$this->record('ld_mensura_material', $name, $sheet, $current, ['technicalName' => $name, 'active' => true, 'position' => $position]);
            $this->apply($record, $sheet, $row, self::MATERIAL_COLUMNS);
            // englischer Name nur, wenn gepflegt (die en-GB-Übersetzung ist im Shop die Systemsprache und bleibt sonst stehen)
            if (trim($row['Name EN'] ?? '') !== '') {
                $this->set($record, $sheet, 'translations.en-GB.name', self::string($row['Name EN']));
            }
            $this->set($record, $sheet, 'priceComponents', $this->perPiece($current['priceComponents'] ?? null, $row['Stückpreis EK'] ?? '', $row['Stückpreis VK'] ?? '', $sheet, $name));
            $this->set($record, $sheet, 'rawFormats', $this->rawFormats($row['Rollenbreiten mm'] ?? '', $sheet, $name));
            $weight = self::number($row['Gewicht g/m²'] ?? '');
            $this->set($record, $sheet, 'weightPerSqm', $weight === null ? null : round($weight / 1000, 4));

            // Gruppe (Mensura F12) in properties.group; übrige Schlüssel von properties bleiben
            $properties = \is_array($current['properties'] ?? null) ? $current['properties'] : [];
            $group = self::string($row['Gruppe'] ?? '');
            if ($group === null) {
                unset($properties['group']);
            } else {
                $properties['group'] = $group;
            }
            $this->set($record, $sheet, 'properties', $properties === [] ? null : $properties);

            // Lieferantencode zum Lieferanten der Quelle (Comdatek → COMDATEK)
            $code = trim($row['Lieferantencode'] ?? '');
            if ($code !== '') {
                $number = strtoupper(trim($row['Quelle'] ?? ''));
                $supplierId = $this->state['suppliers'][$number] ?? null;
                if ($supplierId === null) {
                    $this->plan->collect($sheet, \sprintf('Lieferant zur Quelle „%s“ nicht im LieferLotse, Lieferantencode nicht gesetzt', $row['Quelle'] ?? ''), $name);
                } else {
                    $this->set($record, $sheet, 'supplierCodes', [['supplierId' => $supplierId, 'code' => $code]]);
                }
            }
            if (trim($row['Datenblatt-URL'] ?? '') !== '') {
                $this->plan->collect($sheet, 'Spalte „Datenblatt-URL“ noch nicht importiert (Datenblatt, F13)', $name);
            }
            $this->features($row['Eigenschaften'] ?? '', $record['id'], $name, $sheet);

            // Kalkulationen: Zuordnungen nur ergänzen
            $calculations = self::list($row['Kalkulationen'] ?? '');
            $currentCalculations = $record['current']['@calculations'] ?? [];
            foreach ($calculations as $calculation) {
                $calculationId = $this->calculationId($calculation);
                if ($calculationId === null) {
                    $this->plan->error($sheet, \sprintf('%s: Kalkulation „%s“ fehlt', $name, $calculation));
                    continue;
                }
                if (!\in_array($calculation, $currentCalculations, true)) {
                    $this->calculationMaterials[] = ['calculationId' => $calculationId, 'materialId' => $record['id']];
                }
            }
            $extra = array_diff($currentCalculations, $calculations);
            if ($extra !== []) {
                $this->plan->collect($sheet, 'Zuordnung zu Kalkulation in Mensura, nicht im Template (bleibt)', $name . ' ↔ ' . implode('/', $extra));
            }
            $this->set($record, $sheet, '@calculations', array_values(array_unique(array_merge($currentCalculations, $calculations))));

            // VK Gewerbe je Einheit → Gruppenstaffel (KONZEPT 2c)
            $business = self::number($row['VK Gewerbe je Einheit'] ?? '');
            if ($business !== null || isset($this->state['groupTiers']['material:' . $record['id']])) {
                $tier = &$this->groupTier('material', $record['id'], $name, $sheet);
                if ($tier !== null) {
                    $this->set($tier, $sheet, 'priceSale', $business);
                }
                unset($tier);
            }
            unset($record);
        }
    }

    /**
     * Spalte „Eigenschaften“ eines Materials: „Merkmal: Wert; Merkmal: Wert“ → Merkmal (technischer Name aus dem Namen,
     * fehlt es: neu als enum) und Merkmalswert des Materials. Auswahlwerte werden nur ergänzt, nie entfernt.
     */
    private function features(string $raw, string $materialId, string $material, string $sheet): void
    {
        $seen = [];
        foreach (self::list($raw) as $entry) {
            $parts = array_map('trim', explode(':', $entry, 2));
            $technicalName = self::slug($parts[0]);
            if (\count($parts) !== 2 || $technicalName === '' || $parts[1] === '') {
                $this->plan->error($sheet, \sprintf('%s: Eigenschaft „%s“ (erwartet Merkmal: Wert)', $material, $entry));
                continue;
            }
            if (isset($seen[$technicalName])) {
                $this->plan->error($sheet, \sprintf('%s: Eigenschaft „%s“ doppelt', $material, $parts[0]));
                continue;
            }
            $seen[$technicalName] = true;
            $current = $this->state['features'][$technicalName] ?? null;
            $type = $current['type'] ?? 'enum';
            if (!\in_array($type, ['enum', 'multi'], true)) {
                $this->plan->error($sheet, \sprintf('%s: Merkmal „%s“ hat Typ %s, der Import füllt nur enum/multi', $material, $technicalName, $type));
                continue;
            }
            $values = $type === 'multi' ? array_map('trim', explode(',', $parts[1])) : [$parts[1]];
            $values = array_values(array_unique(array_filter(array_map([self::class, 'featureValue'], $values), static fn (string $v) => $v !== '')));

            $feature = &$this->record('ld_mensura_feature', $technicalName, $sheet, $current, [
                'technicalName' => $technicalName,
                'type' => 'enum',
                'position' => \count($this->state['features'] ?? []) + \count($this->records['ld_mensura_feature'] ?? []) + 1,
                'translations.de-DE.name' => $parts[0],
            ], 'Merkmal ' . $technicalName);
            if ($feature['new']) {
                $this->plan->collect($sheet, 'Merkmal neu angelegt (Typ enum, Auswahl aus den Werten)', $technicalName);
            }
            $choices = $feature['desired']['choices'] ?? (\is_array($feature['current']['choices'] ?? null) ? $feature['current']['choices'] : []);
            $this->set($feature, $sheet, 'choices', array_values(array_unique(array_merge($choices, $values))));
            $featureId = $feature['id'];
            unset($feature);

            $value = &$this->record('ld_mensura_feature_value', $technicalName . '|' . $material, $sheet, $this->state['featureValues'][$technicalName . '|' . $material] ?? null, [
                'featureId' => $featureId, 'materialId' => $materialId,
            ], 'Merkmalswert ' . $technicalName . ' ' . $material);
            $this->set($value, $sheet, 'value', ['value' => $type === 'multi' ? $values : $values[0]]);
            unset($value);
        }
    }

    /** @param list<array<string, string>>|null $rows */
    private function optionPrices(?array $rows): void
    {
        $sheet = 'Optionspreise';
        foreach ($rows ?? [] as $row) {
            $confirmed = $this->confirmed($row);
            $this->plan->countRow($sheet, $confirmed);
            if (!$confirmed) {
                continue;
            }
            $calculation = $row['Kalkulation'] ?? '';
            $material = trim($row['Material'] ?? '');
            $group = $row['Gruppe'] ?? '';
            $value = $row['Wert'] ?? '';
            $label = implode(' · ', array_filter([$calculation, $material, $group . ':' . $value]));
            $calculationId = $this->calculationId($calculation);
            $materialId = $material === '' ? null : $this->materialId($material);
            $valueId = $this->valueId($group, $value);
            if ($calculationId === null || ($material !== '' && $materialId === null) || $valueId === null) {
                $this->plan->error($sheet, \sprintf('%s: %s fehlt', $label, $calculationId === null ? 'Kalkulation' : ($valueId === null ? 'Optionswert' : 'Material')));
                continue;
            }
            $key = $calculation . '|' . $material . '|' . $group . '|' . $value;
            $record = &$this->record('ld_mensura_calculation_option_value', $key, $sheet, $this->state['assignments'][$key] ?? null, [
                'calculationId' => $calculationId, 'materialId' => $materialId, 'optionValueId' => $valueId,
            ], $label);
            $this->set($record, $sheet, 'active', self::bool($row['Aktiv'] ?? '') ?? true);
            $this->set($record, $sheet, 'isDefault', self::bool($row['Standard'] ?? '') ?? false);
            $this->position($record, $sheet, $row, 'Position', 'assignments', $calculation, $material . '|' . $group . '|' . $value);
            $components = [];
            foreach (self::COMPONENT_COLUMNS as $prefix => $type) {
                $purchase = self::number($row[$prefix . ' EK'] ?? '');
                $sale = self::number($row[$prefix . ' VK'] ?? '');
                if ($purchase !== null || $sale !== null) {
                    $components[] = ['type' => $type, 'purchase' => $purchase, 'sale' => $sale];
                }
            }
            $this->set($record, $sheet, 'priceComponents', $components === [] ? null : $components);
            $conditions = [];
            foreach (['setzt voraus' => 'requires', 'schließt aus' => 'excludes'] as $column => $kind) {
                foreach (self::list($row[$column] ?? '') as $reference) {
                    $id = $this->valueReference($reference);
                    if ($id === null) {
                        $this->plan->error($sheet, \sprintf('%s: Wert „%s“ in „%s“ unbekannt oder mehrdeutig (Schreibweise Gruppe:Wert)', $label, $reference, $column));
                        continue;
                    }
                    $conditions[$kind][] = $id;
                }
            }
            $this->set($record, $sheet, 'conditions', $conditions === [] ? null : $conditions);
            unset($record);
        }
    }

    /** @param list<array<string, string>>|null $rows */
    private function tiers(?array $rows): void
    {
        $sheet = 'Staffeln';
        // Besitz → Seite → {basis, steps}
        $collected = [];
        foreach ($rows ?? [] as $row) {
            $confirmed = $this->confirmed($row);
            $this->plan->countRow($sheet, $confirmed);
            if (!$confirmed) {
                continue;
            }
            $owner = $row['Gehört zu'] ?? '';
            $key = $row['Schlüssel'] ?? '';
            $side = match ($row['Seite'] ?? '') {
                'EK' => 'purchase',
                'VK' => 'sale',
                'VK Gewerbe' => 'business',
                default => null,
            };
            $basis = self::string($row['Basis'] ?? '');
            $from = self::number($row['ab'] ?? '');
            $price = self::number($row['Preis'] ?? '');
            $discount = self::number($row['Rabatt %'] ?? '');
            $label = $owner . ' ' . $key;
            if ($side === null || !\in_array($owner, ['calculation', 'material', 'option'], true) || $from === null || ($price === null && $discount === null)) {
                $this->plan->error($sheet, \sprintf('%s: Zeile unvollständig (Gehört zu, Seite, ab, Preis oder Rabatt)', $label));
                continue;
            }
            if ($basis !== null && !$this->allowed('tierBasis', $basis)) {
                $this->plan->error($sheet, \sprintf('%s: unbekannte Basis „%s“', $label, $basis));
                continue;
            }
            $entry = &$collected[$owner . '|' . $key][$side];
            $entry['basis'] ??= $basis ?? 'none';
            if ($basis !== null && $entry['basis'] !== $basis) {
                $this->plan->error($sheet, \sprintf('%s: unterschiedliche Basis je Seite (%s / %s)', $label, $entry['basis'], $basis));
            }
            $entry['steps'][] = $price !== null ? ['from' => $from, 'price' => $price] : ['from' => $from, 'discount' => $discount];
            unset($entry);
        }

        foreach ($collected as $ownerKey => $sides) {
            [$owner, $key] = explode('|', $ownerKey, 2);
            foreach ($sides as &$side) {
                usort($side['steps'], static fn (array $a, array $b) => $a['from'] <=> $b['from']);
            }
            unset($side);
            $entity = match ($owner) {
                'calculation' => 'ld_mensura_calculation',
                'material' => 'ld_mensura_material',
                default => 'ld_mensura_calculation_option_value',
            };
            if ($owner === 'option') {
                $parts = explode('|', $key);
                if (\count($parts) !== 3) {
                    $this->plan->error($sheet, \sprintf('option %s: Schlüssel im Format Kalkulation|Gruppe|Wert', $key));
                    continue;
                }
                $recordKey = $parts[0] . '||' . $parts[1] . '|' . $parts[2];
                $current = $this->state['assignments'][$recordKey] ?? null;
            } else {
                $recordKey = $key;
                $current = $this->state[$owner === 'calculation' ? 'calculations' : 'materials'][$key] ?? null;
            }
            if ($current === null && !isset($this->records[$entity][$recordKey])) {
                $this->plan->error($sheet, \sprintf('%s %s: Besitzer fehlt (nicht bestätigt und nicht in Mensura)', $owner, $key));
                continue;
            }
            $record = &$this->record($entity, $recordKey, $sheet, $current, []);
            $tiers = \is_array($record['current']['tiers'] ?? null) && !array_is_list($record['current']['tiers']) ? $record['current']['tiers'] : [];
            foreach (['purchase', 'sale'] as $side) {
                if (isset($sides[$side])) {
                    $tiers[$side] = $sides[$side];
                }
            }
            if (isset($sides['purchase']) || isset($sides['sale'])) {
                $this->set($record, $sheet, 'tiers', $tiers);
            }
            $ownerId = $record['id'];
            unset($record);
            if (isset($sides['business'])) {
                if ($owner === 'option') {
                    $this->plan->error($sheet, \sprintf('option %s: Gruppenstaffel gibt es nur an Material und Kalkulation', $key));
                    continue;
                }
                $tier = &$this->groupTier($owner, $ownerId, $key, $sheet);
                if ($tier !== null) {
                    $this->set($tier, $sheet, 'tiers', $sides['business']);
                }
                unset($tier);
            }
        }
    }

    /** @param list<array<string, string>>|null $rows */
    private function articles(?array $rows): void
    {
        $sheet = 'Artikel';
        foreach ($rows ?? [] as $row) {
            $confirmed = $this->confirmed($row);
            $this->plan->countRow($sheet, $confirmed);
            $number = trim($row['Artikelnummer'] ?? '');
            if (!$confirmed || $number === '') {
                continue;
            }
            $product = $this->state['products'][$number] ?? null;
            if ($product === null) {
                $this->plan->collect($sheet, 'Artikel fehlt, Produktprofil nicht angelegt (Artikel kommen über den Shopware-Import)', $number);
                continue;
            }
            // ohne Kalkulation (z. B. Handelsware/Zubehör) kein Profil: ein leeres Profil wäre nicht konfigurierbar (404)
            if (self::list($row['Kalkulationen'] ?? '') === []) {
                $product['profile'] !== null && $product['profile'] !== []
                    ? $this->plan->collect($sheet, 'Produktprofil vorhanden, aber im Template keine Kalkulation (nicht konfigurierbar, im Admin löschen oder Kalkulation eintragen)', $number)
                    : $this->plan->collect($sheet, 'ohne Kalkulation, kein Produktprofil angelegt (Shopware-Preis)', $number);
                continue;
            }
            if (trim($row['Vorgabe Format'] ?? '') !== '') {
                $this->plan->collect($sheet, 'Spalte „Vorgabe Format“ noch nicht importiert', $number);
            }
            $record = &$this->record('ld_mensura_product_profile', $number, $sheet, $product['profile'] ?? null, ['productId' => $product['id'], 'active' => true], 'Produktprofil ' . $number);
            $this->apply($record, $sheet, $row, self::PROFILE_COLUMNS);

            // Optionsregeln: nur ergänzen bzw. die genannte Gruppe (je Material) überschreiben, nie löschen
            if (\array_key_exists('Optionsregeln', $row)) {
                $rules = $this->optionRules($row['Optionsregeln'], $sheet, $number);
                if ($rules !== null && $rules !== []) {
                    $current = \is_array($record['current']['@options'] ?? null) ? $record['current']['@options'] : [];
                    $this->set($record, $sheet, '@options', array_merge($current, $rules));
                }
            }

            // Materialien des Profils: je Material eine Zeile (Kalkulation des Materials), sonst je Kalkulation „alle“
            $calculations = self::list($row['Kalkulationen'] ?? '');
            $materials = self::list($row['Materialien'] ?? '');
            $pairs = [];
            foreach ($calculations as $calculation) {
                if ($this->calculationId($calculation) === null) {
                    $this->plan->error($sheet, \sprintf('%s: Kalkulation „%s“ fehlt', $number, $calculation));
                }
            }
            if ($materials === []) {
                foreach ($calculations as $calculation) {
                    $pairs[] = $calculation . '|';
                }
            }
            foreach ($materials as $material) {
                $owner = null;
                foreach ($calculations as $calculation) {
                    if (\in_array($calculation, $this->materialCalculations($material), true)) {
                        $owner = $calculation;
                        break;
                    }
                }
                if ($owner === null) {
                    $this->plan->error($sheet, \sprintf('%s: Material „%s“ fehlt oder gehört zu keiner der Kalkulationen', $number, $material));
                    continue;
                }
                $pairs[] = $owner . '|' . $material;
            }
            $current = $record['current']['@materials'] ?? [];
            $extra = array_diff($current, $pairs);
            if ($extra !== []) {
                $this->plan->hint($sheet, \sprintf('%s: Profil hat zusätzlich %s, nicht im Template (bleibt)', $number, implode(', ', $extra)));
            }
            $this->set($record, $sheet, '@materials', array_values(array_unique(array_merge($current, $pairs))));
            unset($record);
        }
    }

    /**
     * Rechenbarkeit (nach dem Plan, Bestand + Template): Jede Pflichtgruppe im Optionsset einer Kalkulation braucht je
     * Material mindestens einen aktiven zugeordneten Wert (Zuordnung ohne Material oder für dieses Material), sonst
     * meldet die Engine `option.unavailable`. Bei Formatmodus `fixed` braucht es zusätzlich einen Wert einer Format-Gruppe
     * (sonst `format.fixed_required`). Geprüft werden die Kalkulationen aus dem Template; Fehler im Blatt Optionspreise.
     */
    private function requiredGroups(): void
    {
        $merged = function (string $entity, string $stateKey): array {
            $rows = [];
            foreach ($this->state[$stateKey] ?? [] as $key => $current) {
                $rows[(string) $key] = $current;
            }
            foreach ($this->records[$entity] ?? [] as $key => $record) {
                $rows[(string) $key] = array_merge($record['current'], $record['desired'], ['id' => $record['id']]);
            }

            return $rows;
        };
        $groups = $merged('ld_mensura_option_group', 'groups');
        $sets = [];
        foreach ($merged('ld_mensura_option_set', 'sets') as $set) {
            $sets[(string) $set['id']] = $set['@groups'] ?? [];
        }
        $materials = $merged('ld_mensura_material', 'materials');
        // aktive Zuordnungen: Kalkulation → Material ('' = alle) → Gruppe → true
        $assigned = [];
        $assignments = $this->state['assignments'] ?? [];
        foreach ($this->records['ld_mensura_calculation_option_value'] ?? [] as $key => $record) {
            $assignments[$key] = array_merge($record['current'], $record['desired']);
        }
        foreach ($assignments as $key => $assignment) {
            [$calculation, $material, $group] = explode('|', (string) $key);
            if (($assignment['active'] ?? true) !== false) {
                $assigned[$calculation][$material][$group] = true;
            }
        }

        foreach ($this->records['ld_mensura_calculation'] ?? [] as $calculation => $record) {
            $data = array_merge($record['current'], $record['desired']);
            $needed = [];
            foreach ($sets[(string) ($data['optionSetId'] ?? '')] ?? [] as $group) {
                if (\in_array($groups[$group]['type'] ?? 'standard', ['standard', 'holes'], true) && ($groups[$group]['required'] ?? true) !== false) {
                    $needed[$group] = $group;
                }
            }
            $fixed = ($data['formatMode'] ?? 'free') === 'fixed';
            $formats = array_keys(array_filter($groups, static fn (array $g) => ($g['type'] ?? null) === 'format'));
            $own = array_keys(array_filter($materials, static fn (array $m) => \in_array($calculation, $m['@calculations'] ?? [], true)));
            $missing = [];
            foreach ($own === [] ? [''] : $own as $material) {
                $available = ($assigned[$calculation][''] ?? []) + ($material === '' ? [] : ($assigned[$calculation][$material] ?? []));
                foreach ($needed as $group) {
                    if (!isset($available[$group])) {
                        $missing[$group][] = $material;
                    }
                }
                if ($fixed && array_intersect_key($available, array_flip($formats)) === []) {
                    $missing['Format (formatMode fixed)'][] = $material;
                }
            }
            foreach ($missing as $group => $without) {
                $this->plan->error('Optionspreise', \sprintf(
                    '%s: Pflichtgruppe „%s“ ohne zugeordneten Wert (%s) – nicht rechenbar',
                    $calculation,
                    $group,
                    \count($without) === \count($own === [] ? [''] : $own) ? 'alle Materialien' : 'Material ' . self::short($without),
                ));
            }
        }
    }

    /**
     * Spalte „Optionsregeln“ lesen: „gruppe[@material]=modus[:wert,wert]“, mehrere Regeln mit „;“.
     * Bei restrict/fixed/hidden ist der erste Wert der Standard. null = Fehler (im Bericht).
     *
     * @return array<string, array{mode: string, values: list<string>, default: string|null}>|null Schlüssel „gruppe|material“
     */
    private function optionRules(string $raw, string $sheet, string $number): ?array
    {
        $rules = [];
        $failed = false;
        foreach (self::list($raw) as $rule) {
            if (!preg_match('/^([^=@＠]+?)\s*(?:[@＠]\s*([^=]+?))?\s*=\s*([a-z]+)\s*(?::\s*(.*))?$/u', $rule, $match)) {
                $this->plan->error($sheet, \sprintf('%s: Optionsregel „%s“ (erwartet gruppe=modus:wert,wert oder gruppe@material=modus:wert)', $number, $rule));
                $failed = true;
                continue;
            }
            $group = $match[1];
            $material = trim($match[2] ?? '');
            $mode = $match[3];
            $values = array_values(array_filter(array_map('trim', explode(',', $match[4] ?? '')), static fn (string $v) => $v !== ''));
            $error = match (true) {
                !\in_array($mode, self::OPTION_MODES, true) || !$this->allowed('optionMode', $mode) => \sprintf('unbekannter Modus „%s“', $mode),
                $this->groupId($group) === null => \sprintf('Optionsgruppe „%s“ fehlt', $group),
                $material !== '' && $this->materialId($material) === null => \sprintf('Material „%s“ fehlt', $material),
                $mode === 'inherit' && $values !== [] => 'inherit erwartet keine Werte',
                $mode !== 'inherit' && $values === [] => \sprintf('%s erwartet mindestens einen Wert', $mode),
                \in_array($mode, ['fixed', 'hidden'], true) && \count($values) > 1 => \sprintf('%s erwartet genau einen Wert', $mode),
                default => null,
            };
            $missing = $error === null ? array_values(array_filter($values, fn (string $value) => $this->valueId($group, $value) === null)) : [];
            if ($missing !== []) {
                $error = \sprintf('Werte fehlen in Gruppe „%s“: %s', $group, implode(', ', $missing));
            }
            $key = $group . '|' . $material;
            if ($error === null && isset($rules[$key])) {
                $error = 'Gruppe doppelt';
            }
            if ($error !== null) {
                $this->plan->error($sheet, \sprintf('%s: Optionsregel „%s“: %s', $number, $rule, $error));
                $failed = true;
                continue;
            }
            $rules[$key] = ['mode' => $mode, 'values' => $mode === 'restrict' ? $values : [], 'default' => $values[0] ?? null];
        }

        return $failed ? null : $rules;
    }

    // ------------------------------------------------------------------------------------------------
    // Datensätze und Abgleich
    // ------------------------------------------------------------------------------------------------

    /**
     * Datensatz holen oder anlegen (aus dem Bestand bzw. neu mit Grundwerten).
     *
     * @param array<string, mixed>|null $current flacher Bestand inkl. `id`
     * @param array<string, mixed>      $defaults Werte nur für neue Datensätze (bei Bestand: nur Schlüsselfelder ohne Vergleich)
     *
     * @return array<string, mixed>
     */
    private function &record(string $entity, string $key, string $sheet, ?array $current, array $defaults, ?string $label = null): array
    {
        if (!isset($this->records[$entity][$key])) {
            $new = $current === null;
            $this->records[$entity][$key] = [
                'id' => $new ? ($this->newId)() : (string) $current['id'],
                'new' => $new,
                'label' => $label ?? (self::ENTITY_LABELS[$entity] . ' ' . $key),
                'sheet' => $sheet,
                'current' => $current ?? [],
                'desired' => $new ? $defaults : [],
                'origin' => $new ? array_fill_keys(array_keys($defaults), $sheet) : [],
                'sheets' => [],
            ];
        }
        $this->records[$entity][$key]['sheets'][$sheet] = true;

        return $this->records[$entity][$key];
    }

    /**
     * Ein Datensatz für die Gruppenstaffel der Kundengruppe Gewerbe (KONZEPT 2c) oder null (Gruppe fehlt).
     *
     * @return array<string, mixed>|null
     */
    private function &groupTier(string $level, string $ownerId, string $ownerKey, string $sheet): ?array
    {
        $null = null;
        $groupId = $this->state['businessGroupId'] ?? null;
        if ($groupId === null) {
            $this->plan->error($sheet, \sprintf('%s %s: Kundengruppe „Gewerbe“ fehlt in Shopware (VK Gewerbe nicht importierbar)', $level, $ownerKey));

            return $null;
        }
        $current = $this->state['groupTiers'][$level . ':' . $ownerId] ?? null;
        $record = &$this->record('ld_mensura_customer_group_tier', $level . ':' . $ownerKey, $sheet, $current, [
            'customerGroupId' => $groupId,
            $level === 'material' ? 'materialId' : 'calculationId' => $ownerId,
        ], 'Gruppenstaffel Gewerbe ' . $level . ' ' . $ownerKey);

        return $record;
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, string> $row
     * @param array<string, array{0: string, 1: string}> $columns
     */
    private function apply(array &$record, string $sheet, array $row, array $columns): void
    {
        foreach ($columns as $column => [$field, $type]) {
            if (!\array_key_exists($column, $row)) {
                continue;
            }
            $raw = $row[$column];
            if (trim($raw) === '') {
                // leere Zelle: Feld nicht setzen (neu: Standardwert der Definition, Bestand: bleibt, wie er ist)
                continue;
            }
            if (str_starts_with($type, 'print:')) {
                // Druckangaben: feste Vertragswerte (PrintSpec, gleiche Regeln wie PrintSpecValidator)
                $printColumn = substr($type, 6);
                $value = $printColumn === 'print_sides' ? (self::integer($raw) ?? trim($raw)) : trim($raw);
                $message = PrintSpec::violation($printColumn, $value);
                if ($message !== null) {
                    $this->plan->error($sheet, \sprintf('%s: Spalte „%s“: %s', $record['label'], $column, $message));
                    continue;
                }
                $this->set($record, $sheet, $field, $value);
                continue;
            }
            $value = match (true) {
                $type === 'int' => self::integer($raw),
                $type === 'float' => self::number($raw),
                $type === 'bool' => self::bool($raw),
                $type === 'list' => ($list = self::list($raw)) === [] ? null : $list,
                $type === 'intlist' => ($list = array_map('intval', self::list($raw))) === [] ? null : $list,
                default => self::string($raw),
            };
            if (str_starts_with($type, 'enum:') && $value !== null && !$this->allowed(substr($type, 5), (string) $value)) {
                $this->plan->error($sheet, \sprintf('%s: Spalte „%s“ hat unbekannten Wert „%s“', $record['label'], $column, $value)
                    . ($type === 'enum:shippingClass' ? ' (erlaubt: ' . implode(', ', ShippingClass::CLASSES) . ')' : '')
                    . ($type === 'enum:layout' ? ' (erlaubt: ' . implode(', ', Layout::LAYOUTS) . ')' : '')
                    . ($type === 'enum:holePattern' ? ' (erlaubt: ' . implode(', ', Holes::PATTERNS) . ')' : '')
                    . ($type === 'enum:groupType' ? ' (erlaubt: ' . implode(', ', self::GROUP_TYPES) . ')' : ''));
                continue;
            }
            if ($type === 'bool' && $value === null && trim($raw) !== '') {
                $this->plan->error($sheet, \sprintf('%s: Spalte „%s“ erwartet ja/nein, nicht „%s“', $record['label'], $column, $raw));
                continue;
            }
            if (\in_array($type, ['int', 'float'], true) && $value === null && trim($raw) !== '') {
                $this->plan->error($sheet, \sprintf('%s: Spalte „%s“ erwartet eine Zahl, nicht „%s“', $record['label'], $column, $raw));
                continue;
            }
            $this->set($record, $sheet, $field, $value);
        }
    }

    /** @param array<string, mixed> $record */
    private function set(array &$record, string $sheet, string $field, mixed $value): void
    {
        $record['desired'][$field] = $value;
        $record['origin'][$field] = $sheet;
    }

    private function finish(): void
    {
        $payloads = [];
        foreach (self::WRITE_ORDER as $entity) {
            foreach ($this->records[$entity] ?? [] as $record) {
                $this->checkRequired($entity, $record);
                $changes = [];
                foreach ($record['desired'] as $field => $value) {
                    $old = $record['current'][$field] ?? null;
                    if ($record['new'] || !self::same($old, $value)) {
                        $changes[$field] = ['field' => $field, 'old' => $old, 'new' => $value];
                    }
                }
                if ($record['new']) {
                    $this->plan->added($record['sheet'], $record['label']);
                }
                foreach (array_keys($record['sheets']) as $sheet) {
                    $own = array_values(array_filter($changes, static fn (array $change) => $record['origin'][$change['field']] === $sheet));
                    if ($record['new']) {
                        // ein anderes Blatt ergänzt einen neuen Datensatz (z. B. Staffel am neuen Material): dort mit aufführen
                        if ($sheet !== $record['sheet'] && $own !== []) {
                            $this->plan->added($sheet, $record['label'] . ' (' . implode(', ', array_column($own, 'field')) . ')');
                        }
                        continue;
                    }
                    $own === [] ? $this->plan->unchanged($sheet) : $this->plan->changed($sheet, $record['label'], $own);
                }
                if ($changes !== []) {
                    $payloads[$entity][] = $this->payload($entity, $record, array_keys($changes));
                }
            }
        }
        foreach (self::WRITE_ORDER as $entity) {
            $this->plan->write($entity, $payloads[$entity] ?? []);
            if ($entity === 'ld_mensura_material' && $this->calculationMaterials !== []) {
                // Zuordnungen Kalkulation ↔ Material über die Kalkulation (n:m), ergänzt nur
                $byCalculation = [];
                foreach ($this->calculationMaterials as $mapping) {
                    $byCalculation[$mapping['calculationId']][] = ['id' => $mapping['materialId']];
                }
                $this->plan->write('ld_mensura_calculation', array_map(
                    static fn (string $id, array $materials) => ['id' => $id, 'materials' => $materials],
                    array_keys($byCalculation),
                    array_values($byCalculation),
                ));
            }
        }
    }

    /**
     * Pflichtfelder prüfen, damit ein Probelauf ohne Fehler auch sicher schreibt: neue Datensätze brauchen die Felder
     * ohne Standardwert, kein Datensatz darf ein Pflichtfeld leeren.
     *
     * @param array<string, mixed> $record
     */
    private function checkRequired(string $entity, array $record): void
    {
        $missing = [];
        foreach (self::REQUIRED[$entity] ?? [] as $field => $withoutDefault) {
            $explicit = \array_key_exists($field, $record['desired']);
            $value = $record['desired'][$field] ?? null;
            $blank = $value === null || $value === '';
            if ($explicit ? $blank : ($record['new'] && $withoutDefault)) {
                $missing[] = $field;
            }
        }
        if ($missing !== []) {
            $this->plan->error($record['sheet'], \sprintf('%s: Pflichtfeld fehlt (%s)', $record['label'], implode(', ', $missing)));
        }
    }

    /**
     * @param array<string, mixed> $record
     * @param list<string>         $fields
     *
     * @return array<string, mixed>
     */
    private function payload(string $entity, array $record, array $fields): array
    {
        $payload = ['id' => $record['id']];
        foreach ($fields as $field) {
            $value = $record['desired'][$field];
            if (str_starts_with($field, 'translations.')) {
                [, $locale, $name] = explode('.', $field, 3);
                $payload['translations'][$locale][$name] = $value;
                continue;
            }
            if ($field === '@groups') {
                // Optionsset-Gruppen: bestehende Zeilen behalten ihre ID, Reihenfolge wie im Template
                $existing = $record['current']['@groupRows'] ?? [];
                $rows = [];
                foreach ($value as $index => $group) {
                    $rows[] = ['id' => $existing[$group] ?? ($this->newId)(), 'optionGroupId' => $this->groupId($group), 'position' => $index + 1];
                }
                $payload['groups'] = $rows;
                continue;
            }
            if ($field === '@materials') {
                $existing = $record['current']['@materialRows'] ?? [];
                $rows = [];
                foreach ($value as $index => $pair) {
                    [$calculation, $material] = explode('|', $pair, 2);
                    $rows[] = [
                        'id' => $existing[$pair] ?? ($this->newId)(),
                        'calculationId' => $this->calculationId($calculation),
                        'materialId' => $material === '' ? null : $this->materialId($material),
                        'position' => $index + 1,
                    ];
                }
                $payload['materials'] = $rows;
                continue;
            }
            if ($field === '@options') {
                // nur neue und geänderte Regeln schreiben; bestehende Zeilen behalten ID und Position
                $existing = $record['current']['@optionRows'] ?? [];
                $current = $record['current']['@options'] ?? [];
                $position = \count($current);
                $rows = [];
                foreach ($value as $key => $rule) {
                    if (isset($current[$key]) && self::same($current[$key], $rule)) {
                        continue;
                    }
                    [$group, $material] = explode('|', $key, 2);
                    $row = [
                        'id' => $existing[$key] ?? ($this->newId)(),
                        'optionGroupId' => $this->groupId($group),
                        'materialId' => $material === '' ? null : $this->materialId($material),
                        'mode' => $rule['mode'],
                        'valueIds' => $rule['values'] === [] ? null : array_map(fn (string $v) => $this->valueId($group, $v), $rule['values']),
                        'defaultValueId' => $rule['default'] === null ? null : $this->valueId($group, $rule['default']),
                    ];
                    if (!isset($existing[$key])) {
                        $row['position'] = ++$position;
                    }
                    $rows[] = $row;
                }
                $payload['options'] = $rows;
                continue;
            }
            if (str_starts_with($field, '@')) {
                continue;
            }
            $payload[$field] = $value;
        }
        // Neue Datensätze brauchen eine Übersetzung in der Systemsprache (en-GB): ohne englischen Text die deutschen
        // Texte übernehmen. Bestehende Datensätze haben sie schon; dort bleibt en-GB unberührt.
        if ($record['new'] && isset($payload['translations']['de-DE'])) {
            $payload['translations']['en-GB'] = ($payload['translations']['en-GB'] ?? []) + $payload['translations']['de-DE'];
        }

        return $payload;
    }

    /** Hinweis „in Mensura, nicht im Template“ für Schlüssel, die im Template gar nicht vorkommen (auch nicht als Entwurf). */
    private function notInTemplate(array $sheets): void
    {
        $checks = [
            ['Kalkulationen', 'Technischer Name', 'calculations', 'Kalkulation'],
            ['Materialien', 'Technischer Name', 'materials', 'Material'],
            ['Optionen', 'Gruppe', 'groups', 'Optionsgruppe'],
        ];
        foreach ($checks as [$sheet, $column, $stateKey, $what]) {
            $rows = $this->table($sheets, $sheet, false);
            if ($rows === null) {
                continue;
            }
            $inTemplate = array_flip(array_map(static fn (array $row) => $row[$column] ?? '', $rows));
            $missing = array_values(array_filter(array_keys($this->state[$stateKey] ?? []), static fn ($key) => !isset($inTemplate[(string) $key])));
            if ($missing !== []) {
                $this->plan->hint($sheet, \sprintf('in Mensura, nicht im Template (%d %s): %s', \count($missing), $what, self::short($missing)));
            }
        }
    }

    // ------------------------------------------------------------------------------------------------
    // Nachschlagen (geplante Datensätze vor Bestand)
    // ------------------------------------------------------------------------------------------------

    private function groupId(string $group): ?string
    {
        return $this->records['ld_mensura_option_group'][$group]['id'] ?? ($this->state['groups'][$group]['id'] ?? null);
    }

    private function valueId(string $group, string $value): ?string
    {
        return $this->records['ld_mensura_option_value'][$group . '|' . $value]['id'] ?? ($this->state['values'][$group][$value]['id'] ?? null);
    }

    /** „gruppe:wert“ oder ein im ganzen Bestand eindeutiger Wertname */
    private function valueReference(string $reference): ?string
    {
        if (str_contains($reference, ':')) {
            [$group, $value] = explode(':', $reference, 2);

            return $this->valueId(trim($group), trim($value));
        }
        $found = [];
        foreach ($this->state['values'] ?? [] as $group => $values) {
            if (isset($values[$reference])) {
                $found[$group] = $values[$reference]['id'];
            }
        }
        foreach (array_keys($this->records['ld_mensura_option_value'] ?? []) as $key) {
            [$group, $value] = explode('|', $key, 2);
            if ($value === $reference) {
                $found[$group] = $this->records['ld_mensura_option_value'][$key]['id'];
            }
        }

        return \count($found) === 1 ? reset($found) : null;
    }

    private function calculationId(string $name): ?string
    {
        return $this->records['ld_mensura_calculation'][$name]['id'] ?? ($this->state['calculations'][$name]['id'] ?? null);
    }

    private function materialId(string $name): ?string
    {
        return $this->records['ld_mensura_material'][$name]['id'] ?? ($this->state['materials'][$name]['id'] ?? null);
    }

    /** @return list<string> */
    private function materialCalculations(string $material): array
    {
        $record = $this->records['ld_mensura_material'][$material] ?? null;
        if ($record !== null) {
            return $record['desired']['@calculations'] ?? ($record['current']['@calculations'] ?? []);
        }

        return $this->state['materials'][$material]['@calculations'] ?? [];
    }

    // ------------------------------------------------------------------------------------------------
    // Zellen lesen
    // ------------------------------------------------------------------------------------------------

    /**
     * Blatt als Liste von Zeilen (Spaltenname aus Zeile 1 → Wert); Zeile 2 = Zielfeld, Daten ab Zeile 3.
     * null = Blatt fehlt (Fehler, wenn `$required`).
     *
     * @param array<string, list<array<int, string>>> $sheets
     *
     * @return list<array<string, string>>|null
     */
    private function table(array $sheets, string $name, bool $report = true): ?array
    {
        if (!isset($sheets[$name])) {
            if ($report) {
                $this->plan->error($name, 'Blatt fehlt');
            }

            return null;
        }
        $header = $sheets[$name][0] ?? [];
        if ($report && !\in_array('Status', $header, true)) {
            $this->plan->hint($name, 'Spalte „Status“ fehlt – alle Zeilen gelten als nicht bestätigt');
        }
        $rows = [];
        foreach (\array_slice($sheets[$name], 2) as $cells) {
            if (implode('', array_map('trim', $cells)) === '') {
                continue;
            }
            $row = [];
            foreach ($header as $index => $column) {
                if ($column !== '') {
                    $row[$column] = trim((string) ($cells[$index] ?? ''));
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** @param array<string, list<array<int, string>>> $sheets */
    private function readOnly(array $sheets, string $name, string $keyColumn, string $hint): void
    {
        foreach ($this->table($sheets, $name) ?? [] as $row) {
            $this->plan->countRow($name, $this->confirmed($row));
        }
        $this->plan->hint($name, $hint);
    }

    /**
     * @param list<array<int, string>> $rows
     *
     * @return array<string, list<string>>
     */
    private function readLists(array $rows): array
    {
        $header = $rows[0] ?? [];
        $lists = [];
        foreach (\array_slice($rows, 1) as $cells) {
            foreach ($header as $index => $name) {
                $value = trim((string) ($cells[$index] ?? ''));
                if ($name !== '' && $value !== '') {
                    $lists[$name][] = $value;
                }
            }
        }

        return $lists;
    }

    private function allowed(string $list, string $value): bool
    {
        // Versandklassen sind Vertrag mit Vectura (INTEGRATION.md 1): nur die festen Werte, auch ohne Blatt Listen
        if ($list === 'shippingClass' && !ShippingClass::isValid($value)) {
            return false;
        }
        // Darstellungen sind Vertrag mit dem Frontend (configurator.schema.json): feste Werte, das Blatt Listen zählt nicht
        if ($list === 'layout') {
            return Layout::isValid($value);
        }
        // Bohrbild und Gruppentyp sind Vertrag (configurator.schema.json): feste Werte, unabhängig vom Blatt Listen
        if ($list === 'holePattern') {
            return Holes::isPattern($value);
        }
        if ($list === 'groupType') {
            return \in_array($value, self::GROUP_TYPES, true);
        }

        return !isset($this->lists[$list]) || \in_array($value, $this->lists[$list], true);
    }

    /** @param array<string, string> $row */
    private function confirmed(array $row): bool
    {
        return mb_strtolower(trim($row['Status'] ?? '')) === self::STATUS_CONFIRMED;
    }

    /**
     * Preisanteil je Stück (EK/VK) in eine bestehende Liste einsetzen; andere Preisanteile bleiben.
     *
     * @return list<array<string, mixed>>|null
     */
    private function perPiece(mixed $current, string $purchase, string $sale, string $sheet, string $label): ?array
    {
        $list = array_values(array_filter(\is_array($current) ? $current : [], static fn ($c) => \is_array($c) && ($c['type'] ?? null) !== 'per_piece'));
        $p = self::number($purchase);
        $s = self::number($sale);
        if (($p === null && trim($purchase) !== '') || ($s === null && trim($sale) !== '')) {
            $this->plan->error($sheet, \sprintf('%s: Preis je Stück ist keine Zahl', $label));
        }
        if ($p !== null || $s !== null) {
            $list[] = ['type' => 'per_piece', 'purchase' => $p, 'sale' => $s];
        }

        return $list === [] ? null : $list;
    }

    /**
     * Rollenbreiten bzw. Plattenformate: „1330“ (Rolle) oder „1500x3050“ (Platte), mehrere mit „;“.
     *
     * @return list<array{width: int, length: int|null}>|null
     */
    private function rawFormats(string $raw, string $sheet, string $label): ?array
    {
        $formats = [];
        foreach (self::list($raw) as $entry) {
            if (!preg_match('/^(\d+)\s*(?:[x×]\s*(\d+))?$/u', $entry, $match)) {
                $this->plan->error($sheet, \sprintf('%s: Rohformat „%s“ (erwartet 1330 oder 1500x3050)', $label, $entry));
                continue;
            }
            $formats[] = ['width' => (int) $match[1], 'length' => isset($match[2]) ? (int) $match[2] : null];
        }

        return $formats === [] ? null : $formats;
    }

    /** Technischer Name aus einem Merkmalsnamen: „Haltbarkeit außen“ → haltbarkeit_aussen */
    public static function slug(string $name): string
    {
        $name = strtr(mb_strtolower(trim($name)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $name), '_');
    }

    /** Merkmalswert vereinheitlichen: „7J“ und „7 J“ → „7 J“, „1 - 3 J“ → „1-3 J“ */
    public static function featureValue(string $raw): string
    {
        $value = (string) preg_replace('/\s+/u', ' ', trim($raw));
        $value = (string) preg_replace('/(\d)\s*[-–]\s*(\d)/u', '$1-$2', $value);

        return (string) preg_replace('/(\d)\s*(\p{L})/u', '$1 $2', $value);
    }

    public static function string(string $raw): ?string
    {
        $value = trim($raw);

        return $value === '' ? null : $value;
    }

    public static function number(string $raw): ?float
    {
        $value = str_replace([' ', ' '], '', trim($raw));
        if ($value === '') {
            return null;
        }
        if (preg_match('/^-?\d+,\d+$/', $value)) {
            $value = str_replace(',', '.', $value);
        }

        return is_numeric($value) ? round((float) $value, 6) : null;
    }

    public static function integer(string $raw): ?int
    {
        $number = self::number($raw);

        return $number === null || abs($number - round($number)) > 1e-9 ? null : (int) round($number);
    }

    public static function bool(string $raw): ?bool
    {
        return match (mb_strtolower(trim($raw))) {
            'ja', '1', 'true', 'wahr', 'x' => true,
            'nein', '0', 'false', 'falsch' => false,
            default => null,
        };
    }

    /** @return list<string> */
    public static function list(string $raw): array
    {
        return array_values(array_filter(array_map('trim', explode(';', $raw)), static fn (string $v) => $v !== ''));
    }

    /** Vergleich Bestand ↔ Template: Zahlen mit Toleranz, Listen/Objekte rekursiv, leere Liste = null. */
    public static function same(mixed $a, mixed $b): bool
    {
        if ($a === [] ) {
            $a = null;
        }
        if ($b === []) {
            $b = null;
        }
        if (\is_array($a) && \is_array($b)) {
            if (array_is_list($a) !== array_is_list($b) || \count($a) !== \count($b)) {
                return false;
            }
            if (!array_is_list($a)) {
                ksort($a);
                ksort($b);
                if (array_keys($a) !== array_keys($b)) {
                    return false;
                }
            }
            foreach ($a as $key => $value) {
                if (!self::same($value, $b[$key] ?? null)) {
                    return false;
                }
            }

            return true;
        }
        if ((\is_int($a) || \is_float($a)) && (\is_int($b) || \is_float($b))) {
            return abs((float) $a - (float) $b) < 1e-6;
        }

        return $a === $b;
    }

    /** @param list<string> $items */
    private static function short(array $items): string
    {
        $shown = \array_slice($items, 0, 8);

        return implode(', ', $shown) . (\count($items) > 8 ? \sprintf(' … (+%d)', \count($items) - 8) : '');
    }
}
