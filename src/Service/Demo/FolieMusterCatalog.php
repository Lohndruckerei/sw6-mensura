<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Demo;

/**
 * Musterprodukt „Weiße Folie mit Druck“ nach lohndruckerei.eu (OFSKD.1), erste Anwendung des Moduls Teilung
 * (docs/FOLIEN.md). Gleiches Katalogformat wie DemoCatalog::catalog(): der Vertragstest rechnet damit, der Befehl
 * `mensura:demo:folie` schreibt dieselben Daten in die Datenbank.
 *
 * Bekannt aus dem Shop (29.11.2026): Flächenpreis 15,70 €/m², ab 5 m² Gesamtfläche 13,28 €/m², Mindestfläche 1 m²
 * je Position, Daten-Check 4,90 €, offene Daten 29,00 €, Produktionszeiten 5 / 4 / 3 / 2 / 1 / 0,5 Arbeitstage.
 * Alle übrigen Preise (andere Folien, Laminate, Schnitt, Eilzuschläge, Teilungspauschalen) und alle EK sind
 * **Testwerte** zum Ausprobieren und müssen im Backend gepflegt werden.
 *
 * Gemeinsame Bibliothek: Laminate kommen in die Gruppe `veredelung`, Schnitte in `schnitt`, Produktionszeiten in
 * `lieferzeit` (IDs wie DemoCatalog); neu sind nur die Gruppen `teilung` (nur bei Übergröße) und `datencheck`.
 */
final class FolieMusterCatalog
{
    public const PRODUCT_ID = '0194e1a0000070008000000000000a10';
    public const PRODUCT_NUMBER = 'MENSURA-MUSTER-FOLIE';

    public static function id(string $key): string
    {
        return DemoCatalog::id('folie-muster.' . $key);
    }

    /** Gruppen-ID: gemeinsame Gruppen mit der ID aus DemoCatalog */
    public static function groupId(string $group): string
    {
        return DemoCatalog::id('group.' . $group);
    }

    public static function valueId(string $group, string $value): string
    {
        return DemoCatalog::id('value.' . $group . '.' . $value);
    }

    public static function materialId(string $key): string
    {
        return self::id('material.' . $key);
    }

    /**
     * Gruppen: technicalName → [position, type, displayType, de, en, Hilfe de, Hilfe en, visibleWhen, neu?]
     *
     * @return array<string, array{0: int, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string, 7: string|null, 8: bool}>
     */
    public static function groups(): array
    {
        return [
            'veredelung' => [20, 'standard', 'select', 'Veredelung', 'Finishing', 'Schützt den Druck. Laminat wird erst nach dem Auslüften (24–72 Std.) aufgebracht.', 'Protects the print. Laminate is applied after outgassing (24–72 h).', null, false],
            'schnitt' => [50, 'standard', 'select', 'Schneiden', 'Cutting', 'Auf Rolle = ungeschnitten; Durchschneiden = rechteckig auf Endformat; Konturschnitt = entlang der Schnittlinie in der Datei.', 'On roll = uncut; cut through = rectangular to final size; contour cut = along the cut line in the file.', null, false],
            'teilung' => [55, 'standard', 'radio', 'Teilung', 'Splitting', 'Erscheint nur, wenn das Format breiter als die Folie ist. Automatisch = geringster Verschnitt, z. B. 3 Bahnen mit 15 mm Überlappung.', 'Only shown when the size is wider than the film. Automatic = least waste, e.g. 3 panels with 15 mm overlap.', 'oversize', true],
            'datencheck' => [60, 'standard', 'select', 'Daten', 'Artwork', 'Daten-Check: wir prüfen die Druckdaten vor dem Druck, z. B. Auflösung und Beschnitt.', 'Artwork check: we check the print data before printing, e.g. resolution and bleed.', null, true],
            'lieferzeit' => [90, 'delivery', 'radio', 'Produktion & Lieferung', 'Production & delivery', 'Bei Bestellung und Druckdaten bis 11:30 Uhr.', 'For orders with artwork until 11:30.', null, false],
        ];
    }

