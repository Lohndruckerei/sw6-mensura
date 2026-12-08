<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Demo;

/**
 * Demo- und Testdaten passend zu docs/contract/fixtures: Produkt „Aluverbund“ (Aluverbund 3 mm und Acrylglas 5 mm)
 * und Produkt „Folie“ (Folie A).
 *
 * - Aluverbund und Acrylglas = Stand des Sortiment-Imports (G18 a, 04.12.2026): Kalkulationen `aluverbund`/`acryl`,
 *   Materialien `alu-3mm`/`acryl-5mm`, Optionssets und Optionspreise wie im Shop, IDs aus dem Shop (der Import hat
 *   neue Werte und Sets mit eigenen IDs angelegt). Preise für Gäste = Kundengruppe Gewerbe (Standard des Shops).
 * - Folie A    = zweites Produkt „Folie (Mensura-Demo)“: VK wie Comdatek Green Stick 12,00 €/m² + 0,10 €/Stk, min. 8,00 €,
 *                Mindestfläche 1 m² je Position, Schrittweite 0,1 m² (Regel des Benutzers, 07.11.2026)
 *
 * Eine Quelle für beides: der Vertragstest rechnet direkt mit `catalog()`, der Befehl `mensura:demo:seed`
 * schreibt dieselben Daten (de + en) in die Datenbank (nur Fehlendes). IDs sind fest, damit die Fixtures passen.
 */
final class DemoCatalog
{
    public const PRODUCT_ID = '0194e1a0000070008000000000000a01';
    public const PRODUCT_FOLIE = '0194e1a0000070008000000000000a02';
    public const MATERIAL_ALU = '0194e1a0000070008000000000000b01';
    public const MATERIAL_ACRYL = '0194e1a0000070008000000000000b02';
    public const MATERIAL_FOLIE = '0194e1a0000070008000000000000b03';
    /** Folienplott (Vertrag Farbfelder und freie Eingabe, M31-1 Punkt 3): eigenes Produkt, Material Oracal 751C */
    public const PRODUCT_PLOTT = '0194e1a0000070008000000000000a03';
    public const MATERIAL_PLOTT = '0194e1a0000070008000000000000b04';

    /** Lieferant Comdatek (LieferLotse-Demo, lose gekoppelt: nur die ID) */
    public const SUPPLIER_COMDATEK = '0194e1a00000700080000000c0d00001';

    /** Kundengruppe Gewerbe (Standard des Shops LD-DEV): die Vertragsfälle rechnen als Gast dieser Gruppe */
    public const CUSTOMER_GROUP_GEWERBE = 'd1b7cd1014c3482b93d50cef59cfe1de';

    /** IDs aus dem Sortiment-Import, die keinem Schema folgen: Schlüssel wie bei id() */
    private const IMPORTED_IDS = [
        'value.lieferzeit.at-6' => 'c5092c3a7a645383152b307e4fa05164',
        'set.aluverbund' => 'f7cd2322a26597fc484771a70039f8fc',
        'set.acryl' => '8f671e4f39ef891feecb70ff96bfeda9',
    ];

    /** Demo-Produkte: productId → [Produktnummer, Name de, Name en, Profil-Schlüssel, Netto-Anzeigepreis] */
    public const PRODUCTS = [
        self::PRODUCT_ID => ['MENSURA-DEMO-ALU', 'Aluverbund (Mensura-Demo)', 'Aluminium composite (Mensura demo)', 'aluverbund', 29.0],
        self::PRODUCT_FOLIE => ['MENSURA-DEMO-FOLIE', 'Folie (Mensura-Demo)', 'Film (Mensura demo)', 'folie', 12.0],
        self::PRODUCT_PLOTT => ['MENSURA-DEMO-PLOTT', 'Folienplott (Mensura-Demo)', 'Vinyl cut lettering (Mensura demo)', 'folienplott', 18.0],
    ];

    public static function id(string $key): string
    {
        return self::IMPORTED_IDS[$key] ?? md5('ld-mensura-demo:' . $key);
    }

    /** ID eines Werts: Comdatek-Werte behalten deren ID, alle anderen wie id() */
    public static function valueId(string $group, string $value): string
    {
        if (!isset(self::valueDefinitions()[$group][$value]) && isset(ComdatekCatalog::newValues()[$group][$value])) {
            return ComdatekCatalog::valueId($group, $value);
        }

        return self::id('value.' . $group . '.' . $value);
    }

