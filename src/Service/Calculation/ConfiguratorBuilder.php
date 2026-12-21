<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

use Lohndruckerei\Mensura\Service\Panelization\Panelizer;

/**
 * Baut die Antwort „Konfigurator-Daten eines Produkts“ (docs/contract/schema/configurator.schema.json)
 * aus dem Katalog – ohne Einkaufspreise. `priceHint` ist nur Anzeige; rechnen tut ausschließlich die Engine.
 */
final class ConfiguratorBuilder
{
    public function __construct(private readonly PriceEngine $engine = new PriceEngine())
    {
    }

    /** @return array<string, mixed> */
    public function build(Catalog $catalog, CalculationContext $context): array
    {
        $messages = new Messages($context->language);
        $profile = $catalog->profile();
        $entries = $catalog->profileMaterials();

        // Je Material: erreichbare Sets und Gruppen (Start-Set → Material-Set → Folge-Sets aller wählbaren Werte)
        $reachable = [];
        $allSets = [];
        foreach ($entries as $entry) {
            [$sets, $groups] = $this->reachable($catalog, $entry['calculationId'], $entry['materialId']);
            $reachable[$entry['materialId']] = $groups;
            foreach ($sets as $setId) {
                $allSets[$setId] = true;
            }
        }

        $materials = [];
        // startSet nur zur Kompatibilität: gesetzt, wenn alle Materialien dieselbe Kalkulation haben, sonst null.
        // Je Material gilt materials[].calculation.optionSet (Start-Set seiner Kalkulation), dann materials[].optionSet.
        $calculationIds = array_values(array_unique(array_map(static fn (array $entry) => $entry['calculationId'], $entries)));
        $startSet = null;
        if (\count($calculationIds) === 1) {
            $only = $catalog->calculation($calculationIds[0]) ?? [];
            $startSet = isset($only['optionSetId']) ? ($catalog->optionSet($only['optionSetId'])['technicalName'] ?? null) : null;
        }
        foreach ($entries as $entry) {
            $material = $catalog->material($entry['materialId']) ?? [];
            $calculation = $catalog->calculation($entry['calculationId']) ?? [];
            $limits = $this->engine->limits($catalog, $calculation, $material);
            $surcharge = 1 + $catalog->customerGroupRule($entry['calculationId'], $context->customerGroupId)['surchargePercent'] / 100;
            $setId = $material['optionSetId'] ?? $calculation['optionSetId'] ?? null;
            $materialDefaults = $this->cheapestDefaults($catalog, $entry, $reachable[$entry['materialId']] ?? []);
            $materials[] = [
                'id' => $entry['materialId'],
                'technicalName' => (string) $material['technicalName'],
                'name' => (string) ($material['name'] ?? $material['technicalName']),
                'description' => $material['description'] ?? null,
                'image' => $material['mediaUrl'] ?? null,
                'badges' => array_values($material['badges'] ?? []),
                'calculation' => [
                    'technicalName' => (string) $calculation['technicalName'],
                    'name' => (string) $calculation['name'],
                    'motifMode' => (string) ($calculation['motifMode'] ?? 'multiply'),
                    'optionSet' => isset($calculation['optionSetId']) ? ($catalog->optionSet($calculation['optionSetId'])['technicalName'] ?? null) : null,
                ],
                'optionSet' => (string) ($catalog->optionSet($setId)['technicalName'] ?? ''),
                // eigene Darstellung des Materials (null = Produktprofil bzw. Plugin-Einstellung)
                'layout' => Layout::orNull($material['layout'] ?? null),
                'fromPricePerSqm' => $this->fromPricePerSqm($catalog, $calculation, $material, $entry, $surcharge, $context),
                'limits' => $limits,
            ];
            if ($materialDefaults !== []) {
                $materials[array_key_last($materials)]['defaults'] = $materialDefaults;
            }
            // Modul Teilung: Rohformate (Rolle: length null), Teilung erlaubt, Standard-Überlappung – nur wenn gepflegt
            $rawFormats = Panelizer::rawFormats($material['rawFormats'] ?? null);
            if ($rawFormats !== []) {
                $materials[array_key_last($materials)]['panelization'] = [
                    'allowed' => (bool) ($material['panelization'] ?? false),
                    'rawFormats' => $rawFormats,
                    'overlap' => max(0, (int) ($material['panelOverlap'] ?? 0)),
                ];
            }
        }

        $groups = [];
        foreach ($catalog->groups() as $groupId => $group) {
            $type = (string) ($group['type'] ?? 'standard');
            // Materialien, bei denen die Gruppe vorkommt
            $withGroup = [];
            foreach ($entries as $entry) {
                $rule = $catalog->profileRule($groupId, $entry['materialId']);
                $allowed = $this->engine->allowedValues($catalog, $entry['calculationId'], $entry['materialId'], $groupId, $rule);
                $present = PriceEngine::isChoiceGroup($group) ? isset($reachable[$entry['materialId']][$groupId]) : $allowed !== [];
                if ($present && $allowed !== []) {
                    $withGroup[$entry['materialId']] = ['entry' => $entry, 'allowed' => $allowed];
                }
            }
            if ($withGroup === []) {
                continue;
            }

            $values = [];
            foreach ($catalog->valueIdsOfGroup($groupId) as $valueId) {
                $availableFor = [];
                $hintSource = null;
                foreach ($withGroup as $materialId => $info) {
                    if (\in_array($valueId, $info['allowed'], true)) {
                        $availableFor[] = (string) ($catalog->material($materialId)['technicalName'] ?? $materialId);
                        $hintSource ??= $info['entry'];
                    }
                }
                if ($hintSource === null) {
                    continue;
                }
                $value = $catalog->value($valueId) ?? [];
                $assignment = $catalog->assignment($hintSource['calculationId'], $valueId, $hintSource['materialId']);
                $surcharge = 1 + $catalog->customerGroupRule($hintSource['calculationId'], $context->customerGroupId)['surchargePercent'] / 100;
                // Format-Werte mit id: das Frontend sendet sie als format.formatValueId (configurator.schema.json)
                $out = ($type === 'format' ? ['id' => $valueId] : []) + [
                    'technicalName' => (string) $value['technicalName'],
                    'name' => (string) ($value['name'] ?? $value['technicalName']),
                ];
                if (!empty($value['description'])) {
                    $out['description'] = $value['description'];
                }
                if (!empty($value['mediaUrl'])) {
                    $out['image'] = $value['mediaUrl'];
                }
                if (!empty($value['badges'])) {
                    $out['badges'] = array_values($value['badges']);
                }
                // Logistikanteil der Option steckt unsichtbar im Aufpreis (KONZEPT 3d.4 Nr. 2, nur der lineare Teil)
                $optionRules = array_values(array_filter(
                    Logistics::effectiveRules($catalog, $hintSource['calculationId'], $hintSource['materialId'], [$valueId], $context->now),
                    static fn (array $rule) => ($rule['optionValueId'] ?? null) === $valueId,
                ));
                $components = array_merge(\is_array($assignment['priceComponents'] ?? null) ? $assignment['priceComponents'] : [], Logistics::linearComponents($optionRules));
                $out['priceHint'] = $this->priceHint($components, $surcharge, $messages);
                if ($type === 'format') {
                    $out['width'] = isset($value['width']) ? (int) $value['width'] : null;
                    $out['height'] = isset($value['height']) ? (int) $value['height'] : null;
                }
                if ($type === 'delivery') {
                    $out['deliveryDays'] = isset($value['deliveryDays']) ? (int) $value['deliveryDays'] : null;
                }
                if ($type === 'holes' && Holes::isPattern($value['holePattern'] ?? null)) {
                    // Bohrbild und feste Anzahl je Stück; alte Werte ohne Bohrbild (bohrung: ja) bleiben ohne
                    $out['holePattern'] = $value['holePattern'];
                    $out['holeCount'] = isset($value['holeCount']) ? (int) $value['holeCount'] : null;
                }
                if (!empty($value['optionSetId'])) {
                    $out['optionSet'] = $catalog->optionSet($value['optionSetId'])['technicalName'] ?? null;
                }
                // Mindestformat (Vertrag minFormat): Zuordnung des Hinweis-Materials vor Optionswert, wie der Aufpreis-Hinweis
                $minFormat = MinFormat::effective($assignment, $value);
                if ($minFormat !== null) {
                    $out['minFormat'] = $minFormat;
                }
                if (\in_array($value['panelMode'] ?? null, ['auto', 'custom', 'individual'], true)) {
                    $out['panelMode'] = $value['panelMode'];
                }
                // Farbfelder (Vertrag swatches): Farbe und Hersteller-Nummer, nur wenn gepflegt
                if (\is_string($value['color'] ?? null) && OptionInput::colorViolation($value['color']) === null) {
                    $out['color'] = strtolower($value['color']);
                }
                if (\is_string($value['colorCode'] ?? null) && trim($value['colorCode']) !== '') {
                    $out['code'] = trim($value['colorCode']);
                }
                // Freie Eingabe (Vertrag input): nur Gruppen vom Typ standard
                if ($type === 'standard' && ($input = OptionInput::configurator($value)) !== null) {
                    $out['input'] = $input;
                }
                if (\count($availableFor) < \count($withGroup)) {
                    $out['availableForMaterials'] = $availableFor;
                }
                $values[] = $out;
            }

            $generalRule = $catalog->profileRule($groupId, null);
            $groupOut = [
                'technicalName' => (string) $group['technicalName'],
                'name' => (string) ($group['name'] ?? $group['technicalName']),
                'helpText' => $group['helpText'] ?? null,
                'type' => $type,
                'scope' => (string) ($group['scope'] ?? 'position'),
                'displayType' => (string) ($group['displayType'] ?? 'select'),
                'required' => (bool) ($group['required'] ?? true),
                'mode' => (string) ($generalRule['mode'] ?? 'inherit'),
                'values' => $values,
            ];
            if ($type === 'holes') {
                // Einstellungen für das erste Material, bei dem die Gruppe vorkommt (Gruppe ⊕ Kalkulation ⊕ Material)
                $holesEntry = reset($withGroup)['entry'];
                $groupOut['holes'] = Holes::settings(
                    $group['holeSettings'] ?? null,
                    $catalog->calculation($holesEntry['calculationId'])['holeSettings'] ?? null,
                    $catalog->material($holesEntry['materialId'])['holeSettings'] ?? null,
                    $context->language,
                );
            }
            // Aufpreise dieser Gruppe ausblenden (Fokus auf den Gesamtpreis); fehlt = anzeigen
            if (($group['showPriceHint'] ?? true) === false) {
                $groupOut['showPriceHint'] = false;
            }
            // nur bei Übergröße sichtbar (Teilung); calculate meldet in activeGroups, ob sie gerade gilt
            if (($group['visibleWhen'] ?? null) === 'oversize') {
                $groupOut['visibleWhen'] = 'oversize';
            }
            // keine Vorauswahl (für das erste Material, bei dem die Gruppe vorkommt); fehlt = vorauswählen
            $first = reset($withGroup)['entry'];
            if (!$this->engine->preselects($catalog, $first['calculationId'], $groupId, $first['materialId'])) {
                $groupOut['preselect'] = false;
            }
            $groups[] = $groupOut;
        }

        $sets = [];
        foreach (array_keys($allSets) as $setId) {
            $set = $catalog->optionSet($setId);
            if ($set === null) {
                continue;
            }
            $sets[$set['technicalName']] = array_values(array_filter(array_map(
                static fn (string $groupId) => $catalog->group($groupId)['technicalName'] ?? null,
                $catalog->setGroupIds($setId),
            )));
        }

        // Vorbelegung: Profil-Vorgaben, durch die Engine geprüft und vervollständigt
        $defaults = \is_array($profile['defaults'] ?? null) ? $profile['defaults'] : [];
        $defaults['productId'] = $catalog->productId();
        // Format nicht als Eingabe übergeben: so gilt die Startformat-Regel der Engine (Profil, Kalkulation, 500 × 500,
        // auf die Grenzen des Startmaterials beschränkt)
        unset($defaults['format']);
        $normalized = $this->engine->normalize($defaults, $catalog, $messages, $context);

        // Darstellung ohne Material (profileLayout): Produktprofil vor Plugin-Einstellung – gilt beim Materialwechsel für
        // Materialien ohne eigenes layout. Beim Start: Startmaterial davor (Kundenwahl entscheidet der Shop)
        $profileLayout = Layout::orNull($profile['layout'] ?? null)
            ?? Layout::orNull($context->storefrontLayout)
            ?? Layout::COMPACT;
        $layout = Layout::orNull(($catalog->material((string) $normalized->materialId) ?? [])['layout'] ?? null) ?? $profileLayout;
        $steps = \is_array($profile['steps'] ?? null) && $profile['steps'] !== [] ? array_values($profile['steps']) : [
            ['key' => 'material', 'label' => $messages->text('step.material')],
            ['key' => 'format', 'label' => $messages->text('step.format')],
            ['key' => 'options', 'label' => $messages->text('step.options')],
            ['key' => 'quantity', 'label' => $messages->text('step.quantity')],
        ];
        $quantitySteps = $profile['quantitySteps'] ?? null;
        if (!\is_array($quantitySteps) || $quantitySteps === []) {
            $firstCalculation = $entries !== [] ? $catalog->calculation($entries[0]['calculationId']) : null;
            $quantitySteps = $firstCalculation['quantitySteps'] ?? [1, 2, 5, 10, 25, 50, 100];
        }

        return [
            'apiVersion' => 1,
            'productId' => $catalog->productId(),
            'layout' => $layout,
            'profileLayout' => $profileLayout,
            'allowLayoutSwitch' => $context->allowLayoutSwitch,
            'steps' => $steps,
            'materials' => $materials,
            'groups' => $groups,
            'sets' => (object) $sets,
            'startSet' => $startSet,
            // ohne calculationId (PT-1): die gilt je Material und kommt mit jeder Berechnung
            'defaults' => array_diff_key($normalized->toArray($catalog), ['calculationId' => true]),
            'quantitySteps' => array_values(array_map('intval', $quantitySteps)),
            'orderCutoff' => $context->orderCutoff,
            'display' => self::display($profile, $context),
            // Testbetrieb der Darstellungen (Plugin-Einstellung layoutTestShare, 0 = kein Test)
            'layoutTest' => ['share' => max(0, min(100, $context->layoutTestShare))],
        ];
    }