    /**
     * Neue Werte: group → technicalName → [position, de, en, deliveryDays, printMargin, panelMode, minDeliveryDays]
     * (bestehende Werte wie `veredelung.keine` und `schnitt.kontur` bleiben, wie sie sind)
     *
     * @return array<string, array<string, array{0: int, 1: string, 2: string, 3: int|null, 4: int|null, 5: string|null, 6: int|null}>>
     */
    public static function values(): array
    {
        $laminate = static fn (int $position, string $de, string $en) => [$position, $de, $en, null, null, null, 3];

        return [
            'veredelung' => [
                'lam-kratzschutz-2j' => $laminate(10, '2J Kratzschutzlaminat matt, Sandstruktur, Antirutsch', '2Y anti-scratch laminate matt, sand texture, anti-slip'),
                'lam-3j-matt' => $laminate(11, '3J Laminat matt', '3Y laminate matt'),
                'lam-3j-seidenmatt' => $laminate(12, '3J Laminat seidenmatt', '3Y laminate satin'),
                'lam-3j-glanz' => $laminate(13, '3J Laminat glanz', '3Y laminate gloss'),
                'lam-uv-matt' => $laminate(14, '5–7J Laminat matt, mit UV-Schutz', '5–7Y laminate matt, UV protection'),
                'lam-uv-seidenmatt' => $laminate(15, '5–7J Laminat seidenmatt, mit UV-Schutz', '5–7Y laminate satin, UV protection'),
                'lam-uv-glanz' => $laminate(16, '5–7J Laminat glanz, mit UV-Schutz', '5–7Y laminate gloss, UV protection'),
                'lam-antigraffiti' => $laminate(17, '5J Anti-Graffiti-Laminat Hochglanz, mit UV-Schutz', '5Y anti-graffiti laminate high gloss, UV protection'),
                'lam-oraguard-290' => $laminate(18, '10J OraGuard 290 3D gegossen, glanz, mit UV-Schutz', '10Y OraGuard 290 3D cast, gloss, UV protection'),
                'lam-onevision' => $laminate(19, '7J OneVision-Laminat für Lochfolie, hochglanz', '7Y OneVision laminate for perforated film, high gloss'),
            ],
            'schnitt' => [
                'auf-rolle' => [1, 'Nicht schneiden (auf Rolle)', 'Do not cut (on roll)', null, 30, null, null],
                'durchschneiden' => [6, 'Durchschneiden (rechteckig, Endformat)', 'Cut through (rectangular, final size)', null, 100, null, null],
            ],
            'teilung' => [
                'automatisch' => [1, 'Automatische Teilung', 'Automatic splitting', null, null, 'auto', null],
                'kundenwunsch' => [2, 'Teilung nach Kundenwunsch (Anzahl Bahnen, Richtung)', 'Custom splitting (number of panels, direction)', null, null, 'custom', null],
                'individuell' => [3, 'Individuelle Teilung (mit Beschreibung, wird geprüft)', 'Individual splitting (with description, checked by us)', null, null, 'individual', null],
            ],
            'datencheck' => [
                'kein' => [1, 'Kein Daten-Check', 'No artwork check', null, null, null, null],
                'check' => [2, 'Daten-Check', 'Artwork check', null, null, null, null],
                'offen' => [3, 'Übernahme offene Daten', 'Open files prepared by us', null, null, null, null],
            ],
            'lieferzeit' => [
                'at-5' => [10, '5 Arbeitstage', '5 working days', 5, null, null, null],
                'at-4' => [11, '4 Arbeitstage', '4 working days', 4, null, null, null],
                'at-3' => [12, '3 Arbeitstage', '3 working days', 3, null, null, null],
                'at-2' => [13, '2 Arbeitstage', '2 working days', 2, null, null, null],
                'at-1' => [14, '1 Arbeitstag', '1 working day', 1, null, null, null],
                'at-05' => [15, '0,5 Arbeitstage (Expressfertigung)', '0.5 working days (express)', 0, null, null, null],
            ],
        ];
    }