    /**
     * Optionsgruppen (gemeinsame Bibliothek, Stand Sortiment-Import):
     * technicalName → [position, type, displayType, de-Name, en-Name, de-Hilfe, en-Hilfe, visibleWhen, required]
     *
     * @return array<string, array{0: int, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string, 7: string|null, 8: bool}>
     */
    public static function groupDefinitions(): array
    {
        return [
            'schnitt' => [3, 'standard', 'select', 'Schneiden', 'Cutting', 'Auf Rolle = ungeschnitten; rechteckig = auf Format; Konturschnitt bis 1.200 × 2.500 mm.', 'Contour cut follows the cut line in the print file.', null, true],
            'farbigkeit' => [4, 'standard', 'radio', 'Farbigkeit', 'Colours', '4/0 = einseitig farbig, 4/4 = beidseitig, 0/0 = unbedruckt.', '“4/0” means: full colour front, blank back.', null, true],
            'veredelung' => [5, 'standard', 'select', 'Veredelung', 'Finishing', 'UV-Lack oder Laminat schützt die Platte, z. B. für den Außeneinsatz.', 'Protects the print. Anti-graffiti can be cleaned of paint.', null, false],
            'bohrung' => [6, 'holes', 'radio', 'Lochbohrungen', 'Drill holes', 'Bohrungen nach Markierung in der Datei, z. B. 4 Löcher für Abstandshalter.', 'Four holes in the corners.', null, false],
            'datencheck' => [8, 'standard', 'select', 'Daten', 'Artwork', 'Daten-Check: wir prüfen Auflösung, Beschnitt, Farbmodus und Maße vor dem Druck.', 'Artwork check: we check the print data before printing, e.g. resolution and bleed.', null, true],
            'folienfarbe' => [7, 'standard', 'swatches', 'Folienfarbe', 'Film colour', 'Oracal 751C: Farbfeld wählen oder unter „Sonderfarbe“ die Farbnummer angeben.', 'Oracal 751C: pick a swatch or enter the colour number under “Special colour”.', null, true],
            'lieferzeit' => [13, 'delivery', 'radio', 'Produktion & Lieferung', 'Production & delivery', 'Werktage ab Druckdaten-Freigabe, bei Bestellung bis 11:30 Uhr. Schneller kostet Aufpreis je m².', 'For orders with artwork until 11:30.', null, true],
        ];
    }

    /** Mindestformat je Wert (Vertrag minFormat, Beispielfall alu-kontur-mindestformat): Gruppe → Wert → {width, height} */
    public const MIN_FORMATS = [
        'schnitt' => ['kontur' => ['width' => 150, 'height' => 150]],
    ];

    /**
     * Farbfelder und freie Eingabe (Vertrag swatches/input, Beispielfälle folienplott-sonderfarbe-*): Gruppe → Wert →
     * Felder des Optionswerts (color, colorCode, input und die übersetzten Texte je Sprache)
     */
    public const SWATCHES = [
        'folienfarbe' => [
            'weiss' => ['color' => '#ffffff', 'colorCode' => '751-010'],
            'schwarz' => ['color' => '#000000', 'colorCode' => '751-070'],
            'rot' => ['color' => '#d4202c', 'colorCode' => '751-031'],
            'enzianblau' => ['color' => '#1f4e9c', 'colorCode' => '751-051'],
            'sonderfarbe' => [
                'input' => ['required' => true, 'maxLength' => 30],
                'de' => ['inputLabel' => 'Farbnummer', 'inputPlaceholder' => 'z. B. 751-031 oder RAL 3020', 'inputHelpText' => 'Oracal-Nummer, RAL oder Pantone – wir fertigen in dieser Farbe.'],
                'en' => ['inputLabel' => 'Colour number', 'inputPlaceholder' => 'e.g. 751-031 or RAL 3020', 'inputHelpText' => 'Oracal number, RAL or Pantone – we produce in this colour.'],
            ],
        ],
    ];

    /**
     * Felder für Farbfeld und freie Eingabe eines Werts in der Sprache (leer = keine).
     *
     * @return array<string, mixed>
     */
    public static function swatch(string $group, string $value, string $language): array
    {
        $definition = self::SWATCHES[$group][$value] ?? [];
        $texts = $definition[$language] ?? $definition['de'] ?? [];
        unset($definition['de'], $definition['en']);

        return $definition + $texts;
    }