    /**
     * Anzeige-Schalter: Plugin-Einstellung, je Schalter vom Produktprofil überschreibbar.
     *
     * @param array<string, mixed> $profile
     *
     * @return array<string, bool>
     */
    public static function display(array $profile, CalculationContext $context): array
    {
        $display = [];
        $override = \is_array($profile['display'] ?? null) ? $profile['display'] : [];
        foreach (CalculationContext::DISPLAY_DEFAULTS as $key => $default) {
            $value = $override[$key] ?? $context->display[$key] ?? $default;
            $display[$key] = (bool) $value;
        }

        return $display;
    }

    /**
     * Vorbelegung eines Materials (materials[].defaults), z. B. für die Preise je Kachel beim Materialwechsel (Alternatives).
     *
     * @param array{materialId: string, calculationId: string} $entry Eintrag aus Catalog::profileMaterials()
     *
     * @return array<string, string> Gruppe (technischer Name) → Wert (technischer Name)
     */
    public function materialDefaults(Catalog $catalog, array $entry): array
    {
        return $this->cheapestDefaults($catalog, $entry, $this->reachable($catalog, $entry['calculationId'], $entry['materialId'])[1]);
    }

    /**
     * @return array{0: list<string>, 1: array<string, true>} besuchte Sets, erreichbare Standard-Gruppen
     */
    private function reachable(Catalog $catalog, string $calculationId, string $materialId): array
    {
        $calculation = $catalog->calculation($calculationId) ?? [];
        $material = $catalog->material($materialId) ?? [];
        $queue = array_values(array_filter([$calculation['optionSetId'] ?? null, $material['optionSetId'] ?? null]));
        $visited = [];
        $groups = [];
        for ($i = 0; $i < \count($queue) && $i < 50; ++$i) {
            $setId = $queue[$i];
            if (isset($visited[$setId])) {
                continue;
            }
            $visited[$setId] = true;
            foreach ($catalog->setGroupIds($setId) as $groupId) {
                $group = $catalog->group($groupId);
                if ($group === null || !PriceEngine::isChoiceGroup($group)) {
                    continue;
                }
                $groups[$groupId] = true;
                $rule = $catalog->profileRule($groupId, $materialId);
                foreach ($this->engine->allowedValues($catalog, $calculationId, $materialId, $groupId, $rule) as $valueId) {
                    $follow = $catalog->value($valueId)['optionSetId'] ?? null;
                    if ($follow !== null) {
                        $queue[] = $follow;
                    }
                }
            }
        }

        return [array_keys($visited), $groups];
    }