    /**
     * Folien: key → [Position, Name de, Name en, VK €/m² bis 5 m², VK ab 5 m², Rollenbreiten, Teilung erlaubt, Haltbarkeit]
     * Rollenbreiten aus den Druckbreiten des Shops abgeleitet (Druckbreite 1.330 → Rolle 1.370, 1.480 → 1.520, 1.500/1.560 → 1.600).
     *
     * @return array<string, array{0: int, 1: string, 2: string, 3: float, 4: float, 5: list<int>, 6: bool, 7: string}>
     */
    public static function materials(): array
    {
        return [
            'emblem-glanz-transparent' => [1, '3–4 J glanz, permanenter transparenter Kleber', '3–4Y gloss, permanent clear adhesive', 15.70, 13.28, [1370, 1520], true, 'monomer'],
            'emblem-glanz-blasenfrei' => [2, '3–4 J glanz, blasenfreier permanenter grauer Kleber', '3–4Y gloss, bubble-free permanent grey adhesive', 16.90, 14.30, [1060, 1370], true, 'monomer'],
            'emblem-glanz-abloesbar' => [3, '3–4 J glanz, ablösbarer grauer Kleber', '3–4Y gloss, removable grey adhesive', 16.90, 14.30, [1370, 1520], true, 'monomer'],
            'orajet-3621-matt' => [4, '4 J Orafol matt, ablösbarer grauer Kleber (Orajet 3621)', '4Y Orafol matt, removable grey adhesive (Orajet 3621)', 17.90, 15.20, [1060, 1520, 1600], true, 'monomer'],
            'orajet-3551-ra' => [5, '7 J Orafol 3551 RA glanz, permanenter blasenfreier grauer Kleber', '7Y Orafol 3551 RA gloss, permanent bubble-free grey adhesive', 21.90, 18.60, [1370, 1520], true, 'polymer'],
            'emblem-hm-7j' => [6, '7 J HM-Folie glanz, permanenter grauer Kleber', '7Y HM film gloss, permanent grey adhesive', 19.90, 16.90, [1520, 1600], true, 'polymer'],
            'orajet-3951-ra' => [7, '10 J Orafol 3951 RA glanz, permanenter blasenfreier grauer Kleber (gegossen)', '10Y Orafol 3951 RA gloss, permanent bubble-free grey adhesive (cast)', 29.90, 25.40, [1370], true, 'gegossen'],
            'arlon-dpf-8000' => [8, '7 J Arlon DPF 8000 High-Tack semimatt, transparenter Kleber', '7Y Arlon DPF 8000 high tack semi-matt, clear adhesive', 24.90, 21.20, [1370], true, 'spezial'],
            'fassadenfolie' => [9, '1 J Fassadenfolie glanz, permanent (LG Vizuon LD3880)', '1Y facade film gloss, permanent (LG Vizuon LD3880)', 22.90, 19.50, [1370], true, 'spezial'],
            'onevision-lochfolie' => [10, '1–3 J OneVision Lochfolie glanz, schwarze Klebeseite', '1–3Y OneVision perforated film gloss, black adhesive side', 24.90, 21.20, [1370, 1520], false, 'spezial'],
        ];
    }