    /**
     * Optionswerte mit Demo-ID (id('value.group.name')): group → technicalName → [position, de-Name, en-Name, deliveryDays|null,
     * availability|null, printMargin|null, [holePattern, holeCount] (nur Gruppe vom Typ holes)]
     *
     * @return array<string, array<string, array{0: int, 1: string, 2: string, 3: int|null, 4: array<string, mixed>|null, 5?: int|null, 6?: array{0: string, 1: int|null}}>>
     */
    public static function valueDefinitions(): array
    {
        return [
            'farbigkeit' => [
                '4-0' => [1, '4/0 einseitig', '4/0 printed one side', null, null],
                '4-4' => [2, '4/4 beidseitig', '4/4 printed both sides', null, null],
                '0-0' => [3, '0/0 unbedruckt', '0/0 unprinted (blank)', null, null],
            ],
            'veredelung' => [
                'keine' => [1, 'ohne', 'none', null, null],
            ],
            'bohrung' => [
                'nein' => [1, 'keine Bohrung', 'No', null, null, null, ['none', 0]],
                // alter Wert ohne Bohrbild (rechnet wie bisher mit 0,20 €/Stück)
                'ja' => [2, 'mit Bohrungen', 'Yes, 4 corners', null, null],
                // Bohrungen I8: Lage über holePattern, Preis per_hole je Bohrung
                'ecken-4' => [3, '4 Ecken', '4 corners', null, null, null, ['corners', 4]],
                'oben-2' => [4, '2 oben', '2 at the top', null, null, null, ['top', 2]],
                'gleichmaessig' => [5, 'gleichmäßig verteilt', 'evenly spaced', null, null, null, ['even', null]],
                'kontur' => [6, 'nach Bohrkontur in der Datei', 'as marked in the file', null, null, null, ['contour', null]],
            ],
            'schnitt' => [
                'recht' => [2, 'rechteckig (auf Format)', 'rectangular', null, null],
                'kontur' => [3, 'Konturschnitt / Freiform', 'Contour cut / free form', null, null],
            ],
            'folienfarbe' => [
                'weiss' => [1, 'Weiß', 'White', null, null],
                'schwarz' => [2, 'Schwarz', 'Black', null, null],
                'rot' => [3, 'Verkehrsrot', 'Traffic red', null, null],
                'enzianblau' => [4, 'Enzianblau', 'Gentian blue', null, null],
                'sonderfarbe' => [5, 'Sonderfarbe', 'Special colour', null, null],
            ],
            'lieferzeit' => [
                'standard' => [1, 'Standard', 'Standard', 5, null],
                'express' => [2, 'Express', 'Express', 3, ['maxQuantity' => 50]],
            ],
        ];
    }

    /**
     * Weitere Werte, die acryl und aluverbund nutzen (aus dem Sortiment-Import; IDs über valueId(), angelegt von
     * Comdatek-Demo, Folie-Muster bzw. Import): group → technicalName → [position, de, en, deliveryDays|null, printMargin|null]
     *
     * @return array<string, array<string, array{0: int, 1: string, 2: string, 3: int|null, 4: int|null}>>
     */
    public static function sortimentValueDefinitions(): array
    {
        return [
            'farbigkeit' => [
                '4-0w-partiell' => [4, '4/0 + Weiß partiell', '4/0 + partial white underprint', null, null],
                '4-0w-voll' => [5, '4/0 + Weiß vollflächig', '4/0 + full white underprint', null, null],
                '5-0-dn' => [6, '5/0 Day & Night', '5/0 day & night (4C + full white)', null, null],
            ],
            'veredelung' => [
                'uv-1' => [2, 'UV-Lack einseitig', 'UV varnish one side (matt/gloss)', null, null],
                'uv-2' => [3, 'UV-Lack beidseitig', 'UV varnish both sides (matt/gloss)', null, null],
                'lam-1' => [4, 'Laminat einseitig', 'Laminate one side (matt/gloss)', null, null],
                'ag-1' => [5, 'Anti-Graffiti einseitig', 'Anti-graffiti laminate one side', null, null],
            ],
            'datencheck' => [
                'kein' => [1, 'Kein Daten-Check', 'No artwork check', null, null],
                'check' => [2, 'Daten-Check', 'Artwork check', null, null],
                'offen' => [3, 'Übernahme offene Daten', 'Open files prepared by us', null, null],
            ],
            'lieferzeit' => [
                'at-6' => [3, '6 Arbeitstage', '6 Arbeitstage', 6, null],
                'at-5' => [4, '5 Arbeitstage', '5 working days', 5, null],
                'at-4' => [5, '4 Arbeitstage', '4 working days', 4, null],
                'at-3' => [6, '3 Arbeitstage', '3 working days', 3, null],
                'at-2' => [7, '2 Arbeitstage', '2 working days', 2, null],
            ],
        ];
    }

