<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Import;

use Lohndruckerei\Mensura\Service\Calculation\Holes;
use Lohndruckerei\Mensura\Service\Calculation\Layout;
use Lohndruckerei\Mensura\Service\Calculation\MinFormat;
use Lohndruckerei\Mensura\Service\Calculation\OptionInput;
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
        // Rechnen (Import-Lücke 5, KONZEPT 3.1): Flächenrundung (auf x m² aufrunden), Endpreis-Rundung, Grenzen, eigene Formel
        'Flächenrundung m²' => ['areaRounding', 'posfloat'],
        'Endpreis runden auf €' => ['priceRounding', 'posfloat'],
        'Max. Motive' => ['maxMotifs', 'posint'],
        'Max. Menge' => ['maxQuantity', 'posint'],
        'Formel' => ['formula', 'string'],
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
        'Flächenrundung m²' => ['areaRounding', 'posfloat'],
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
        // Import-Lücke 3: englischer Name, Formatzugabe (mm) bzw. Multiplikator je Seite, Badges
        'Wert Name EN' => ['translations.en-GB.name', 'string'],
        'Zugabe Breite mm' => ['widthAdd', 'int'],
        'Zugabe Höhe mm' => ['heightAdd', 'int'],
        'Faktor Breite' => ['widthFactor', 'posfloat'],
        'Faktor Höhe' => ['heightFactor', 'posfloat'],
        'Wert Badges' => ['translations.de-DE.badges', 'list'],
        // Mindestformat (Vertrag minFormat): „100x100“, nur ein Maß „100x“ bzw. „x100“
        'Wert Mindestformat' => ['minFormat', 'minformat'],
        // Farbfelder (Vertrag swatches): Farbe #rrggbb und Hersteller-Farbnummer (configurator `code`, nicht das Kürzel)
        'Wert Farbe' => ['color', 'color'],
        'Wert Code' => ['colorCode', 'string'],
        // Freie Eingabe (Vertrag input): Beschriftung DE/EN und Beispiel; Pflicht, Länge, Muster über inputSettings()
        'Wert Eingabe' => ['translations.de-DE.inputLabel', 'string'],
        'Wert Eingabe EN' => ['translations.en-GB.inputLabel', 'string'],
        'Wert Eingabe Beispiel' => ['translations.de-DE.inputPlaceholder', 'string'],
    ];

    /** Freie Eingabe (`input`): Spalte → Schlüssel; leere Zelle = Schlüssel bleibt, wie er ist */
    private const INPUT_COLUMNS = [
        'Wert Eingabe Pflicht' => 'required',
        'Wert Eingabe max. Zeichen' => 'maxLength',
        'Wert Eingabe Muster' => 'pattern',
    ];

    /** Darstellungen einer Optionsgruppe wie OptionGroupDefinition::DISPLAY_TYPES (Vertrag configurator.schema.json) */
    private const DISPLAY_TYPES = ['select', 'tiles', 'radio', 'checkbox', 'number', 'multi', 'swatches'];

    /** Verfügbarkeit eines Optionswerts (`availability`, KONZEPT 4 „Lieferzeit“): Spalte → Schlüssel */
    private const AVAILABILITY_COLUMNS = [
        'Verfügbar bis Menge' => 'maxQuantity',
        'Verfügbar bis m²' => 'maxArea',
        'Verfügbar nur Material' => 'materialIds',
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
        'ld_mensura_customer_group_rule' => 'Kundengruppen-Aufschlag',
        'ld_mensura_product_profile' => 'Produktprofil',
        'ld_mensura_feature' => 'Merkmal',
        'ld_mensura_feature_value' => 'Merkmalswert',
        'ld_mensura_use_case' => 'Anwendungsfall',
        'ld_mensura_use_case_assignment' => 'Eignung',
        'ld_mensura_accessory_rule' => 'Zubehör',
        'ld_mensura_logistics_rule' => 'Logistikanteil',
    ];

    /** Blatt Anwendungsfälle (Import-Lücke 7): Felder des Anwendungsfalls, nur in seiner ersten Zeile */
    private const USE_CASE_COLUMNS = [
        'Name' => ['translations.de-DE.name', 'string'],
        'Name EN' => ['translations.en-GB.name', 'string'],
        'Beschreibung' => ['translations.de-DE.description', 'string'],
        'Beschreibung EN' => ['translations.en-GB.description', 'string'],
        'Position' => ['position', 'int'],
        'Aktiv' => ['active', 'bool'],
    ];

    /** Blatt Zubehör (Import-Lücke 7, AccessoryRuleDefinition) */
    private const ACCESSORY_COLUMNS = [
        'Mengenregel' => ['quantityRule', 'enum:accessoryQuantityRule'],
        'Faktor' => ['quantityFactor', 'posfloat'],
        'Stufe' => ['level', 'enum:accessoryLevel'],
        'Name' => ['translations.de-DE.name', 'string'],
        'Grund' => ['translations.de-DE.reason', 'string'],
        'Name EN' => ['translations.en-GB.name', 'string'],
        'Grund EN' => ['translations.en-GB.reason', 'string'],
        'Aktiv' => ['active', 'bool'],
        'Position' => ['position', 'int'],
    ];

    /** Auswahlwerte wie AccessoryRuleDefinition bzw. LogisticsRuleDefinition (ohne Shopware-Abhängigkeit, feste Werte) */
    private const FIXED_LISTS = [
        'accessoryTrigger' => ['material', 'option_value', 'use_case'],
        'accessoryQuantityRule' => ['fixed', 'per_piece', 'per_hole', 'per_perimeter', 'per_area'],
        'accessoryLevel' => ['recommended', 'required'],
        'logisticsCostType' => ['base', 'quantity', 'bulky', 'express', 'multi_source', 'other'],
        'logisticsForm' => ['percent', 'per_sqm', 'per_piece', 'per_position'],
        'logisticsThresholdBasis' => ['total_area', 'quantity'],
        'logisticsMinimumScope' => ['position', 'order'],
    ];

    /** Blatt Logistik (KONZEPT 3d.2/3d.5): Spalten → Feld der Regel */
    private const LOGISTICS_COLUMNS = [
        'Betrag' => ['value', 'float'],
        'Rampe von mm' => ['rampFrom', 'int'],
        'Rampe bis mm' => ['rampTo', 'int'],
        'Schwelle Basis' => ['thresholdBasis', 'enum:logisticsThresholdBasis'],
        'Schwelle von' => ['thresholdFrom', 'float'],
        'Schwelle bis' => ['thresholdTo', 'float'],
        'Mindestbetrag' => ['minimumAmount', 'float'],
        'Mindest-Geltung' => ['minimumScope', 'enum:logisticsMinimumScope'],
        'Aktiv' => ['active', 'bool'],
        'Notiz' => ['note', 'string'],
    ];

    /** Schreibreihenfolge (Fremdschlüssel zuerst) */
    private const WRITE_ORDER = [
        'ld_mensura_option_group', 'ld_mensura_option_value', 'ld_mensura_option_set', 'ld_mensura_calculation', 'ld_mensura_customer_group_rule',
        'ld_mensura_feature', 'ld_mensura_material', 'ld_mensura_feature_value', 'ld_mensura_calculation_option_value', 'ld_mensura_customer_group_tier', 'ld_mensura_product_profile',
        'ld_mensura_use_case', 'ld_mensura_use_case_assignment', 'ld_mensura_accessory_rule', 'ld_mensura_logistics_rule',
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
        'ld_mensura_customer_group_rule' => ['customerGroupId' => true, 'surchargePercent' => true],
        'ld_mensura_product_profile' => ['productId' => true, 'type' => false],
        'ld_mensura_use_case' => ['technicalName' => true, 'translations.de-DE.name' => true],
        'ld_mensura_use_case_assignment' => ['useCaseId' => true],
        // Zubehör braucht eine Übersetzung (TranslationsAssociationField Required): Name ist deshalb Pflicht bei neuen Regeln
        'ld_mensura_accessory_rule' => ['triggerType' => true, 'productId' => true, 'quantityRule' => true, 'quantityFactor' => true, 'level' => true, 'translations.de-DE.name' => true],
        'ld_mensura_logistics_rule' => ['costType' => true, 'form' => true, 'value' => true],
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

    /** @var array<string, list<string>> Staffeln aus „Staffel EK/VK“ je Besitzer („material|name“) → Seiten (Abgleich mit Blatt Staffeln) */
    private array $inlineTierOwners = [];

    /** @var list<array{key: string, names: list<string>, where: string}> offene „Verfügbar nur Material“ (Optionswert-Schlüssel) */
    private array $pendingMaterials = [];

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
        $this->inlineTierOwners = [];
        $this->pendingMaterials = [];
        $this->lists = $this->readLists($sheets['Listen'] ?? []);

        $this->readOnly($sheets, 'Kategorien', 'Kategorie-Pfad', 'Kategorien legt der Mensura-Import nicht an (Shopware Import/Export).');
        $this->options($this->table($sheets, 'Optionen'));
        $this->calculations($this->table($sheets, 'Kalkulationen'));
        $this->materials($this->table($sheets, 'Materialien'));
        $this->resolvePendingMaterials();
        $this->optionPrices($this->table($sheets, 'Optionspreise'));
        $this->tiers($this->table($sheets, 'Staffeln'));
        $this->articles($this->table($sheets, 'Artikel'));
        // Import-Lücke 7: freiwillige Blätter (fehlen sie, passiert nichts)
        $this->useCases($this->table($sheets, 'Anwendungsfälle', false));
        $this->accessories($this->table($sheets, 'Zubehör', false));
        $this->logistics($this->table($sheets, 'Logistik', false));
        $this->requiredGroups();
        $this->unreachableMinFormats();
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
                    $this->holeSettings($record, $sheet, $row, $record['current']['holeSettings'] ?? null, 'Optionsgruppe ' . $groupName);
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
            $this->inputSettings($record, $sheet, $row);
            $this->availability($record, $sheet, $row);
            $this->valueMedia($record, $sheet, $row);
            $this->supplierCode($record, $sheet, $row, $record['label']);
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
                $this->plan->error($sheet, \sprintf('%s: %s erwartet eine ganze Zahl ab 0, nicht „%s“', $record['label'], self::at($row, $column), $raw));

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
            $components = $this->perPiece($current['priceComponents'] ?? null, $row['Grundpreis/Stk EK'] ?? '', $row['Grundpreis/Stk VK'] ?? '', $sheet, $name);
            $this->set($record, $sheet, 'priceComponents', $this->factor($components, $row, $sheet, $name));
            $this->holeSettings($record, $sheet, $row, $current['holeSettings'] ?? null, $name);
            $this->inlineTiers($record, $sheet, $row, $name);
            $this->groupRules($record['id'], $sheet, $row, $name);
            if (trim($row['Formel'] ?? '') !== '') {
                $this->plan->collect($sheet, 'eigene Formel übernommen, die Engine rechnet sie noch nicht (Standardformel gilt, KONZEPT 4)', $name);
            }

            $supplierId = $this->supplierCode($record, $sheet, $row, $name);
            if ($supplierId !== null) {
                $this->set($record, $sheet, 'supplierId', $supplierId);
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
     * Lieferant (LieferLotse-Nummer, Spalte „Lieferant“) und „Lieferantencode“ → `supplierCodes` (Kalkulation, Optionswert).
     * Ohne LieferLotse-Eintrag bleibt das Feld, wie es ist (Hinweis). Rückgabe: Lieferanten-ID oder null.
     *
     * @param array<string, mixed>  $record
     * @param array<string, string> $row
     */
    private function supplierCode(array &$record, string $sheet, array $row, string $label): ?string
    {
        $number = trim($row['Lieferant'] ?? '');
        if ($number === '') {
            if (trim($row['Lieferantencode'] ?? '') !== '' && $sheet === 'Optionen') {
                $this->plan->error($sheet, \sprintf('%s: %s braucht einen Lieferanten (Spalte „Lieferant“)', $label, self::at($row, 'Lieferantencode')));
            }

            return null;
        }
        $supplierId = $this->state['suppliers'][$number] ?? null;
        if ($supplierId === null) {
            $this->plan->collect($sheet, \sprintf('Lieferant „%s“ nicht im LieferLotse, Lieferant nicht gesetzt', $number), $label);

            return null;
        }
        $code = trim($row['Lieferantencode'] ?? '');
        $this->set($record, $sheet, 'supplierCodes', $code === '' ? null : [['supplierId' => $supplierId, 'code' => $code]]);

        return $supplierId;
    }

    /**
     * Verfügbarkeit eines Optionswerts (`availability {maxQuantity, maxArea, materialIds}`) aus AVAILABILITY_COLUMNS:
     * gefüllte Zellen setzen ihren Schlüssel, die übrigen bleiben; Materialien über den technischen Namen.
     *
     * @param array<string, mixed>  $record
     * @param array<string, string> $row
     */
    private function availability(array &$record, string $sheet, array $row): void
    {
        $current = $record['current']['availability'] ?? null;
        $availability = \is_array($current) ? $current : [];
        $touched = false;
        foreach (self::AVAILABILITY_COLUMNS as $column => $key) {
            $raw = trim($row[$column] ?? '');
            if ($raw === '') {
                continue;
            }
            if ($key === 'materialIds') {
                // Materialien kommen erst nach den Optionen (Blatt Materialien): IDs nach materials() auflösen
                $this->pendingMaterials[] = ['key' => $record['key'], 'names' => self::list($raw), 'where' => self::at($row, $column)];
                continue;
            } else {
                $value = $key === 'maxQuantity' ? self::integer($raw) : self::number($raw);
                if ($value === null || $value <= 0) {
                    $this->plan->error($sheet, \sprintf('%s: %s erwartet %s, nicht „%s“', $record['label'], self::at($row, $column), $key === 'maxQuantity' ? 'eine ganze Zahl ab 1' : 'eine Zahl größer 0', $raw));
                    continue;
                }
            }
            $availability[$key] = $value;
            $touched = true;
        }
        if ($touched) {
            $this->set($record, $sheet, 'availability', $availability);
        }
    }

    /** Verfügbarkeit „Verfügbar nur Material“ nach dem Blatt Materialien in Material-IDs übersetzen (siehe availability()). */
    private function resolvePendingMaterials(): void
    {
        foreach ($this->pendingMaterials as $pending) {
            $record = &$this->records['ld_mensura_option_value'][$pending['key']];
            $missing = array_values(array_filter($pending['names'], fn (string $m) => $this->materialId($m) === null));
            if ($missing !== []) {
                $this->plan->error('Optionen', \sprintf('%s: %s: Material fehlt (%s)', $record['label'], $pending['where'], implode(', ', $missing)));
                unset($record);
                continue;
            }
            $current = $record['desired']['availability'] ?? $record['current']['availability'] ?? null;
            $availability = \is_array($current) ? $current : [];
            $availability['materialIds'] = array_map(fn (string $m) => (string) $this->materialId($m), $pending['names']);
            $this->set($record, 'Optionen', 'availability', $availability);
            unset($record);
        }
    }

    /**
     * Bild eines Optionswerts (Spalte „Wert Bild“): Dateiname einer vorhandenen Shopware-Mediendatei („laminat-matt.jpg“,
     * auch als URL, dann zählt der letzte Pfadteil). Der Import lädt nichts hoch; fehlt die Datei oder ist der Name
     * mehrdeutig, bleibt das Bild, wie es ist (Hinweis).
     *
     * @param array<string, mixed>  $record
     * @param array<string, string> $row
     */
    private function valueMedia(array &$record, string $sheet, array $row): void
    {
        $file = self::mediaFile($row['Wert Bild'] ?? '');
        if ($file === null) {
            return;
        }
        $ids = $this->state['media'][$file] ?? [];
        if (\count($ids) !== 1) {
            $this->plan->collect($sheet, $ids === [] ? 'Bild nicht in den Shopware-Medien, Bild nicht gesetzt' : 'Bildname in den Medien mehrdeutig, Bild nicht gesetzt', $record['label'] . ' (' . $file . ')');

            return;
        }
        $this->set($record, $sheet, 'mediaId', $ids[0]);
    }

    /** Dateiname aus Spalte „Wert Bild“: „laminat-matt.jpg“ oder URL/Pfad → „laminat-matt.jpg“ (klein), null = leer */
    public static function mediaFile(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        $path = (string) (parse_url($raw, \PHP_URL_PATH) ?? $raw);

        return mb_strtolower(rawurldecode(basename($path)));
    }

    /**
     * Preisfaktor der Kalkulation („Preisfaktor EK“/„Preisfaktor VK“) als Preisanteil `factor` (KONZEPT 4: × Π factor);
     * andere Preisanteile bleiben. Ohne gefüllte Zelle bleibt ein vorhandener Faktor stehen.
     *
     * @param list<array<string, mixed>>|null $components
     * @param array<string, string>           $row
     *
     * @return list<array<string, mixed>>|null
     */
    private function factor(?array $components, array $row, string $sheet, string $label): ?array
    {
        $values = [];
        foreach (['purchase' => 'Preisfaktor EK', 'sale' => 'Preisfaktor VK'] as $side => $column) {
            $raw = trim($row[$column] ?? '');
            if ($raw === '') {
                continue;
            }
            $value = self::number($raw);
            if ($value === null || $value <= 0) {
                $this->plan->error($sheet, \sprintf('%s: %s erwartet einen Faktor größer 0 (z. B. 1,1), nicht „%s“', $label, self::at($row, $column), $raw));
                continue;
            }
            $values[$side] = $value;
        }
        if ($values === []) {
            return $components;
        }
        $list = $components ?? [];
        $existing = null;
        foreach ($list as $index => $component) {
            if (($component['type'] ?? null) === 'factor') {
                $existing = $component;
                unset($list[$index]);
            }
        }
        $list = array_values($list);
        $list[] = ['type' => 'factor', 'purchase' => $values['purchase'] ?? ($existing['purchase'] ?? null), 'sale' => $values['sale'] ?? ($existing['sale'] ?? null)];

        return $list;
    }

    /**
     * Staffeln direkt in der Zeile („Staffel EK“/„Staffel VK“, Import-Lücke 6) → `tiers.purchase`/`tiers.sale` des Besitzers.
     * Schreibweise „ab:Preis“ oder „ab:Rabatt%“, mehrere mit „;“, z. B. „1:23,00; 5:21,57“ bzw. „10:5%“. Basis ist die
     * Spalte „Staffelbasis“ der Zeile, sonst die gepflegte Staffelbasis. Die andere Seite bleibt, wie sie ist.
     *
     * @param array<string, mixed>  $record
     * @param array<string, string> $row
     */
    private function inlineTiers(array &$record, string $sheet, array $row, string $label): void
    {
        $sides = [];
        foreach (['purchase' => 'Staffel EK', 'sale' => 'Staffel VK'] as $side => $column) {
            $raw = trim($row[$column] ?? '');
            if ($raw === '') {
                continue;
            }
            $basis = self::string($row['Staffelbasis'] ?? '') ?? (\is_string($record['current']['tierBasis'] ?? null) ? $record['current']['tierBasis'] : null);
            if ($basis === null || $basis === 'none') {
                $this->plan->error($sheet, \sprintf('%s: %s braucht eine Staffelbasis (Spalte „Staffelbasis“, z. B. quantity)', $label, self::at($row, $column)));
                continue;
            }
            $steps = self::tierSteps($raw);
            if ($steps === null) {
                $this->plan->error($sheet, \sprintf('%s: %s erwartet „ab:Preis“ oder „ab:Rabatt%%“ mit „;“ getrennt, z. B. 1:23,00; 5:21,57, nicht „%s“', $label, self::at($row, $column), $raw));
                continue;
            }
            $sides[$side] = ['basis' => $basis, 'steps' => $steps];
        }
        if ($sides === []) {
            return;
        }
        $key = $sheet === 'Kalkulationen' ? 'calculation' : 'material';
        $this->inlineTierOwners[$key . '|' . $label] = array_keys($sides);
        $current = $record['desired']['tiers'] ?? $record['current']['tiers'] ?? null;
        $tiers = \is_array($current) && !array_is_list($current) ? $current : [];
        $this->set($record, $sheet, 'tiers', array_merge($tiers, $sides));
    }

    /**
     * „1:23,00; 5:21,57“ → [{from: 1, price: 23.0}, {from: 5, price: 21.57}], „10:5%“ → {from: 10, discount: 5}; sortiert.
     * null = Schreibweise falsch (auch doppelte ab-Werte, negative Zahlen, Rabatt über 100 %).
     *
     * @return list<array{from: float, price?: float, discount?: float}>|null
     */
    public static function tierSteps(string $raw): ?array
    {
        $steps = [];
        foreach (self::list($raw) as $entry) {
            if (!preg_match('/^([^:]+):\s*([^%]+?)\s*(%?)$/u', $entry, $match)) {
                return null;
            }
            $from = self::number($match[1]);
            $amount = self::number($match[2]);
            if ($from === null || $amount === null || $from < 0 || $amount < 0 || ($match[3] === '%' && $amount > 100)) {
                return null;
            }
            foreach ($steps as $step) {
                if (abs($step['from'] - $from) < 1e-9) {
                    return null;
                }
            }
            $steps[] = $match[3] === '%' ? ['from' => $from, 'discount' => $amount] : ['from' => $from, 'price' => $amount];
        }
        usort($steps, static fn (array $a, array $b) => $a['from'] <=> $b['from']);

        return $steps === [] ? null : $steps;
    }

    /**
     * Kundengruppen-Aufschläge der Kalkulation („Kundengruppen-Aufschlag“, KONZEPT 2c) → `ld_mensura_customer_group_rule`:
     * „Endkunde: 15; Gewerbe: 0“, optional mit eigener Endpreis-Rundung „Endkunde: 15 @ 0,05“. Kundengruppen über ihren
     * Namen (jede Sprache). Genannte Gruppen werden ergänzt bzw. geändert, nicht genannte Regeln bleiben.
     *
     * @param array<string, string> $row
     */
    private function groupRules(string $calculationId, string $sheet, array $row, string $calculation): void
    {
        $column = 'Kundengruppen-Aufschlag';
        $seen = [];
        foreach (self::list($row[$column] ?? '') as $entry) {
            $ok = preg_match('/^(.+?)\s*:\s*(-?[\d.,]+)\s*%?\s*(?:@\s*([\d.,]+))?$/u', $entry, $match) === 1;
            $percent = $ok ? self::number($match[2]) : null;
            $rounding = $ok && isset($match[3]) && $match[3] !== '' ? self::number($match[3]) : null;
            if (!$ok || $percent === null || $percent <= -100 || (isset($match[3]) && $match[3] !== '' && ($rounding === null || $rounding <= 0))) {
                $this->plan->error($sheet, \sprintf('%s: %s: „%s“ (erwartet Kundengruppe: Prozent, z. B. Endkunde: 15 oder Endkunde: 15 @ 0,05)', $calculation, self::at($row, $column), $entry));
                continue;
            }
            $group = trim($match[1]);
            $groupId = $this->state['customerGroups'][mb_strtolower($group)] ?? null;
            if ($groupId === null) {
                $this->plan->error($sheet, \sprintf('%s: %s: Kundengruppe „%s“ fehlt in Shopware', $calculation, self::at($row, $column), $group));
                continue;
            }
            if (isset($seen[$groupId])) {
                $this->plan->error($sheet, \sprintf('%s: %s: Kundengruppe „%s“ doppelt', $calculation, self::at($row, $column), $group));
                continue;
            }
            $seen[$groupId] = true;
            $current = $this->state['groupRules'][$calculationId . '|' . $groupId] ?? null;
            $rule = &$this->record('ld_mensura_customer_group_rule', $calculation . '|' . $group, $sheet, $current, [
                'calculationId' => $calculationId, 'customerGroupId' => $groupId,
            ], 'Kundengruppen-Aufschlag ' . $calculation . ' ' . $group);
            $this->set($rule, $sheet, 'surchargePercent', $percent);
            if ($rounding !== null) {
                $this->set($rule, $sheet, 'priceRounding', $rounding);
            }
            unset($rule);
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
                $this->plan->error($sheet, \sprintf('%s: %s erwartet %s, nicht „%s“', $label, self::at($row, $column), $expected, $raw));
                continue;
            }
            $settings[$key] = $value;
            $touched = true;
        }
        if ($touched) {
            $this->set($record, $sheet, 'holeSettings', $settings);
        }
    }

    /**
     * Freie Eingabe am Optionswert (Vertrag input): Pflicht, höchstens Zeichen, Muster in `input`. Ist irgendeine
     * Eingabe-Spalte gefüllt (auch nur die Beschriftung), hat der Wert danach eine freie Eingabe; leere Zellen ändern
     * nichts. Ungültige Muster (OptionInput::patternViolation, kein ReDoS) werden abgelehnt.
     *
     * @param array<string, mixed>  $record
     * @param array<string, string> $row
     */
    private function inputSettings(array &$record, string $sheet, array $row): void
    {
        $current = $record['current']['input'] ?? null;
        $settings = \is_array($current) ? $current : [];
        $touched = false;
        foreach (['Wert Eingabe', 'Wert Eingabe EN', 'Wert Eingabe Beispiel'] as $column) {
            $touched = $touched || trim($row[$column] ?? '') !== '';
        }
        $ok = true;
        foreach (self::INPUT_COLUMNS as $column => $key) {
            $raw = trim($row[$column] ?? '');
            if ($raw === '') {
                continue;
            }
            $value = match ($key) {
                'required' => self::bool($raw),
                'maxLength' => ($int = self::integer($raw)) !== null && $int >= 1 && $int <= OptionInput::MAX_LENGTH_LIMIT ? $int : null,
                default => $raw,
            };
            $message = match (true) {
                $value === null && $key === 'required' => 'ja/nein',
                $value === null => \sprintf('eine ganze Zahl von 1 bis %d', OptionInput::MAX_LENGTH_LIMIT),
                $key === 'pattern' => OptionInput::patternViolation($raw),
                default => null,
            };
            if ($message !== null) {
                $this->plan->error($sheet, $key === 'pattern'
                    ? \sprintf('%s: %s: %s', $record['label'], self::at($row, $column), $message)
                    : \sprintf('%s: %s erwartet %s, nicht „%s“', $record['label'], self::at($row, $column), $message, $raw));
                $ok = false;
                continue;
            }
            $settings[$key] = $value;
            $touched = true;
        }
        if ($touched && $ok) {
            $this->set($record, $sheet, 'input', $settings + ['required' => false, 'maxLength' => OptionInput::MAX_LENGTH_DEFAULT]);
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
            $this->holeSettings($record, $sheet, $row, $current['holeSettings'] ?? null, $name);
            $this->inlineTiers($record, $sheet, $row, $name);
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
            // „Lieferant“ (LieferLotse-Nummer, wie in Kalkulationen und Optionen) oder wie bisher „Quelle“
            $source = trim($row['Lieferant'] ?? '') !== '' ? trim($row['Lieferant']) : trim($row['Quelle'] ?? '');
            if ($source !== '') {
                // Standard-Lieferant im LieferLotse (INTEGRATION.md 11); geschrieben wird nur über dessen Dienst
                $this->plan->supplierAssignment($record['id'], $name, strtoupper($source), $code === '' ? null : $code);
            }
            if ($code !== '') {
                $number = strtoupper($source);
                $supplierId = $this->state['suppliers'][$number] ?? null;
                if ($supplierId === null) {
                    $this->plan->collect($sheet, \sprintf('Lieferant zur Quelle „%s“ nicht im LieferLotse, Lieferantencode nicht gesetzt', $source), $name);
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
            $this->apply($record, $sheet, $row, ['Mindestformat' => ['minFormat', 'minformat']]);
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
            $twice = array_intersect(array_keys($sides), $this->inlineTierOwners[$owner . '|' . $key] ?? []);
            if ($twice !== []) {
                $this->plan->error($sheet, \sprintf('%s %s: Staffel %s steht auch in „Staffel EK/VK“ des Blatts %s – nur einen Weg nutzen', $owner, $key, implode('/', array_map(static fn (string $s) => $s === 'purchase' ? 'EK' : 'VK', $twice)), $owner === 'calculation' ? 'Kalkulationen' : 'Materialien'));
                continue;
            }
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
            $base = $record['desired']['tiers'] ?? $record['current']['tiers'] ?? null; // „Staffel EK/VK“ der Zeile zuerst
            $tiers = \is_array($base) && !array_is_list($base) ? $base : [];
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
     * Blatt Anwendungsfälle (Import-Lücke 7) → `ld_mensura_use_case` und `ld_mensura_use_case_assignment`. Je Zeile eine
     * Eignung (Material oder Produktprofil über die Artikelnummer, Eignung 0–5); die Felder des Anwendungsfalls stehen
     * nur in seiner ersten Zeile. Zuordnungen werden ergänzt bzw. geändert, nie gelöscht.
     *
     * @param list<array<string, string>>|null $rows
     */
    private function useCases(?array $rows): void
    {
        $sheet = 'Anwendungsfälle';
        $defined = [];
        foreach ($rows ?? [] as $row) {
            $confirmed = $this->confirmed($row);
            $this->plan->countRow($sheet, $confirmed);
            $name = trim($row['Technischer Name'] ?? '');
            if (!$confirmed || $name === '') {
                continue;
            }
            if (!isset($defined[$name])) {
                $defined[$name] = true;
                $record = &$this->record('ld_mensura_use_case', $name, $sheet, $this->state['useCases'][$name] ?? null, ['technicalName' => $name, 'active' => true]);
                $this->apply($record, $sheet, $row, self::USE_CASE_COLUMNS);
                unset($record);
            }
            $useCaseId = $this->records['ld_mensura_use_case'][$name]['id'];
            $material = trim($row['Material'] ?? '');
            $number = trim($row['Artikelnummer'] ?? '');
            if ($material === '' && $number === '') {
                continue; // nur Felder des Anwendungsfalls
            }
            if ($material !== '' && $number !== '') {
                $this->plan->error($sheet, \sprintf('Anwendungsfall %s: Zeile %s: entweder Material oder Artikelnummer, nicht beides', $name, $row['@row'] ?? '?'));
                continue;
            }
            if ($material !== '') {
                $materialId = $this->materialId($material);
                if ($materialId === null) {
                    $this->plan->error($sheet, \sprintf('Anwendungsfall %s: %s: Material „%s“ fehlt', $name, self::at($row, 'Material'), $material));
                    continue;
                }
                $key = $name . '|material:' . $material;
                $defaults = ['useCaseId' => $useCaseId, 'materialId' => $materialId];
            } else {
                $profileId = $this->records['ld_mensura_product_profile'][$number]['id'] ?? ($this->state['products'][$number]['profile']['id'] ?? null);
                if ($profileId === null) {
                    $this->plan->error($sheet, \sprintf('Anwendungsfall %s: %s: Artikel „%s“ hat kein Produktprofil (Blatt Artikel)', $name, self::at($row, 'Artikelnummer'), $number));
                    continue;
                }
                $key = $name . '|profile:' . $number;
                $defaults = ['useCaseId' => $useCaseId, 'productProfileId' => $profileId];
            }
            $assignment = &$this->record('ld_mensura_use_case_assignment', $key, $sheet, $this->state['useCaseAssignments'][$key] ?? null, $defaults, 'Eignung ' . str_replace('|', ' ', $key));
            $raw = trim($row['Eignung'] ?? '');
            if ($raw !== '') {
                $suitability = self::integer($raw);
                if ($suitability === null || $suitability < 0 || $suitability > 5) {
                    $this->plan->error($sheet, \sprintf('%s: %s erwartet eine ganze Zahl von 0 bis 5, nicht „%s“', $assignment['label'], self::at($row, 'Eignung'), $raw));
                } else {
                    $this->set($assignment, $sheet, 'suitability', $suitability);
                }
            }
            unset($assignment);
        }
    }

    /**
     * Blatt Zubehör (Import-Lücke 7) → `ld_mensura_accessory_rule`: Auslöser (Material, Optionswert „gruppe:wert“ oder
     * Anwendungsfall) → vorhandenes Shopware-Produkt (Artikelnummer). Schlüssel: Auslöser + Auslöser-Schlüssel +
     * Artikelnummer. Neue Regeln: Mengenregel fixed, Faktor 1, Stufe recommended, wenn die Zellen leer sind.
     *
     * @param list<array<string, string>>|null $rows
     */
    private function accessories(?array $rows): void
    {
        $sheet = 'Zubehör';
        foreach ($rows ?? [] as $row) {
            $confirmed = $this->confirmed($row);
            $this->plan->countRow($sheet, $confirmed);
            if (!$confirmed) {
                continue;
            }
            $trigger = trim($row['Auslöser'] ?? '');
            $triggerKey = trim($row['Auslöser-Schlüssel'] ?? '');
            $number = trim($row['Artikelnummer'] ?? '');
            $label = \sprintf('%s %s → %s', $trigger, $triggerKey, $number);
            if (!\in_array($trigger, self::FIXED_LISTS['accessoryTrigger'], true)) {
                $this->plan->error($sheet, \sprintf('Zubehör %s: %s hat unbekannten Wert „%s“ (erlaubt: %s)', $label, self::at($row, 'Auslöser'), $trigger, implode(', ', self::FIXED_LISTS['accessoryTrigger'])));
                continue;
            }
            [$field, $triggerId] = match ($trigger) {
                'material' => ['materialId', $this->materialId($triggerKey)],
                // nur „gruppe:wert“ (stabiler Schlüssel, so findet der nächste Lauf die Regel wieder)
                'option_value' => ['optionValueId', str_contains($triggerKey, ':') ? $this->valueReference($triggerKey) : null],
                default => ['useCaseId', $this->records['ld_mensura_use_case'][$triggerKey]['id'] ?? ($this->state['useCases'][$triggerKey]['id'] ?? null)],
            };
            if ($triggerId === null) {
                $this->plan->error($sheet, \sprintf('Zubehör %s: %s: %s „%s“ fehlt%s', $label, self::at($row, 'Auslöser-Schlüssel'), ['material' => 'Material', 'option_value' => 'Optionswert', 'use_case' => 'Anwendungsfall'][$trigger], $triggerKey, $trigger === 'option_value' ? ' (Schreibweise gruppe:wert)' : ''));
                continue;
            }
            $productId = $this->state['products'][$number]['id'] ?? null;
            if ($productId === null) {
                $this->plan->error($sheet, \sprintf('Zubehör %s: %s: Artikel „%s“ fehlt in Shopware (Zubehör kommt über den Shopware-Import)', $label, self::at($row, 'Artikelnummer'), $number));
                continue;
            }
            $key = $trigger . '|' . ($trigger === 'option_value' ? implode(':', array_map('trim', explode(':', $triggerKey, 2))) : $triggerKey) . '|' . $number;
            $record = &$this->record('ld_mensura_accessory_rule', $key, $sheet, $this->state['accessories'][$key] ?? null, [
                'triggerType' => $trigger, $field => $triggerId, 'productId' => $productId,
                'quantityRule' => 'fixed', 'quantityFactor' => 1.0, 'level' => 'recommended', 'active' => true,
            ], 'Zubehör ' . $label);
            $this->apply($record, $sheet, $row, self::ACCESSORY_COLUMNS);
            unset($record);
        }
    }

    /**
     * Blatt Logistik (KONZEPT 3d) → `ld_mensura_logistics_rule`. Ziel genau eins: Kalkulation allein, Material allein oder
     * Optionswert (Gruppe + Wert, optional auf eine Kalkulation beschränkt). Regeln werden nie überschrieben (3d.2):
     * Schlüssel ist Ziel + Kostenart + Gültig ab (leer = NULL, nicht heute); eine vorhandene Regel darf sich nur in Aktiv
     * und Notiz ändern, sonst Fehler (neue Zeile mit späterem Gültig ab). Herkunft immer `manual`. Prüfungen wie die
     * Datenbank (Rampe, Schwelle, Mindest-Geltung), damit der Probelauf sicher schreibt.
     *
     * @param list<array<string, string>>|null $rows
     */
    private function logistics(?array $rows): void
    {
        $sheet = 'Logistik';
        foreach ($rows ?? [] as $row) {
            $confirmed = $this->confirmed($row);
            $this->plan->countRow($sheet, $confirmed);
            if (!$confirmed) {
                continue;
            }
            $calculation = trim($row['Kalkulation'] ?? '');
            $material = trim($row['Material'] ?? '');
            $group = trim($row['Gruppe'] ?? '');
            $value = trim($row['Wert'] ?? '');
            $line = 'Logistik Zeile ' . ($row['@row'] ?? '?');
            if ($group !== '' || $value !== '') {
                if ($group === '' || $value === '' || $material !== '') {
                    $this->plan->error($sheet, $line . ': Optionswert braucht Gruppe und Wert, ohne Material (Ziel ist genau eins: Kalkulation, Material oder Optionswert)');
                    continue;
                }
                $target = ['optionValueId' => $this->valueId($group, $value), 'calculationId' => $calculation === '' ? null : $this->calculationId($calculation)];
                $key = 'option:' . $calculation . '|' . $group . '|' . $value;
                $missing = $target['optionValueId'] === null ? \sprintf('Optionswert „%s:%s“', $group, $value) : ($calculation !== '' && $target['calculationId'] === null ? \sprintf('Kalkulation „%s“', $calculation) : null);
            } elseif ($material !== '') {
                if ($calculation !== '') {
                    $this->plan->error($sheet, $line . ': Material und Kalkulation zusammen geht nicht (Ziel ist genau eins: Kalkulation, Material oder Optionswert)');
                    continue;
                }
                $target = ['materialId' => $this->materialId($material)];
                $key = 'material:' . $material;
                $missing = $target['materialId'] === null ? \sprintf('Material „%s“', $material) : null;
            } elseif ($calculation !== '') {
                $target = ['calculationId' => $this->calculationId($calculation)];
                $key = 'calculation:' . $calculation;
                $missing = $target['calculationId'] === null ? \sprintf('Kalkulation „%s“', $calculation) : null;
            } else {
                $this->plan->error($sheet, $line . ': Ziel fehlt (Kalkulation, Material oder Gruppe + Wert)');
                continue;
            }
            if ($missing !== null) {
                $this->plan->error($sheet, \sprintf('%s: %s fehlt', $line, $missing));
                continue;
            }
            $costType = trim($row['Kostenart'] ?? '');
            $form = trim($row['Form'] ?? '');
            $failed = false;
            foreach (['Kostenart' => [$costType, 'logisticsCostType'], 'Form' => [$form, 'logisticsForm']] as $column => [$raw, $list]) {
                if (!\in_array($raw, self::FIXED_LISTS[$list], true)) {
                    $this->plan->error($sheet, \sprintf('Logistik: %s %s (erlaubt: %s)', self::at($row, $column), $raw === '' ? 'fehlt' : 'hat unbekannten Wert „' . $raw . '“', implode(', ', self::FIXED_LISTS[$list])));
                    $failed = true;
                }
            }
            $validFrom = self::date($row['Gültig ab'] ?? '');
            if ($validFrom === false) {
                $this->plan->error($sheet, \sprintf('Logistik: %s erwartet ein Datum TT.MM.JJJJ, nicht „%s“', self::at($row, 'Gültig ab'), $row['Gültig ab']));
                $failed = true;
            }
            if ($failed) {
                continue;
            }
            $label = \sprintf('Logistikanteil %s %s%s', str_replace('|', ' ', $key), $costType, $validFrom === null ? '' : ' ab ' . $validFrom);
            $key .= '|' . $costType . '|' . ($validFrom ?? '');
            $current = $this->state['logistics'][$key] ?? null;
            $record = &$this->record('ld_mensura_logistics_rule', $key, $sheet, $current, $target + [
                'costType' => $costType, 'form' => $form, 'validFrom' => $validFrom, 'active' => true, 'source' => 'manual',
            ], $label);
            $before = $record['desired'];
            $errors = $this->plan->errorCount();
            $this->apply($record, $sheet, $row, self::LOGISTICS_COLUMNS);
            if ($this->plan->errorCount() !== $errors) {
                unset($record);
                continue;
            }
            if ($current !== null) {
                // nie überschreiben (3d.2): außer Aktiv und Notiz muss alles gleich bleiben
                $changed = [];
                foreach (['form' => $form] + $record['desired'] as $field => $new) {
                    if (!\in_array($field, ['active', 'note'], true) && !self::same($current[$field] ?? null, $new)) {
                        $changed[] = $field;
                    }
                }
                if ($changed !== []) {
                    $this->plan->error($sheet, \sprintf('%s: Zeile %s: Regel nicht überschreiben (geändert: %s) – neue Zeile mit späterem „Gültig ab“ anlegen', $label, $row['@row'] ?? '?', implode(', ', $changed)));
                    $record['desired'] = $before;
                    unset($record);
                    continue;
                }
            }
            $data = array_merge($current ?? [], $record['desired']);
            $has = static fn (string $field): bool => ($data[$field] ?? null) !== null;
            $problem = match (true) {
                $has('rampFrom') !== $has('rampTo') => 'Rampe braucht „Rampe von mm“ und „Rampe bis mm“',
                $has('rampFrom') && (int) $data['rampTo'] < (int) $data['rampFrom'] + 100 => '„Rampe bis mm“ muss mindestens 100 mm über „Rampe von mm“ liegen',
                $has('thresholdBasis') !== $has('thresholdFrom') || $has('thresholdFrom') !== $has('thresholdTo') => 'Schwelle nur vollständig (Schwelle Basis, von und bis) oder ganz leer',
                $has('thresholdFrom') && (float) $data['thresholdTo'] <= (float) $data['thresholdFrom'] => '„Schwelle bis“ muss größer als „Schwelle von“ sein',
                $has('minimumScope') && !$has('minimumAmount') => '„Mindest-Geltung“ nur zusammen mit „Mindestbetrag“',
                default => null,
            };
            if ($problem !== null) {
                $this->plan->error($sheet, \sprintf('%s: Zeile %s: %s', $label, $row['@row'] ?? '?', $problem));
            }
            unset($record);
        }
    }

    /**
     * Datum aus einer Zelle: „01.12.2026“, „2026-12-01“ oder Excel-Seriennummer (46357) → „2026-12-01“; null = leer,
     * false = ungültig.
     */
    public static function date(string $raw): string|false|null
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^\d{5}(?:\.0+)?$/', $raw)) {
            return (new \DateTimeImmutable('1899-12-30'))->modify('+' . (int) $raw . ' days')->format('Y-m-d');
        }
        foreach (['!d.m.Y', '!Y-m-d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $raw);
            if ($date !== false && $date->format(substr($format, 1)) === $raw) {
                return $date->format('Y-m-d');
            }
        }

        return false;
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
     * Hinweis (kein Fehler): Mindestformat eines Werts über dem größten Format der Kalkulation bzw. des Materials – der
     * Wert wäre dort nie wählbar. Geprüft werden die Zuordnungen, deren Kalkulation, Material, Wert oder Zuordnung das
     * Template enthält (Bestand + Template, Drehen wie die Engine).
     */
    private function unreachableMinFormats(): void
    {
        $merged = function (string $entity, array $rows): array {
            foreach ($this->records[$entity] ?? [] as $key => $record) {
                $rows[(string) $key] = array_merge($rows[(string) $key] ?? [], $record['current'], $record['desired']);
            }

            return $rows;
        };
        $calculations = $merged('ld_mensura_calculation', $this->state['calculations'] ?? []);
        $materials = $merged('ld_mensura_material', $this->state['materials'] ?? []);
        $values = [];
        foreach ($this->state['values'] ?? [] as $group => $groupValues) {
            foreach ($groupValues as $name => $value) {
                $values[$group . '|' . $name] = $value;
            }
        }
        $values = $merged('ld_mensura_option_value', $values);
        $assignments = $merged('ld_mensura_calculation_option_value', $this->state['assignments'] ?? []);
        $found = [];
        foreach ($assignments as $key => $assignment) {
            [$calculation, $material, $group, $value] = explode('|', (string) $key);
            $touched = isset($this->records['ld_mensura_calculation_option_value'][$key]) || isset($this->records['ld_mensura_calculation'][$calculation])
                || ($material !== '' && isset($this->records['ld_mensura_material'][$material])) || isset($this->records['ld_mensura_option_value'][$group . '|' . $value]);
            $min = MinFormat::effective($assignment, $values[$group . '|' . $value] ?? null);
            if (!$touched || $min === null || !isset($calculations[$calculation])) {
                continue;
            }
            $limit = static fn (?int ...$limits): ?int => ($limits = array_filter($limits, static fn (?int $l) => $l !== null)) === [] ? null : min($limits);
            $owners = $material !== '' ? [$material] : array_keys(array_filter($materials, static fn (array $m) => \in_array($calculation, $m['@calculations'] ?? [], true)));
            foreach ($owners === [] ? [''] : $owners as $owner) {
                $data = $owner === '' ? [] : ($materials[$owner] ?? []);
                $maxWidth = $limit(self::intOrNull($calculations[$calculation]['widthMax'] ?? null), self::intOrNull($data['widthMax'] ?? null));
                $maxHeight = $limit(self::intOrNull($calculations[$calculation]['heightMax'] ?? null), self::intOrNull($data['heightMax'] ?? null));
                if ($maxWidth === null || $maxHeight === null) {
                    continue; // ohne Obergrenze ist jedes Mindestformat erreichbar
                }
                if (!MinFormat::fits($min, $maxWidth, $maxHeight, ($calculations[$calculation]['allowRotation'] ?? true) !== false)) {
                    $found[] = \sprintf('%s:%s bei %s%s (ab %s×%s, höchstens %d×%d)', $group, $value, $calculation, $owner === '' ? '' : '/' . $owner, $min['width'] ?? '–', $min['height'] ?? '–', $maxWidth, $maxHeight);
                }
            }
        }
        foreach (array_unique($found) as $item) {
            $this->plan->collect('Optionspreise', 'Mindestformat über dem größten Format, Wert nie wählbar', $item);
        }
    }

    private static function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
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
                'key' => $key,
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
                    $this->plan->error($sheet, \sprintf('%s: %s: %s', $record['label'], self::at($row, $column), $message));
                    continue;
                }
                $this->set($record, $sheet, $field, $value);
                continue;
            }
            if ($type === 'color') {
                $message = OptionInput::colorViolation(trim($raw));
                if ($message !== null) {
                    $this->plan->error($sheet, \sprintf('%s: %s: %s, nicht „%s“', $record['label'], self::at($row, $column), $message, $raw));
                    continue;
                }
                $this->set($record, $sheet, $field, strtolower(trim($raw)));
                continue;
            }
            if ($type === 'minformat') {
                $value = self::minFormat($raw);
                if ($value === null) {
                    $this->plan->error($sheet, \sprintf('%s: %s erwartet Breite x Höhe in mm, z. B. 100x100 (nur ein Maß: 100x oder x100), nicht „%s“', $record['label'], self::at($row, $column), $raw));
                    continue;
                }
                $this->set($record, $sheet, $field, $value);
                continue;
            }
            $value = match (true) {
                $type === 'int' => self::integer($raw),
                $type === 'float' => self::number($raw),
                $type === 'posint' => ($int = self::integer($raw)) !== null && $int >= 1 ? $int : null,
                $type === 'posfloat' => ($float = self::number($raw)) !== null && $float > 0 ? $float : null,
                $type === 'bool' => self::bool($raw),
                $type === 'list' => ($list = self::list($raw)) === [] ? null : $list,
                $type === 'intlist' => ($list = array_map('intval', self::list($raw))) === [] ? null : $list,
                default => self::string($raw),
            };
            if (str_starts_with($type, 'enum:') && $value !== null && !$this->allowed(substr($type, 5), (string) $value)) {
                $this->plan->error($sheet, \sprintf('%s: %s hat unbekannten Wert „%s“', $record['label'], self::at($row, $column), $value)
                    . ($type === 'enum:shippingClass' ? ' (erlaubt: ' . implode(', ', ShippingClass::CLASSES) . ')' : '')
                    . ($type === 'enum:layout' ? ' (erlaubt: ' . implode(', ', Layout::LAYOUTS) . ')' : '')
                    . ($type === 'enum:holePattern' ? ' (erlaubt: ' . implode(', ', Holes::PATTERNS) . ')' : '')
                    . ($type === 'enum:displayType' ? ' (erlaubt: ' . implode(', ', self::DISPLAY_TYPES) . ')' : '')
                    . ($type === 'enum:groupType' ? ' (erlaubt: ' . implode(', ', self::GROUP_TYPES) . ')' : '')
                    . (isset(self::FIXED_LISTS[substr($type, 5)]) ? ' (erlaubt: ' . implode(', ', self::FIXED_LISTS[substr($type, 5)]) . ')' : ''));
                continue;
            }
            if ($type === 'bool' && $value === null && trim($raw) !== '') {
                $this->plan->error($sheet, \sprintf('%s: %s erwartet ja/nein, nicht „%s“', $record['label'], self::at($row, $column), $raw));
                continue;
            }
            if (\in_array($type, ['int', 'float', 'posint', 'posfloat'], true) && $value === null) {
                $expected = ['int' => 'eine ganze Zahl', 'float' => 'eine Zahl', 'posint' => 'eine ganze Zahl ab 1', 'posfloat' => 'eine Zahl größer 0'][$type];
                $this->plan->error($sheet, \sprintf('%s: %s erwartet %s, nicht „%s“', $record['label'], self::at($row, $column), $expected, $raw));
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
        foreach (\array_slice($sheets[$name], 2) as $index => $cells) {
            if (implode('', array_map('trim', $cells)) === '') {
                continue;
            }
            // Zeilennummer wie in Excel (Daten ab Zeile 3) für Fehlermeldungen, siehe at()
            $row = ['@row' => (string) ($index + 3)];
            foreach ($header as $index => $column) {
                if ($column !== '') {
                    $row[$column] = trim((string) ($cells[$index] ?? ''));
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Fundstelle einer Zelle für Fehlermeldungen: „Zeile 7, Spalte „Max. Menge““ (Zeile wie in Excel).
     *
     * @param array<string, string> $row
     */
    private static function at(array $row, string $column): string
    {
        return isset($row['@row']) ? \sprintf('Zeile %s, Spalte „%s“', $row['@row'], $column) : \sprintf('Spalte „%s“', $column);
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
        if ($list === 'displayType') {
            return \in_array($value, self::DISPLAY_TYPES, true);
        }
        if ($list === 'holePattern') {
            return Holes::isPattern($value);
        }
        if (isset(self::FIXED_LISTS[$list])) {
            return \in_array($value, self::FIXED_LISTS[$list], true);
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

    /**
     * Mindestformat aus einer Zelle: „100x100“, „100 × 100“, „100X100“, nur Breite „100x“, nur Höhe „x100“ → {width, height}
     * (mm, je ab 1); null = ungültig.
     *
     * @return array{width: int|null, height: int|null}|null
     */
    public static function minFormat(string $raw): ?array
    {
        if (!preg_match('/^\s*(\d*)\s*[xX×]\s*(\d*)\s*$/u', $raw, $match) || ($match[1] === '' && $match[2] === '')) {
            return null;
        }
        $width = $match[1] === '' ? null : (int) $match[1];
        $height = $match[2] === '' ? null : (int) $match[2];

        return ($width !== null && $width < 1) || ($height !== null && $height < 1) ? null : ['width' => $width, 'height' => $height];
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