    /**
     * Preise je Wert in der Kalkulation: group → value → [isDefault, Preisanteile, printMargin-Override, nur für Material]
     *
     * @return list<array{0: string, 1: string, 2: bool, 3: list<array<string, mixed>>, 4: int|null, 5: string|null}>
     */
    public static function assignments(): array
    {
        $area = static fn (float $sale) => [['type' => 'per_area', 'purchase' => round($sale * 0.6, 2), 'sale' => $sale]];
        $order = static fn (float $sale, float $purchase = 0.0) => [['type' => 'per_order', 'purchase' => $purchase, 'sale' => $sale]];
        $percent = static fn (float $sale) => [['type' => 'percent', 'purchase' => 0.0, 'sale' => $sale]];
        $rows = [
            ['veredelung', 'keine', true, [], null, null],
            ['veredelung', 'lam-kratzschutz-2j', false, $area(9.00), null, null],
            ['veredelung', 'lam-3j-matt', false, $area(6.00), null, null],
            ['veredelung', 'lam-3j-seidenmatt', false, $area(6.00), null, null],
            ['veredelung', 'lam-3j-glanz', false, $area(6.00), null, null],
            ['veredelung', 'lam-uv-matt', false, $area(8.00), null, null],
            ['veredelung', 'lam-uv-seidenmatt', false, $area(8.00), null, null],
            ['veredelung', 'lam-uv-glanz', false, $area(8.00), null, null],
            ['veredelung', 'lam-antigraffiti', false, $area(12.00), null, null],
            // gegossenes 3D-Laminat nur zur gegossenen Folie, OneVision-Laminat nur zur Lochfolie
            ['veredelung', 'lam-oraguard-290', false, $area(17.92), null, 'orajet-3951-ra'],
            ['veredelung', 'lam-onevision', false, $area(22.59), null, 'onevision-lochfolie'],
            ['schnitt', 'auf-rolle', true, [], null, null],
            // Durchschneiden: Fläche je Stück × Aufpreis × Stück + Einrichtepauschale der Maschine (E-F5)
            ['schnitt', 'durchschneiden', false, [['type' => 'per_area_net', 'purchase' => 0.80, 'sale' => 2.00], ['type' => 'per_order', 'purchase' => 2.00, 'sale' => 5.00]], null, null],
            ['schnitt', 'kontur', false, [['type' => 'per_area_net', 'purchase' => 1.60, 'sale' => 4.00], ['type' => 'per_order', 'purchase' => 3.00, 'sale' => 8.00]], 100, null],
            ['teilung', 'automatisch', true, $order(5.00), null, null],
            ['teilung', 'kundenwunsch', false, $order(10.00), null, null],
            ['teilung', 'individuell', false, $order(15.00), null, null],
            ['datencheck', 'kein', true, [], null, null],
            ['datencheck', 'check', false, $order(4.90), null, null],
            ['datencheck', 'offen', false, $order(29.00), null, null],
            ['lieferzeit', 'at-5', true, [], null, null],
            ['lieferzeit', 'at-4', false, $percent(10.0), null, null],
            ['lieferzeit', 'at-3', false, $percent(20.0), null, null],
            ['lieferzeit', 'at-2', false, $percent(35.0), null, null],
            ['lieferzeit', 'at-1', false, $percent(50.0), null, null],
            ['lieferzeit', 'at-05', false, $percent(80.0), null, null],
        ];
        // Lochfolie nur ohne Laminat oder mit OneVision-Laminat: Regel im Produktprofil (restrict je Material), siehe profile()

        return $rows;
    }

    /** @return array<string, mixed> Kalkulation (Felder wie die Entity) */
    public static function calculation(): array
    {
        return [
            'id' => self::id('calculation'),
            'technicalName' => 'folie-druck-muster',
            'name' => 'Folie mit Digitaldruck (Muster)',
            'active' => true,
            'unit' => 'area',
            'formatMode' => 'free',
            // absolute Grenzen; was breiter als die Rolle ist, wird geteilt
            'widthMin' => 20,
            'widthMax' => 10000,
            'heightMin' => 20,
            'heightMax' => 50000,
            'allowRotation' => true,
            'minArea' => 1.0,
            'areaRounding' => null,
            'areaScope' => 'total',
            'maxMotifs' => 100,
            'maxQuantity' => null,
            'optionSetId' => self::id('set'),
            'motifMode' => 'multiply',
            'tierScope' => 'total',
            'bestPriceMode' => 'hint',
            'tierBasis' => 'total_area',
            'tiers' => null,
            'priceRounding' => null,
            'setupPricePurchase' => null,
            'setupPriceSale' => null,
            'quantitySteps' => [1, 2, 5, 10, 25, 50, 100],
            'priceComponents' => [],
            'minimumPricePurchase' => null,
            'minimumPriceSale' => null,
            'saleRule' => 'margin',
            'saleRuleValue' => 40.0,
            'marginMin' => 35.0,
            'marginMax' => 50.0,
            'preselect' => null,
            'supplierId' => null,
            'supplierCodes' => null,
        ];
    }