    /**
     * Preise je Kalkulation in Reihenfolge: calc → [[group, value, isDefault, priceComponents|null], …]
     * (acryl/aluverbund wie im Shop nach dem Import; VK null = nur EK, der VK ergibt sich aus der Kalkulation)
     *
     * @return array<string, list<array{0: string, 1: string, 2: bool, 3: list<array<string, mixed>>|null}>>
     */
    public static function assignmentDefinitions(): array
    {
        $area = static fn (?float $sale, ?float $purchase) => ['type' => 'per_area', 'purchase' => $purchase, 'sale' => $sale];
        $piece = static fn (?float $sale, ?float $purchase) => ['type' => 'per_piece', 'purchase' => $purchase, 'sale' => $sale];
        $order = static fn (float $sale) => ['type' => 'per_order', 'purchase' => 0.0, 'sale' => $sale];
        $hole = static fn (float $sale, float $purchase) => ['type' => 'per_hole', 'purchase' => $purchase, 'sale' => $sale];
        $datencheck = [
            ['datencheck', 'kein', false, null],
            ['datencheck', 'check', true, [$order(4.9)]],
            ['datencheck', 'offen', false, [$order(29.0)]],
        ];

        return [
            'aluverbund' => array_merge($datencheck, [
                ['lieferzeit', 'at-5', true, null],
                ['lieferzeit', 'at-4', false, [$area(4.0, null)]],
                ['lieferzeit', 'at-3', false, [$area(7.0, null)]],
                ['lieferzeit', 'at-2', false, [$area(11.0, null)]],
                ['farbigkeit', '4-0', true, []],
                ['farbigkeit', '4-4', false, [$area(10.2, 6.0)]],
                ['farbigkeit', '0-0', false, [$area(null, -4.0)]],
                ['farbigkeit', '4-0w-partiell', false, [$area(6.67, 5.0)]],
                ['veredelung', 'keine', true, []],
                ['veredelung', 'uv-1', false, [$area(7.5, 5.0)]],
                ['veredelung', 'uv-2', false, [$area(13.33, 10.0)]],
                ['veredelung', 'lam-1', false, [$area(22.88, 8.0)]],
                ['veredelung', 'ag-1', false, [$area(30.0, 15.0)]],
                ['schnitt', 'recht', true, [$piece(0.47, 0.35)]],
                ['schnitt', 'kontur', false, [$area(9.0, 3.0), $piece(null, 0.5)]],
                ['bohrung', 'nein', true, []],
                ['bohrung', 'ja', false, [$piece(null, 0.2)]],
                ['bohrung', 'ecken-4', false, [$hole(0.25, 0.08)]],
                ['bohrung', 'oben-2', false, [$hole(0.25, 0.08)]],
                ['bohrung', 'gleichmaessig', false, [$hole(0.25, 0.08)]],
                ['bohrung', 'kontur', false, [$hole(0.25, 0.08)]],
            ]),
            'acryl' => array_merge($datencheck, [
                ['lieferzeit', 'at-6', true, null],
                ['farbigkeit', '4-0', true, []],
                ['farbigkeit', '0-0', false, [$area(0.18, -4.0)]],
                ['farbigkeit', '4-0w-partiell', false, [$area(11.9, 6.0)]],
                ['farbigkeit', '4-0w-voll', false, [$area(13.0, 8.0)]],
                ['farbigkeit', '5-0-dn', false, [$area(20.0, 15.0)]],
                ['schnitt', 'recht', true, [$piece(0.4, 0.3)]],
                ['schnitt', 'kontur', false, [$area(6.67, 5.0), $piece(0.4, 0.3)]],
                ['bohrung', 'nein', true, []],
                ['bohrung', 'ja', false, [$piece(null, 0.2)]],
            ]),
            // Folienplott: Standardfarben ohne Aufpreis, Sonderfarbe 15 € je Position (der eingegebene Text ändert nichts)
            'folienplott' => [
                ['folienfarbe', 'weiss', true, []],
                ['folienfarbe', 'schwarz', false, []],
                ['folienfarbe', 'rot', false, []],
                ['folienfarbe', 'enzianblau', false, []],
                ['folienfarbe', 'sonderfarbe', false, [['type' => 'per_order', 'purchase' => 8.0, 'sale' => 15.0]]],
            ],
            'folie' => [
                ['lieferzeit', 'standard', true, []],
                ['lieferzeit', 'express', false, [['type' => 'percent', 'purchase' => 20.0, 'sale' => 30.0]]],
            ],
        ];
    }