    /**
     * Vorbelegung je Material (Vertrag materials[].defaults, Regel des Benutzers 08.11.2026: „immer den günstigsten
     * Fall vorauswählen“): je erreichbarer Gruppe mit Vorauswahl der günstigste erlaubte Wert. Abschläge (z. B. 0/0
     * unbedruckt) werden nie vorausgewählt; bei gleichem Aufpreis gewinnt der Standardwert der Kalkulation, dann die
     * Reihenfolge. Feste/ausgeblendete Gruppen: ihr Wert. Gruppen ohne Vorauswahl fehlen.
     * Gruppen mit `preselectStandard` (G-2, Benutzer 21.12.2026, z. B. Daten-Check): der Standardwert (Profilregel →
     * Standard der Kalkulation → Reihenfolge) statt des günstigsten.
     * Aufpreis zum Vergleich: VK-Preisanteile des Werts für ein Stück mit 1 m² (Umfang 4 m) bei diesem Material.
     *
     * @param array<string, true> $groupIds
     *
     * @return array<string, string> Gruppe (technischer Name) → Wert (technischer Name)
     */
    private function cheapestDefaults(Catalog $catalog, array $entry, array $groupIds): array
    {
        $calculationId = $entry['calculationId'];
        $materialId = $entry['materialId'];
        $materialPrice = (float) ($catalog->material($materialId)['priceSale'] ?? 0);
        $defaults = [];
        foreach (array_keys($groupIds) as $groupId) {
            $group = $catalog->group($groupId);
            if ($group === null || !$this->engine->preselects($catalog, $calculationId, $groupId, $materialId)) {
                continue;
            }
            $rule = $catalog->profileRule($groupId, $materialId);
            $allowed = $this->engine->allowedValues($catalog, $calculationId, $materialId, $groupId, $rule);
            if ($allowed === []) {
                continue;
            }
            $best = null;
            $bestCost = null;
            foreach ($allowed as $valueId) {
                $assignment = $catalog->assignment($calculationId, $valueId, $materialId) ?? [];
                $cost = $this->referenceCost($assignment['priceComponents'] ?? [], $materialPrice);
                if ($cost < -1e-9) {
                    continue;
                }
                $better = $bestCost === null || $cost < $bestCost - 1e-9
                    || (abs($cost - $bestCost) <= 1e-9 && ($assignment['isDefault'] ?? false) && !(($catalog->assignment($calculationId, $best, $materialId) ?? [])['isDefault'] ?? false));
                if ($better) {
                    $best = $valueId;
                    $bestCost = $cost;
                }
            }
            if (\in_array($rule['mode'] ?? 'inherit', ['fixed', 'hidden'], true)) {
                $best = $allowed[0];
            } elseif (($group['preselectStandard'] ?? false) === true) {
                $best = $this->standardValue($catalog, $calculationId, $materialId, $allowed, $rule);
            }
            if ($best !== null) {
                $defaults[(string) $group['technicalName']] = (string) ($catalog->value($best)['technicalName'] ?? $best);
            }
        }

        return $defaults;
    }