    /**
     * Materialien im Katalogformat (Sprache de/en).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function materialRecords(string $language = 'de'): array
    {
        $records = [];
        foreach (self::materials() as $key => [$position, $de, $en, $sale, $saleFrom5, $rolls, $panelization, $durability]) {
            $id = self::materialId($key);
            $records[$id] = [
                'id' => $id,
                'technicalName' => 'muster-' . $key,
                'code' => strtoupper(substr(str_replace('-', '', $key), 0, 10)),
                'active' => true,
                'position' => $position,
                // EK = Testwert (60 % vom VK), bitte pflegen
                'pricePurchase' => round($sale * 0.6, 2),
                'priceSale' => $sale,
                'minimumPricePurchase' => null,
                'minimumPriceSale' => null,
                'minArea' => null,
                'areaRounding' => null,
                'tierBasis' => 'total_area',
                'tiers' => [
                    'purchase' => ['basis' => 'total_area', 'steps' => [['from' => 5, 'price' => round($saleFrom5 * 0.6, 2)]]],
                    'sale' => ['basis' => 'total_area', 'steps' => [['from' => 5, 'price' => $saleFrom5]]],
                ],
                'priceComponents' => null,
                'optionSetId' => null,
                'widthMax' => null,
                'heightMax' => null,
                'weightPerSqm' => 0.12,
                'rawFormats' => array_map(static fn (int $width) => ['width' => $width, 'length' => null], $rolls),
                'panelization' => $panelization,
                'panelOverlap' => 15,
                // Versand (INTEGRATION.md 1): Folie von der Rolle, gerollt versandt
                'shippingClass' => 'roll',
                'name' => $language === 'en' ? $en : $de,
                'description' => $language === 'en'
                    ? 'Sample product (lohndruckerei.eu). Prices except the standard film are test values.'
                    : 'Musterprodukt (lohndruckerei.eu). Preise außer der Standardfolie sind Testwerte.',
                'badges' => [$durability],
                'mediaUrl' => null,
                'supplierId' => null,
                'supplierCodes' => null,
            ];
        }

        return $records;
    }

    /** @return array<string, mixed> Produktprofil */
    public static function profile(): array
    {
        $materials = [];
        foreach (self::materials() as $key => [$position]) {
            $materials[] = ['id' => self::id('profile.material.' . $key), 'calculationId' => self::id('calculation'), 'materialId' => self::materialId($key), 'position' => $position, 'surchargePercent' => null];
        }

        return [
            'id' => self::id('profile'),
            'productId' => self::PRODUCT_ID,
            'type' => 'general',
            'active' => true,
            'layout' => null,
            'widthMin' => null,
            'widthMax' => null,
            'heightMin' => null,
            'heightMax' => null,
            'minQuantity' => null,
            'maxQuantity' => null,
            'minimumPriceSale' => null,
            'surchargePercent' => null,
            'priceComponents' => null,
            'quantitySteps' => [1, 2, 5, 10, 25, 50],
            'steps' => null,
            'defaults' => [
                'materialId' => self::materialId('emblem-glanz-transparent'),
                'format' => ['width' => 1000, 'height' => 1000],
                'motifs' => 1,
                'perMotif' => 1,
            ],
            'display' => null,
            'materials' => $materials,
            'options' => [
                [
                    'id' => self::id('profile.option.lochfolie-laminat'),
                    'optionGroupId' => self::groupId('veredelung'),
                    'materialId' => self::materialId('onevision-lochfolie'),
                    'mode' => 'restrict',
                    'valueIds' => [self::valueId('veredelung', 'keine'), self::valueId('veredelung', 'lam-onevision')],
                    'defaultValueId' => null,
                    'preselect' => null,
                    'position' => 1,
                ],
            ],
        ];
    }