    /**
     * Optionssets: technicalName → [de-Name, Gruppen]
     *
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function setDefinitions(): array
    {
        return [
            'aluverbund' => ['Aluverbundplatten', ['farbigkeit', 'veredelung', 'schnitt', 'bohrung', 'datencheck', 'lieferzeit']],
            'acryl' => ['Acrylglasplatten', ['farbigkeit', 'schnitt', 'bohrung', 'datencheck', 'lieferzeit']],
            'folienplott' => ['Folienplott', ['folienfarbe']],
        ];
    }

    /**
     * Kalkulationen (Felder wie die Entity).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function calculationDefinitions(): array
    {
        $common = [
            'active' => true,
            'unit' => 'area',
            'formatMode' => 'free',
            'widthMin' => 100,
            'widthMax' => 1500,
            'heightMin' => 100,
            'allowRotation' => true,
            'minArea' => null,
            'areaRounding' => null,
            'areaScope' => 'total',
            'maxMotifs' => null,
            'maxQuantity' => null,
            'optionSetId' => null,
            'motifMode' => 'multiply',
            'tierScope' => 'total',
            'bestPriceMode' => 'hint',
            'tierBasis' => 'none',
            'tiers' => null,
            'priceRounding' => null,
            'setupPricePurchase' => null,
            'setupPriceSale' => null,
            'quantitySteps' => [1, 2, 5, 10, 25, 50, 100],
            'saleRule' => 'margin',
            'saleRuleValue' => 25.0,
            'marginMin' => 20.0,
            'marginMax' => 30.0,
        ];

        return [
            'aluverbund' => [
                'id' => self::id('calculation.aluverbund'),
                'technicalName' => 'aluverbund',
                'name' => 'Aluverbundplatten',
                'heightMax' => 3000,
                'priceComponents' => null,
                'minimumPricePurchase' => 12.50,
                'minimumPriceSale' => 12.50,
                'tierBasis' => 'total_area',
                'optionSetId' => self::id('set.aluverbund'),
                'supplierId' => self::SUPPLIER_COMDATEK,
                'supplierCodes' => [['code' => '124', 'supplierId' => self::SUPPLIER_COMDATEK]],
                'materialIds' => [self::MATERIAL_ALU],
            ] + $common,
            'acryl' => [
                'id' => self::id('calculation.acryl'),
                'technicalName' => 'acryl',
                'name' => 'Acrylglasplatten',
                'heightMax' => 3000,
                'priceComponents' => null,
                'minimumPricePurchase' => 12.50,
                'minimumPriceSale' => 12.50,
                'tierBasis' => 'total_area',
                'optionSetId' => self::id('set.acryl'),
                'supplierId' => self::SUPPLIER_COMDATEK,
                'supplierCodes' => [['code' => '122', 'supplierId' => self::SUPPLIER_COMDATEK]],
                'materialIds' => [self::MATERIAL_ACRYL],
            ] + $common,
            'folie' => [
                'id' => self::id('calculation.folie'),
                'technicalName' => 'folie',
                'name' => 'Folie',
                'widthMin' => 10,
                'widthMax' => 1370,
                'heightMin' => 10,
                'heightMax' => 10000,
                'minArea' => 1.0,
                'areaRounding' => 0.1,
                'areaScope' => 'total',
                'priceComponents' => [['type' => 'per_piece', 'purchase' => 0.05, 'sale' => 0.10]],
                'minimumPricePurchase' => 6.0,
                'minimumPriceSale' => 8.0,
                'materialIds' => [self::MATERIAL_FOLIE],
            ] + $common,
            'folienplott' => [
                'id' => self::id('calculation.folienplott'),
                'technicalName' => 'folienplott',
                'name' => 'Folienplott',
                'widthMin' => 20,
                'widthMax' => 1200,
                'heightMin' => 20,
                'heightMax' => 5000,
                'priceComponents' => null,
                'minimumPricePurchase' => 5.0,
                'minimumPriceSale' => 10.0,
                'optionSetId' => self::id('set.folienplott'),
                'materialIds' => [self::MATERIAL_PLOTT],
            ] + $common,
        ];
    }

    /**
     * Materialien (Felder wie die Entity), mit Übersetzungen de/en.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function materialDefinitions(): array
    {
        return [
            self::MATERIAL_ALU => [
                'id' => self::MATERIAL_ALU,
                'technicalName' => 'alu-3mm',
                'code' => 'ALU3',
                'active' => true,
                'position' => 1,
                'pricePurchase' => 29.5,
                'priceSale' => 40.0,
                'minimumPricePurchase' => null,
                'minimumPriceSale' => null,
                'minArea' => null,
                'areaRounding' => null,
                'tierBasis' => 'total_area',
                'tiers' => ['sale' => ['basis' => 'total_area', 'steps' => [['from' => 0, 'price' => 53.0], ['from' => 1, 'price' => 40.0]]]],
                'priceComponents' => null,
                'optionSetId' => null,
                'widthMax' => null,
                'heightMax' => null,
                'sheetWidth' => 1500,
                'sheetHeight' => 3050,
                'rawFormats' => [['width' => 1500, 'length' => 3050]],
                'supplierCodes' => [['code' => 'P124/M29', 'supplierId' => self::SUPPLIER_COMDATEK]],
                'weightPerSqm' => null,
                'shippingClass' => 'plate',
                'pickupAllowed' => true,
                'translations' => [
                    'de' => ['name' => 'Aluverbund 3 mm', 'description' => 'Der Klassiker für Schilder innen und außen.', 'badges' => ['außen', 'Bestseller']],
                    'en' => ['name' => 'Aluminium composite 3 mm', 'description' => 'The classic for signs indoors and outdoors.', 'badges' => ['outdoor', 'Bestseller']],
                ],
            ],
            self::MATERIAL_ACRYL => [
                'id' => self::MATERIAL_ACRYL,
                'technicalName' => 'acryl-5mm',
                'code' => 'ACR5',
                'active' => true,
                'position' => 2,
                'pricePurchase' => 50.3,
                'priceSale' => 67.7,
                'minimumPricePurchase' => null,
                'minimumPriceSale' => null,
                'minArea' => null,
                'areaRounding' => null,
                'tierBasis' => 'total_area',
                'tiers' => [
                    'sale' => ['basis' => 'total_area', 'steps' => [['from' => 0, 'price' => 196.8], ['from' => 0.5, 'price' => 135.3], ['from' => 1, 'price' => 67.7]]],
                    'purchase' => ['basis' => 'total_area', 'steps' => [['from' => 0, 'price' => 50.3], ['from' => 10, 'price' => 45.3], ['from' => 25, 'price' => 40.3], ['from' => 50, 'price' => 35.3]]],
                ],
                'priceComponents' => null,
                'optionSetId' => null,
                'widthMax' => null,
                'heightMax' => null,
                'sheetWidth' => 1500,
                'sheetHeight' => 3050,
                'rawFormats' => [['width' => 1500, 'length' => 3050]],
                'supplierCodes' => [['code' => 'P122/M37', 'supplierId' => self::SUPPLIER_COMDATEK]],
                'weightPerSqm' => null,
                'shippingClass' => 'plate',
                'pickupAllowed' => true,
                'translations' => [
                    'de' => ['name' => 'Acrylglas 5 mm', 'description' => 'Beispielwerte – massiver Glaseffekt.', 'badges' => ['innen']],
                    'en' => ['name' => 'Acrylic glass 5 mm', 'description' => 'Sample values – solid glass effect.', 'badges' => ['indoor']],
                ],
            ],
            self::MATERIAL_FOLIE => [
                'id' => self::MATERIAL_FOLIE,
                'technicalName' => 'folie-a',
                'code' => 'FOLA',
                'active' => true,
                'position' => 1,
                'pricePurchase' => 8.5,
                'priceSale' => 12.0,
                'minimumPricePurchase' => null,
                'minimumPriceSale' => null,
                'minArea' => null,
                'areaRounding' => null,
                'tierBasis' => null,
                'tiers' => null,
                'priceComponents' => null,
                'optionSetId' => null,
                'widthMax' => null,
                'heightMax' => null,
                'sheetWidth' => 1370,
                'sheetHeight' => 50000,
                'weightPerSqm' => 0.12,
                'shippingClass' => 'roll',
                'pickupAllowed' => true,
                'translations' => [
                    'de' => ['name' => 'Folie A (matt, PVC-frei)', 'description' => 'Beispiel: Mindestfläche 1 m² je Position, darüber in 0,1-m²-Schritten.', 'badges' => ['innen', 'außen']],
                    'en' => ['name' => 'Film A (matt, PVC-free)', 'description' => 'Example: minimum area 1 m² per item, above in 0.1 m² steps.', 'badges' => ['indoor', 'outdoor']],
                ],
            ],
            self::MATERIAL_PLOTT => [
                'id' => self::MATERIAL_PLOTT,
                'technicalName' => 'oracal-751c',
                'code' => 'O751',
                'active' => true,
                'position' => 1,
                'pricePurchase' => 9.0,
                'priceSale' => 18.0,
                'minimumPricePurchase' => null,
                'minimumPriceSale' => null,
                'minArea' => null,
                'areaRounding' => null,
                'tierBasis' => null,
                'tiers' => null,
                'priceComponents' => null,
                'optionSetId' => null,
                'widthMax' => null,
                'heightMax' => null,
                'weightPerSqm' => 0.1,
                'shippingClass' => 'roll',
                'pickupAllowed' => true,
                'translations' => [
                    'de' => ['name' => 'Oracal 751C (Plottfolie)', 'description' => 'Beispiel: Farbfelder mit Suche, Sonderfarbe mit Farbnummer.', 'badges' => ['außen']],
                    'en' => ['name' => 'Oracal 751C (cut vinyl)', 'description' => 'Example: colour swatches with search, special colour with colour number.', 'badges' => ['outdoor']],
                ],
            ],
        ];
    }

    /**
     * Produktprofil (Felder wie die Entity).
     *
     * @return array<string, mixed>
     */
    public static function profileDefinition(string $productId = self::PRODUCT_ID): array
    {
        if ($productId === self::PRODUCT_PLOTT) {
            return [
                'id' => self::id('profile.folienplott'),
                'productId' => self::PRODUCT_PLOTT,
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
                'quantitySteps' => [1, 2, 5, 10, 25],
                'steps' => null,
                'defaults' => [
                    'materialId' => self::MATERIAL_PLOTT,
                    'format' => ['width' => 1000, 'height' => 500],
                    'motifs' => 1,
                    'perMotif' => 4,
                ],
                'materials' => [
                    ['id' => self::id('profile.material.folienplott'), 'calculationId' => self::id('calculation.folienplott'), 'materialId' => self::MATERIAL_PLOTT, 'position' => 1, 'surchargePercent' => null],
                ],
                'options' => [],
            ];
        }
        if ($productId === self::PRODUCT_FOLIE) {
            return [
                'id' => self::id('profile.folie'),
                'productId' => self::PRODUCT_FOLIE,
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
                'quantitySteps' => [1, 5, 10, 25, 50, 100, 250],
                'steps' => null,
                'defaults' => [
                    'materialId' => self::MATERIAL_FOLIE,
                    'format' => ['width' => 250, 'height' => 400],
                    'motifs' => 1,
                    'perMotif' => 5,
                ],
                'materials' => [
                    ['id' => self::id('profile.material.folie'), 'calculationId' => self::id('calculation.folie'), 'materialId' => self::MATERIAL_FOLIE, 'position' => 1, 'surchargePercent' => null],
                ],
                'options' => [],
            ];
        }

        return [
            'id' => self::id('profile.aluverbund'),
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
            'quantitySteps' => null,
            'steps' => null,
            'defaults' => [
                'materialId' => self::MATERIAL_ALU,
                'format' => ['width' => 600, 'height' => 400],
                'motifs' => 1,
                'perMotif' => 1,
            ],
            'materials' => [
                ['id' => self::id('profile.material.alu'), 'calculationId' => self::id('calculation.aluverbund'), 'materialId' => self::MATERIAL_ALU, 'position' => 1, 'surchargePercent' => null],
                ['id' => self::id('profile.material.acryl'), 'calculationId' => self::id('calculation.acryl'), 'materialId' => self::MATERIAL_ACRYL, 'position' => 2, 'surchargePercent' => null],
            ],
            'options' => [],
        ];
    }