    /**
     * Standardwert einer Gruppe wie bei der Startkonfiguration: Profilregel → isDefault der Zuordnung → Reihenfolge.
     *
     * @param list<string>              $allowed
     * @param array<string, mixed>|null $rule
     */
    private function standardValue(Catalog $catalog, string $calculationId, string $materialId, array $allowed, ?array $rule): string
    {
        $ruleDefault = $rule['defaultValueId'] ?? null;
        if ($ruleDefault !== null && \in_array($ruleDefault, $allowed, true)) {
            return $ruleDefault;
        }
        foreach ($allowed as $valueId) {
            if ((($catalog->assignment($calculationId, $valueId, $materialId) ?? [])['isDefault'] ?? false) === true) {
                return $valueId;
            }
        }

        return $allowed[0];
    }

    /** Aufpreis der VK-Preisanteile für ein Stück mit 1 m² Fläche und 4 m Umfang. */
    private function referenceCost(mixed $components, float $materialPrice): float
    {
        $cost = 0.0;
        foreach (\is_array($components) ? $components : [] as $component) {
            $amount = \is_array($component) && is_numeric($component['sale'] ?? null) ? (float) $component['sale'] : null;
            if ($amount === null) {
                continue;
            }
            $cost += match ($component['type'] ?? '') {
                'per_area', 'per_area_net', 'per_piece', 'per_motif', 'per_order' => $amount,
                'per_perimeter' => 4 * $amount,
                'per_hole' => 4 * $amount,
                'percent' => $materialPrice * $amount / 100,
                'factor' => $materialPrice * ($amount - 1),
                'base_area' => $amount - $materialPrice,
                default => 0.0,
            };
        }

        return $cost;
    }