    /**
     * Katalog wie CatalogLoader::build() – nur die Gruppen und Werte dieses Produkts.
     *
     * @return array<string, mixed>
     */
    public static function catalog(string $language = 'de'): array
    {
        $existing = DemoCatalog::valueDefinitions();
        $groups = [];
        $values = [];
        $library = DemoCatalog::groupDefinitions();
        foreach (self::groups() as $name => $definition) {
            // gemeinsame Gruppen: Stand der gemeinsamen Bibliothek (Sortiment-Import), nur teilung ist eigen
            [$position, $type, $displayType, $de, $en, $helpDe, $helpEn, $visibleWhen] = $library[$name] ?? $definition;
            $required = isset($library[$name]) ? $library[$name][8] : true;
            $groupId = self::groupId($name);
            $groups[$groupId] = [
                'id' => $groupId, 'technicalName' => $name, 'name' => $language === 'en' ? $en : $de,
                'helpText' => $language === 'en' ? $helpEn : $helpDe, 'type' => $type, 'scope' => 'position',
                'displayType' => $displayType, 'required' => $required, 'position' => $position, 'visibleWhen' => $visibleWhen,
            ];
            $definitions = self::values()[$name] ?? [];
            // gemeinsame Werte, die das Muster nutzt (veredelung.keine, schnitt.kontur)
            foreach (['keine', 'kontur'] as $shared) {
                if (isset($existing[$name][$shared])) {
                    [$p, $vde, $ven] = $existing[$name][$shared];
                    // Rand des Konturschnitts steht an der Zuordnung dieser Kalkulation (gemeinsamer Wert bleibt unverändert)
                    $definitions[$shared] = [$p, $vde, $ven, null, null, null, null];
                }
            }
            foreach ($definitions as $valueName => [$valuePosition, $valueDe, $valueEn, $days, $margin, $panelMode, $minDays]) {
                $valueId = self::valueId($name, $valueName);
                $values[$valueId] = [
                    'id' => $valueId, 'optionGroupId' => $groupId, 'technicalName' => $valueName,
                    'name' => $language === 'en' ? $valueEn : $valueDe, 'description' => null, 'badges' => null, 'mediaUrl' => null,
                    'position' => $valuePosition, 'widthAdd' => 0, 'heightAdd' => 0, 'widthFactor' => 1.0, 'heightFactor' => 1.0,
                    'deliveryDays' => $days, 'width' => null, 'height' => null, 'optionSetId' => null, 'exclusions' => null,
                    'availability' => null, 'printMargin' => $margin, 'panelMode' => $panelMode, 'minDeliveryDays' => $minDays,
                ];
            }
        }

        $optionValues = [];
        foreach (self::assignments() as $index => [$group, $value, $isDefault, $components, $margin, $onlyFor]) {
            $optionValues[] = [
                'id' => self::id('assignment.' . $group . '.' . $value . ($onlyFor !== null ? '.' . $onlyFor : '')),
                'optionValueId' => self::valueId($group, $value),
                'materialId' => $onlyFor !== null ? self::materialId($onlyFor) : null,
                'active' => true,
                'isDefault' => $isDefault,
                'position' => $index + 1,
                'priceComponents' => $components,
                'tiers' => null,
                'conditions' => null,
                'printMargin' => $margin,
            ];
        }
        $calculation = self::calculation();
        $calculation['materialIds'] = array_keys(self::materialRecords());
        $calculation['optionValues'] = $optionValues;
        $calculation['priceTables'] = [];

        $setId = self::id('set');
        $sets = [$setId => [
            'id' => $setId,
            'technicalName' => 'folie-druck-muster',
            'name' => 'Folie mit Druck (Muster)',
            'groups' => array_map(static fn (string $group, int $i) => [
                'id' => self::id('set.' . $group), 'optionGroupId' => self::groupId($group), 'position' => $i + 1, 'required' => null,
            ], ['veredelung', 'schnitt', 'teilung', 'datencheck'], [0, 1, 2, 3]),
        ]];

        return [
            'product' => ['id' => self::PRODUCT_ID, 'name' => 'Weiße Folie mit Druck (Muster)'],
            'profile' => self::profile(),
            'calculations' => [$calculation['id'] => $calculation],
            'materials' => self::materialRecords($language),
            'groups' => $groups,
            'values' => $values,
            'sets' => $sets,
            'customerGroupRules' => [],
        ];
    }
}