    /**
     * Katalog in einer Sprache – genau das, was `CatalogLoader` aus der Datenbank liefert.
     *
     * @return array<string, mixed>
     */
    public static function catalog(string $language = 'de', string $productId = self::PRODUCT_ID): array
    {
        // Musterprodukt „Weiße Folie mit Druck“ (Modul Teilung) hat einen eigenen Katalog
        if ($productId === FolieMusterCatalog::PRODUCT_ID) {
            return FolieMusterCatalog::catalog($language);
        }
        $groups = [];
        $values = [];
        $definitions = self::valueDefinitions();
        foreach (self::sortimentValueDefinitions() as $group => $sortimentValues) {
            foreach ($sortimentValues as $valueName => [$valuePosition, $valueDe, $valueEn, $days, $printMargin]) {
                $definitions[$group][$valueName] = [$valuePosition, $valueDe, $valueEn, $days, null, $printMargin];
            }
        }
        foreach (self::groupDefinitions() as $name => [$position, $type, $displayType, $de, $en, $helpDe, $helpEn, $visibleWhen, $required]) {
            $groupId = self::id('group.' . $name);
            $groups[$groupId] = [
                'id' => $groupId,
                'technicalName' => $name,
                'name' => $language === 'en' ? $en : $de,
                'helpText' => $language === 'en' ? $helpEn : $helpDe,
                'type' => $type,
                'scope' => 'position',
                'displayType' => $displayType,
                'required' => $required,
                'position' => $position,
                'visibleWhen' => $visibleWhen,
                'showPriceHint' => true,
            ];
            foreach ($definitions[$name] ?? [] as $valueName => $definition) {
                [$valuePosition, $valueDe, $valueEn, $days, $availability] = $definition;
                $valueId = self::valueId($name, $valueName);
                $values[$valueId] = [
                    'id' => $valueId,
                    'optionGroupId' => $groupId,
                    'technicalName' => $valueName,
                    'name' => $language === 'en' ? $valueEn : $valueDe,
                    'description' => null,
                    'badges' => null,
                    'mediaUrl' => null,
                    'position' => $valuePosition,
                    'widthAdd' => 0,
                    'heightAdd' => 0,
                    'widthFactor' => 1.0,
                    'heightFactor' => 1.0,
                    'deliveryDays' => $days,
                    'width' => null,
                    'height' => null,
                    'optionSetId' => null,
                    'exclusions' => null,
                    'availability' => $availability,
                    'printMargin' => $definition[5] ?? null,
                ] + (isset($definition[6]) ? ['holePattern' => $definition[6][0], 'holeCount' => $definition[6][1]] : [])
                    + (isset(self::MIN_FORMATS[$name][$valueName]) ? ['minFormat' => self::MIN_FORMATS[$name][$valueName]] : [])
                    + self::swatch($name, $valueName, $language);
            }
        }

        $sets = [];
        foreach (self::setDefinitions() as $name => [$label, $groupNames]) {
            $setId = self::id('set.' . $name);
            $sets[$setId] = [
                'id' => $setId,
                'technicalName' => $name,
                'name' => $label,
                'groups' => array_map(static fn (string $group, int $i) => [
                    'id' => self::id('set.' . $name . '.' . $group),
                    'optionGroupId' => self::id('group.' . $group),
                    'position' => $i + 1,
                    'required' => null,
                ], $groupNames, array_keys($groupNames)),
            ];
        }

        $calculations = [];
        foreach (self::calculationDefinitions() as $name => $calculation) {
            $optionValues = [];
            $position = 0;
            foreach (self::assignmentDefinitions()[$name] as [$group, $valueName, $isDefault, $components]) {
                $optionValues[] = [
                    'id' => self::id('assignment.' . $name . '.' . $group . '.' . $valueName),
                    'optionValueId' => self::valueId($group, $valueName),
                    'materialId' => null,
                    'active' => true,
                    'isDefault' => $isDefault,
                    'position' => ++$position,
                    'priceComponents' => $components,
                    'tiers' => null,
                    'conditions' => null,
                ];
            }
            $calculation['optionValues'] = $optionValues;
            $calculation['priceTables'] = [];
            $calculations[$calculation['id']] = $calculation;
        }

        $materials = [];
        foreach (self::materialDefinitions() as $id => $material) {
            $translation = $material['translations'][$language] ?? $material['translations']['de'];
            unset($material['translations']);
            $materials[$id] = $material + $translation + ['mediaUrl' => null, 'supplierId' => null];
        }

        return [
            'product' => ['id' => $productId, 'name' => self::PRODUCTS[$productId][1] ?? ''],
            'profile' => self::profileDefinition($productId),
            'calculations' => $calculations,
            'materials' => $materials,
            'groups' => $groups,
            'values' => $values,
            'sets' => $sets,
            'customerGroupRules' => [],
            'customerGroupTiers' => self::customerGroupTierDefinitions(),
            'logisticsRules' => self::logisticsRuleDefinitions(),
        ];
    }