    /**
     * „ab“-Preis je m² für Material-Kacheln – so, wie die Engine den Satz je m² rechnet, ohne gewählte Optionen:
     * (Materialpreis + Preisanteile je m² aus Kalkulation, Material und Produktprofil)
     * × (1 + Aufschlag Produktprofil % + Aufschlag Profil-Material %) × (1 + Kundengruppen-Aufschlag %).
     * Nur bei Mengeneinheit Fläche; Staffeln und Mindestpreis bleiben außen vor (es ist ein „ab“-Preis).
     * Hat die Kundengruppe eine eigene VK-Staffel am Material mit VK je Einheit (KONZEPT 2c), ersetzt dieser den
     * Materialpreis und bekommt – wie in der Engine – den Kundengruppen-Aufschlag nicht noch einmal; er fällt nicht unter
     * die Untergrenze EK ÷ (1 − Mindestmarge) des Grund-EK (KONZEPT 3.5a).
     * Dazu der lineare Logistikanteil je m² von Kalkulation und Material (KONZEPT 3d.4 Nr. 2), wie in der Engine
     * nach dem Profil-Aufschlag und vor dem Kundengruppen-Aufschlag; Rampen u. Ä. wirken erst bei großen Formaten.
     *
     * @param array<string, mixed>                       $calculation
     * @param array<string, mixed>                       $material
     * @param array{surchargePercent: float, ...}        $entry
     */
    private function fromPricePerSqm(Catalog $catalog, array $calculation, array $material, array $entry, float $customerGroupFactor, CalculationContext $context): ?float
    {
        $groupPrice = $catalog->customerGroupTier('material', $entry['materialId'] ?? null, $context->customerGroupId)['priceSale'] ?? null;
        if (($calculation['unit'] ?? 'area') !== 'area' || (!isset($material['priceSale']) && $groupPrice === null)) {
            return null;
        }
        if ($groupPrice !== null && $context->minMarginFloorActive) {
            // Untergrenze wie in der Engine (KONZEPT 3.5a Punkt 4, nur wenn eingeschaltet): Gruppensatz nie unter EK ÷ (1 − Mindestmarge)
            $floor = MarginGuard::floor(
                is_numeric($material['pricePurchase'] ?? null) ? (float) $material['pricePurchase'] : null,
                MarginGuard::thresholds($calculation, $context)['minMargin'],
            );
            $groupPrice = $floor !== null ? max($groupPrice, $floor) : $groupPrice;
        }
        $rate = $groupPrice !== null && $customerGroupFactor > 0 ? $groupPrice / $customerGroupFactor : (float) $material['priceSale'];
        $profile = $catalog->profile();
        $perArea = 0.0;
        foreach ([$calculation['priceComponents'] ?? null, $material['priceComponents'] ?? null, $profile['priceComponents'] ?? null] as $components) {
            foreach (\is_array($components) ? $components : [] as $component) {
                if (\is_array($component) && ($component['type'] ?? null) === 'per_area' && is_numeric($component['sale'] ?? null)) {
                    $perArea += (float) $component['sale'];
                }
            }
        }
        $profileFactor = 1 + ((float) ($profile['surchargePercent'] ?? 0) + (float) ($entry['surchargePercent'] ?? 0)) / 100;
        $logisticsPerArea = 0.0;
        $rules = Logistics::effectiveRules($catalog, (string) $entry['calculationId'], (string) $entry['materialId'], [], $context->now);
        foreach (Logistics::linearComponents($rules) as $component) {
            if ($component['type'] === 'per_area') {
                $logisticsPerArea += $component['sale'];
            }
        }

        return round((($rate + $perArea) * $profileFactor + $logisticsPerArea) * $customerGroupFactor, 2);
    }