    /**
     * VK-Staffeln der Kundengruppe Gewerbe (Sortiment-Import, vorläufig: Option b je Kundengruppe).
     *
     * @return list<array<string, mixed>>
     */
    public static function customerGroupTierDefinitions(): array
    {
        return [
            [
                'id' => self::id('customer-group-tier.gewerbe.alu-3mm'),
                'customerGroupId' => self::CUSTOMER_GROUP_GEWERBE,
                'materialId' => self::MATERIAL_ALU,
                'calculationId' => null,
                'priceSale' => 46.0,
                'tiers' => ['basis' => 'total_area', 'steps' => [['from' => 0, 'price' => 56.0], ['from' => 1, 'price' => 46.0]]],
            ],
            [
                'id' => self::id('customer-group-tier.gewerbe.acryl-5mm'),
                'customerGroupId' => self::CUSTOMER_GROUP_GEWERBE,
                'materialId' => self::MATERIAL_ACRYL,
                'calculationId' => null,
                'priceSale' => 110.7,
                'tiers' => ['basis' => 'total_area', 'steps' => [['from' => 0, 'price' => 246.0], ['from' => 0.5, 'price' => 184.5], ['from' => 1, 'price' => 110.7]]],
            ],
        ];
    }

    /**
     * Logistikanteil (KONZEPT 3d), Werte aus LOGISTIKPAUSCHALE 3.3 b): Acryl 1.200–2.449 mm Sperrgut 17,77 €/m²,
     * gleitend über die längste Seite 1.000 → 1.400 mm. Kleine Formate (alle bisherigen Beispielfälle) bleiben unverändert.
     *
     * @return list<array<string, mixed>>
     */
    public static function logisticsRuleDefinitions(): array
    {
        return [
            [
                'id' => self::id('logistics.acryl.bulky'),
                'calculationId' => null,
                'materialId' => self::MATERIAL_ACRYL,
                'optionValueId' => null,
                'costType' => 'bulky',
                'form' => 'per_sqm',
                'value' => 17.77,
                'rampFrom' => 1000,
                'rampTo' => 1400,
                'thresholdBasis' => null,
                'thresholdFrom' => null,
                'thresholdTo' => null,
                'minimumAmount' => null,
                'minimumScope' => null,
                'validFrom' => null,
                'active' => true,
                'note' => 'Demo: Comdatek Sperrgut Acryl ab 1.200 mm (Auswertung 03–10/2026)',
            ],
        ];
    }
}