    /**
     * Anzeige-Text aus den VK-Preisanteilen, z. B. „+ 9,00 €/m²“, „− 8,00 €/m²“, „+ 30 %“.
     *
     * @param mixed $components
     */
    public function priceHint(mixed $components, float $surcharge, Messages $messages): string
    {
        // gleichartige additive Anteile zusammenfassen (ein Wert je Einheit), damit z. B. ein eingerechneter
        // Logistikanteil nicht als eigener Teil erkennbar ist (KONZEPT 3d.4)
        $merged = [];
        foreach (\is_array($components) ? $components : [] as $component) {
            if (!\is_array($component) || !is_numeric($component['sale'] ?? null)) {
                continue;
            }
            $type = (string) ($component['type'] ?? '');
            if (\in_array($type, ['per_area', 'per_piece', 'per_motif', 'per_perimeter', 'per_order', 'per_hole'], true)) {
                if (isset($merged[$type])) {
                    $merged[$type]['sale'] += (float) $component['sale'];
                    continue;
                }
                $merged[$type] = ['type' => $type, 'sale' => (float) $component['sale']];
                continue;
            }
            $merged[] = $component;
        }

        $parts = [];
        foreach ($merged as $component) {
            if (!\is_array($component) || !is_numeric($component['sale'] ?? null)) {
                continue;
            }
            $amount = (float) $component['sale'];
            $type = (string) ($component['type'] ?? '');
            if (abs($amount) < 1e-9 && $type !== 'base_area') {
                continue;
            }
            $sign = $amount < 0 ? '− ' : '+ ';
            $money = $messages->money(abs($amount) * $surcharge);
            $parts[] = match ($type) {
                'per_area', 'per_area_net' => $sign . $money . '/m²',
                'per_piece' => $sign . $money . '/' . $messages->text('unit.piece'),
                'per_motif' => $sign . $money . '/' . $messages->text('unit.motif'),
                'per_perimeter' => $sign . $money . '/' . $messages->text('unit.perimeter'),
                'per_hole' => $sign . $money . '/' . $messages->text('unit.hole'),
                'per_order' => $sign . $money,
                'percent' => $sign . $messages->plain(abs($amount)) . ' %',
                'factor' => '× ' . $messages->plain($amount),
                'base_area' => $messages->money($amount * $surcharge) . '/m²',
                default => null,
            };
        }
        $parts = array_values(array_filter($parts));

        return $parts === [] ? $messages->text('hint.none') : implode(' ', $parts);
    }
}
