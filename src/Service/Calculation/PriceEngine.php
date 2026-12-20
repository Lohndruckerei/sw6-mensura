<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

use Lohndruckerei\Mensura\Service\Panelization\Panelizer;
use Lohndruckerei\Mensura\Service\Repeat\RepeatOf;

/**
 * Preis-Engine (docs/KONZEPT.md Abschnitt 4), reines PHP ohne DAL.
 *
 * Ablauf: normalize() prüft die Konfiguration gegen Produktprofil, Kalkulation, Optionssets und Bedingungen,
 * ersetzt ungültige Werte (Hinweis) und meldet Formatfehler (Fehler mit `fix`). price() rechnet die Standardformel
 * für eine Seite (`sale` = VK, `purchase` = EK). calculate() verbindet beides zur Store-API-Antwort und zum
 * Rechenweg für den Bestell-Schnappschuss (mit EK, nie in die Store-API).
 *
 *   B, H          = Endformat + Formatzugaben der Optionen (mm)
 *   Fläche        = abgerechnete Fläche je Stück: max(Mindestfläche, aufrunden(B × H / 1e6 × Menge, Flächenrundung)) / Menge
 *                   (areaScope `total`, Standard; bei `piece` Mindestfläche/Rundung je Stück, siehe billedArea())
 *   Umfang        = 2 × (B + H) / 1000
 *   Satz/m²       = (Materialpreis[Staffel] bzw. base_area + Σ per_area) × Π factor
 *   Stückpreis    = Satz/m² × Fläche (bzw. Preistabelle) + Σ per_piece + Umfang × Σ per_perimeter + Bohrungen/Stk × Σ per_hole (je Motiv: total / Stück)
 *   Zwischensumme = Stückpreis × Menge + Motive × Σ per_motif + Einrichtepauschale + Σ per_order
 *                   × (1 − Staffelrabatt) × (1 + Σ percent) × (1 + Aufschlag Produktprofil)    [Aufschlag nur VK]
 *   Logistik      = Σ Logistikanteile der wirksamen Regeln (KONZEPT 3d, nur VK, unsichtbar)
 *   Pauschalen    = Σ per_order × dieselben Faktoren (Staffelrabatt, percent, Profil-Aufschlag)
 *   Gesamt        = (max(Mindestpreis, Zwischensumme + Logistik − Pauschalen) + Pauschalen) × (1 + Kundengruppen-Aufschlag)
 *                   → gerundet  [Kundengruppe nur VK; Pauschalen nach dem Mindestpreis nur VK, EK wie bisher darin]
 *   Mindestpreis  = VK: Regel der Kundengruppe (schon Gruppenpreis), sonst Material bzw. Kalkulation; mindestens Profil
 */
final class PriceEngine
{
    private const MAX_SET_DEPTH = 20;

    /** Feste Obergrenzen, auch wenn Kalkulation und Profil keine setzen (Schutz vor Unsinns-/Überlaufeingaben). */
    public const HARD_MAX_MOTIFS = 1000;
    public const HARD_MAX_QUANTITY = 1000000;
    private const HARD_MAX_SIDE = 1000000;
    /** Startformat ohne Vorgabe von Profil und Kalkulation (I9): 500 × 500 mm */
    public const START_SIDE = 500;

    /** @var array<string, float> Logistikregel-ID → verteilter Betrag (Mindestbetrag je Bestellung, nur im Warenkorb) */
    private array $logisticsOverrides = [];

    /**
     * @param array<string, float> $logisticsOverrides nur Warenkorb/Bestellung: verteilte Anteile aus `OrderMinimum`
     */
    public function calculate(array $input, Catalog $catalog, CalculationContext $context, bool $matrix = false, array $logisticsOverrides = []): CalculationResult
    {
        $this->logisticsOverrides = $logisticsOverrides;
        try {
            return $this->doCalculate($input, $catalog, $context, $matrix);
        } finally {
            $this->logisticsOverrides = [];
        }
    }

    private function doCalculate(array $input, Catalog $catalog, CalculationContext $context, bool $matrix): CalculationResult
    {
        $messages = new Messages($context->language);
        $config = $this->normalize($input, $catalog, $messages, $context);

        $result = new CalculationResult($config, $catalog, $context);
        if ($config->isValid()) {
            $sale = $this->price($config, $catalog, $context, 'sale');
            $purchase = $this->price($config, $catalog, $context, 'purchase');
            if ($sale === null) {
                $config->errors[] = $messages->message('price.not_available');
            } else {
                $calculation = $catalog->calculation($config->calculationId);
                // nur intern (Logistik-Schnappschuss für Vectura, KONZEPT 3d.5)
                $sale['productionTime'] = $this->productionTime($config, $catalog, $context, $sale);
                if ($sale['minimumApplied']) {
                    $config->hints[] = $messages->message('price.minimum_applied', ['price' => $messages->money($sale['minimumDisplayed'])]);
                }
                $best = $this->bestPrice($config, $catalog, $context, $sale);
                if ($best !== null) {
                    if (($calculation['bestPriceMode'] ?? 'hint') === 'apply') {
                        $sale['total'] = $best['total'];
                        $sale['minimumApplied'] = false;
                        $sale['bestPriceQuantity'] = $best['quantity'];
                        $config->hints[] = $messages->message('price.best_price_applied', ['quantity' => $messages->number($best['quantity']), 'price' => $messages->money($best['total'])]);
                    } else {
                        $config->hints[] = $messages->message('price.best_price', ['quantity' => $messages->number($best['quantity']), 'price' => $messages->money($best['total'])], 'perMotif', ['perMotif' => $best['perMotif']]);
                    }
                }
                $result->setPrices($sale, $purchase);
            }
        }
        $result->setDelivery($this->delivery($config, $catalog, $context, $messages));
        $result->setOrderDeadline((new DeliveryCalendar($context))->orderDeadline());
        if ($matrix && $config->isValid()) {
            $result->setMatrix($this->matrix($config, $catalog, $context, $messages));
        }

        return $result;
    }

    // ------------------------------------------------------------------------------------------------
    // Normalisierung
    // ------------------------------------------------------------------------------------------------

    public function normalize(array $input, Catalog $catalog, Messages $messages, CalculationContext $context): NormalizedConfiguration
    {
        $config = new NormalizedConfiguration();
        $config->productId = $catalog->productId();
        $defaults = $catalog->profile()['defaults'] ?? [];
        $defaults = \is_array($defaults) ? $defaults : [];

        $removedHints = [];
        $optionHints = [];
        $otherHints = [];

        // Material: muss im Profil erlaubt sein
        $profileMaterials = $catalog->profileMaterials();
        if ($profileMaterials === []) {
            $config->errors[] = $messages->message('material.unavailable', [], 'materialId');

            return $config;
        }
        $entry = $this->findMaterial($profileMaterials, $input['materialId'] ?? null)
            ?? $this->findMaterial($profileMaterials, $defaults['materialId'] ?? null)
            ?? $profileMaterials[0];
        if (!empty($input['materialId']) && $input['materialId'] !== $entry['materialId']) {
            $otherHints[] = $messages->message('material.reset', ['new' => $catalog->material($entry['materialId'])['name'] ?? ''], 'materialId');
        }
        $config->materialId = $entry['materialId'];
        $config->calculationId = $entry['calculationId'];
        $config->profileMaterialSurcharge = $entry['surchargePercent'];
        $calculation = $catalog->calculation($config->calculationId);
        $material = $catalog->material($config->materialId);
        $calculationName = (string) ($calculation['name'] ?? '');
        $limits = $this->limits($catalog, $calculation, $material);

        // Format
        // Startformat (I9), wenn die Anfrage kein Format nennt: Produktprofil, dann Kalkulation, dann 500 × 500 – auf die
        // Grenzen des Materials beschränkt. Eine Eingabe des Kunden wird nie still geändert (Prüfung unten).
        $fromInput = \is_array($input['format'] ?? null);
        $format = $fromInput ? $input['format'] : (\is_array($defaults['format'] ?? null) ? $defaults['format'] : []);
        $side = fn (string $key, string $start) => self::count(
            $format[$key] ?? (is_numeric($calculation[$start] ?? null) ? $calculation[$start] : self::START_SIDE),
            self::HARD_MAX_SIDE,
        );
        $config->width = $side('width', 'startWidth');
        $config->height = $side('height', 'startHeight');
        if (!$fromInput) {
            $config->width = self::clamp($config->width, $limits['widthMin'], $limits['widthMax']);
            $config->height = self::clamp($config->height, $limits['heightMin'], $limits['heightMax']);
        }
        $formatValueId = $format['formatValueId'] ?? null;
        // Format auch über options[<Format-Gruppe>] (technischer Name): gilt, wenn formatValueId fehlt; widersprechen
        // sich beide, gewinnt formatValueId – nie still, sondern mit Hinweis format.value_reset
        $byOption = $this->formatByOption($catalog, \is_array($input['options'] ?? null) ? $input['options'] : []);
        if (!\is_string($formatValueId) || $formatValueId === '') {
            if ($byOption !== null) {
                $formatValueId = $byOption === '' ? null : $byOption;
                if ($byOption === '') {
                    $otherHints[] = $messages->message('format.value_reset', [], 'format.formatValueId');
                }
            }
        } elseif ($byOption !== null && $byOption !== $formatValueId) {
            $otherHints[] = $messages->message('format.value_reset', [], 'format.formatValueId');
        }
        if (\is_string($formatValueId) && $formatValueId !== '') {
            $formatValue = $catalog->value($formatValueId);
            $formatGroup = $catalog->group($formatValue['optionGroupId'] ?? null);
            if ($formatValue !== null && ($formatGroup['type'] ?? null) === 'format'
                && $catalog->assignment($config->calculationId, $formatValueId, $config->materialId) !== null
                && $this->allowedByProfile($catalog, $formatGroup['id'], $config->materialId, $formatValueId)) {
                $config->formatValueId = $formatValueId;
                $config->width = (int) ($formatValue['width'] ?? $config->width);
                $config->height = (int) ($formatValue['height'] ?? $config->height);
            } else {
                $otherHints[] = $messages->message('format.value_reset', [], 'format.formatValueId');
            }
        }
        if (($calculation['formatMode'] ?? 'free') === 'fixed' && $config->formatValueId === null) {
            // Vorauswahl wie bei den Optionsgruppen (Vertrag „Vorauswahl“): Standard der Profilregel bzw. der Kalkulation
            $preset = $this->defaultFormat($catalog, $config);
            if ($preset !== null) {
                $formatValue = $catalog->value($preset);
                $config->formatValueId = $preset;
                $config->width = (int) ($formatValue['width'] ?? $config->width);
                $config->height = (int) ($formatValue['height'] ?? $config->height);
            } else {
                $config->errors[] = $messages->message('format.fixed_required', [], 'format.formatValueId');
            }
        }

        // Menge
        // eine über der festen Grenze, damit die Prüfung unten greift (kein Überlauf bei Riesenzahlen)
        $config->motifs = self::count($input['motifs'] ?? $defaults['motifs'] ?? 1, self::HARD_MAX_MOTIFS + 1);
        $config->perMotif = self::count($input['perMotif'] ?? $defaults['perMotif'] ?? 1, self::HARD_MAX_QUANTITY + 1);
        // keine stille Korrektur: ungültige Mengen (0, negativ, Text, Nachkommastellen) als Hinweis melden
        foreach (['motifs', 'perMotif'] as $field) {
            if (!\array_key_exists($field, $input)) {
                continue;
            }
            $raw = $input[$field];
            $wholeNumber = (\is_int($raw) || \is_float($raw) || (\is_string($raw) && is_numeric($raw)))
                && (float) $raw >= 1 && floor((float) $raw) === (float) $raw;
            if (!$wholeNumber) {
                $otherHints[] = $messages->message('quantity.reset', ['old' => \is_scalar($raw) ? (string) $raw : '?', 'new' => $messages->number($config->{$field})], $field);
            }
        }
        if (isset($input['reference']) && \is_string($input['reference'])) {
            $config->reference = mb_substr($input['reference'], 0, 255);
        }
        $repeatHint = $this->normalizeRepeatOf($config, $input['repeatOf'] ?? null, $context, $messages);
        if ($repeatHint !== null) {
            $otherHints[] = $repeatHint;
        }
        if (isset($input['artwork']) && \is_array($input['artwork'])) {
            // bis zum Druckdaten-Plugin nur eine kleine Liste einfacher Einträge übernehmen (kein unbegrenzter Payload)
            $config->artwork = self::limitArtwork($input['artwork']);
        }

        // Optionen: Start-Set → Set des Materials → Sets der gewählten Werte (rekursiv)
        $requested = \is_array($input['options'] ?? null) ? $input['options'] : (\is_array($defaults['options'] ?? null) ? $defaults['options'] : []);
        $consumed = [];
        $queue = array_values(array_filter([$calculation['optionSetId'] ?? null, $material['optionSetId'] ?? null]));
        $visitedSets = [];
        $chosenValues = [];
        for ($i = 0; $i < \count($queue) && $i < self::MAX_SET_DEPTH; ++$i) {
            $setId = $queue[$i];
            if (isset($visitedSets[$setId])) {
                continue;
            }
            $visitedSets[$setId] = true;
            foreach ($catalog->setGroupIds($setId) as $groupId) {
                $group = $catalog->group($groupId);
                if ($group === null || !self::isChoiceGroup($group) || isset($config->options[$groupId]) || \in_array($groupId, $config->activeGroupIds, true)) {
                    continue;
                }
                $required = $this->setGroupRequired($catalog, $setId, $groupId) ?? (bool) ($group['required'] ?? true);
                $rule = $catalog->profileRule($groupId, $config->materialId);
                $mode = $rule['mode'] ?? 'inherit';
                $base = $this->allowedValues($catalog, $config->calculationId, $config->materialId, $groupId, $rule);
                $compatible = array_values(array_filter($base, fn (string $v) => $this->conflict($catalog, $config, $v, $chosenValues) === null));

                $technicalName = $group['technicalName'];
                $requestedName = isset($requested[$technicalName]) && \is_string($requested[$technicalName]) ? $requested[$technicalName] : null;
                $consumed[$technicalName] = true;
                $requestedId = $requestedName !== null ? $catalog->valueIdByName($groupId, $requestedName) : null;

                if ($compatible === []) {
                    if ($required) {
                        $config->errors[] = $messages->message('option.unavailable', ['group' => $group['name']], 'options.' . $technicalName);
                    }
                    continue;
                }

                // Keine Vorauswahl (Kalkulation bzw. Profil): ohne gültige Wahl des Kunden bleibt die Gruppe offen;
                // Pflichtgruppe → Fehler option.choose, kein Preis (docs/contract/README.md „Vorauswahl“)
                $requestedValid = $requestedId !== null && \in_array($requestedId, $compatible, true);
                if (!$requestedValid && $mode !== 'fixed' && $mode !== 'hidden' && !$this->preselects($catalog, $config->calculationId, $groupId, $config->materialId)) {
                    if ($requestedName !== null) {
                        // bisher still (M27-1 a): gewünschter Wert verworfen, Gruppe bleibt offen
                        $optionHints[] = $this->replacedHint($catalog, $messages, $group, $requestedName, $requestedId, null);
                    }
                    $config->pendingGroupIds[] = $groupId;
                    // sichtbar und in Reihenfolge (activeGroups), nur noch ohne Wert
                    $config->activeGroupIds[] = $groupId;
                    if ($required) {
                        $config->errors[] = $messages->message('option.choose', ['group' => $group['name']], 'options.' . $technicalName);
                    }
                    continue;
                }

                $default = $this->defaultValue($catalog, $config->calculationId, $config->materialId, $compatible, $rule);
                if ($requestedId !== null && \in_array($requestedId, $compatible, true)) {
                    $chosen = $requestedId;
                } else {
                    $chosen = $default;
                    if ($requestedName !== null) {
                        $oldName = $requestedId !== null ? ($catalog->value($requestedId)['name'] ?? $requestedName) : $requestedName;
                        $newName = $catalog->value($chosen)['name'] ?? '';
                        if ($mode === 'hidden') {
                            // ausgeblendete Gruppe: bisher still (M27-1 a)
                            $optionHints[] = $this->replacedHint($catalog, $messages, $group, $requestedName, $requestedId, $chosen);
                        } elseif ($mode === 'fixed') {
                            $optionHints[] = $messages->message('option.fixed', ['group' => $group['name'], 'new' => $newName], 'options.' . $technicalName);
                        } elseif ($requestedId !== null && \in_array($requestedId, $base, true)) {
                            $other = $this->conflict($catalog, $config, $requestedId, $chosenValues);
                            $optionHints[] = $messages->message('option.excluded', ['group' => $group['name'], 'old' => $oldName, 'other' => $catalog->value($other)['name'] ?? '', 'new' => $newName], 'options.' . $technicalName);
                        } elseif ($requestedId !== null && $this->offeredByOtherMaterial($catalog, $groupId, $requestedId, (string) $config->materialId)) {
                            // Kalkulations- bzw. Materialwechsel: den Wert gibt es bei einem anderen Material des Produkts
                            $optionHints[] = $messages->message('option.reset', ['group' => $group['name'], 'old' => $oldName, 'calculation' => $calculationName, 'new' => $newName], 'options.' . $technicalName);
                        } else {
                            // das Produkt bietet den Wert gar nicht an (Profil schränkt ein, unbekannt, nicht mehr vorhanden)
                            $optionHints[] = $this->replacedHint($catalog, $messages, $group, $requestedName, $requestedId, $chosen);
                        }
                    }
                }

                $config->options[$groupId] = $chosen;
                $chosenValues[$groupId] = $chosen;
                if ($mode === 'hidden') {
                    $config->hiddenGroupIds[] = $groupId;
                } else {
                    $config->activeGroupIds[] = $groupId;
                }
                $followSet = $catalog->value($chosen)['optionSetId'] ?? null;
                if ($followSet !== null) {
                    $queue[] = $followSet;
                }
            }
        }
        // sichtbare Gruppen zuerst, ausgeblendete danach
        $ordered = [];
        foreach (array_merge($config->activeGroupIds, $config->hiddenGroupIds) as $groupId) {
            if (isset($config->options[$groupId])) {
                $ordered[$groupId] = $config->options[$groupId];
            }
        }
        $config->options = $ordered;

        // Gewünschte Optionen, die es hier nicht (mehr) gibt
        foreach ($requested as $technicalName => $valueName) {
            if (isset($consumed[$technicalName])) {
                continue;
            }
            $group = $catalog->groupByName((string) $technicalName);
            if ($group === null) {
                $removedHints[] = $messages->message('option.unknown', ['group' => (string) $technicalName], 'options.' . $technicalName);
            } elseif (self::isChoiceGroup($group)) {
                $removedHints[] = $messages->message('option.removed', ['group' => $group['name'], 'calculation' => $calculationName], 'options.' . $technicalName);
            }
        }

        // Modul Teilung: passt das Format in kein Rohformat des Materials, wird geteilt (wenn erlaubt);
        // Gruppen mit visibleWhen = oversize gibt es nur dann (docs/FOLIEN.md E-F4)
        $panelInput = \is_array($input['panelization'] ?? null) ? $input['panelization'] : [];
        $this->applyPanelization($config, $catalog, $material, $panelInput, $messages, $optionHints, $removedHints, $otherHints);

        // Format prüfen (Grenzen aus Kalkulation, Material, Profil; Drehen erlaubt?)
        $this->checkFormat($config, $calculation, $material, $limits, $messages);
        // Mindestformat je gewähltem Wert (Vertrag minFormat): Fehler, nie stilles Ersetzen
        $this->checkMinFormats($config, $catalog, $limits, $messages);
        // Freie Eingabe (Vertrag inputs): nur zu gewählten Werten mit input, nach Teilung (ausgeblendete Gruppen fallen weg)
        $this->applyInputs($config, $catalog, \is_array($input['inputs'] ?? null) ? $input['inputs'] : [], $messages);

        // Menge prüfen
        $profile = $catalog->profile();
        $motifMode = (string) ($calculation['motifMode'] ?? 'multiply');
        $quantity = $config->quantity($motifMode);
        $maxMotifs = min($limits['maxMotifs'] ?? self::HARD_MAX_MOTIFS, self::HARD_MAX_MOTIFS);
        if ($config->motifs > $maxMotifs) {
            $config->errors[] = $messages->message('quantity.motifs_max', ['limit' => $messages->number($maxMotifs)], 'motifs', ['motifs' => $maxMotifs]);
        }
        $minQuantity = isset($profile['minQuantity']) ? (int) $profile['minQuantity'] : null;
        if ($minQuantity !== null && $quantity < $minQuantity) {
            $config->errors[] = $messages->message('quantity.min', ['limit' => $messages->number($minQuantity)], 'perMotif', ['perMotif' => $this->perMotifFor($config, $motifMode, $minQuantity, true)]);
        }
        $maxQuantity = min($limits['maxQuantity'] ?? self::HARD_MAX_QUANTITY, self::HARD_MAX_QUANTITY);
        if ($quantity > $maxQuantity) {
            $config->errors[] = $messages->message('quantity.max', ['limit' => $messages->number($maxQuantity)], 'perMotif', ['perMotif' => $this->perMotifFor($config, $motifMode, $maxQuantity, false)]);
        }

        // Bohrungen (I8): Lage aus dem gewählten Wert, Eingabe configuration.holes
        $this->applyHoles($config, $catalog, $calculation, $material, \is_array($input['holes'] ?? null) ? $input['holes'] : [], $quantity, $context, $messages, $otherHints);

        // Lieferzeit
        $deliveryHint = $this->normalizeDelivery($config, $catalog, $input['deliveryValue'] ?? ($defaults['deliveryValue'] ?? null), isset($input['deliveryValue']), $messages);
        if ($deliveryHint !== null) {
            $otherHints[] = $deliveryHint;
        }
        // Empfohlene Mindest-Produktionszeit (z. B. Laminat: Auslüften) – nur Hinweis, keine Sperre (E-F6)
        $recommendation = $this->deliveryRecommendation($config, $catalog, $messages);
        if ($recommendation !== null) {
            $otherHints[] = $recommendation;
        }

        $config->hints = array_merge($otherHints, $removedHints, $optionHints);

        return $config;
    }

    /**
     * `repeatOf` (N3): Eingabe lesen und – mit Kunde im Kontext – gegen frühere Bestellungen prüfen. Ungültig wird das
     * Feld verworfen (Hinweis `repeat.dropped` mit `reason`), nie ein Fehler und nie Einfluss auf den Preis.
     *
     * @return array<string, mixed>|null Hinweis
     */
    private function normalizeRepeatOf(NormalizedConfiguration $config, mixed $input, CalculationContext $context, Messages $messages): ?array
    {
        $parsed = RepeatOf::parse($input);
        if ($parsed === null) {
            return null;
        }
        $config->repeatOfInput = $parsed;
        if ($context->repeatOf === null) {
            return null;
        }
        $config->repeatOfChecked = true;
        $decision = RepeatOf::searchable($parsed)
            ? $context->repeatOf->resolve($parsed)
            : ['repeatOf' => null, 'reason' => RepeatOf::REASON_NOT_FOUND];
        if ($decision['repeatOf'] !== null) {
            $config->repeatOf = $decision['repeatOf'];

            return null;
        }
        $label = RepeatOf::label($parsed['orderNumber'], $parsed['position']);
        $hint = $messages->message('repeat.dropped', [], 'repeatOf');
        $hint['message'] = $messages->text('repeat.dropped_' . $decision['reason'], [
            'ref' => $label !== null ? $messages->text('repeat.ref', ['label' => $label]) : $messages->text('repeat.ref_unknown'),
        ]);
        $hint['reason'] = $decision['reason'];

        return $hint;
    }

    /**
     * Hinweis `option.replaced` (M27-1 a, Vertrag README „Ersetzte Option“): Das Produkt bietet den gewünschten Wert nicht
     * an; gerechnet wird wie bisher mit `taken` (null = Gruppe bleibt offen). `requested`/`taken` sind technische Namen.
     * Abgrenzung: Bietet ein anderes Material des Produkts den Wert an, gilt `option.reset` (Wechsel, offeredByOtherMaterial),
     * sonst `option.replaced`; dazu ausgeblendete Gruppen und Gruppen ohne Vorauswahl. `option.excluded`/`option.fixed` bleiben.
     *
     * @param array<string, mixed> $group
     *
     * @return array<string, mixed>
     */
    private function replacedHint(Catalog $catalog, Messages $messages, array $group, string $requestedName, ?string $requestedId, ?string $takenId): array
    {
        $params = ['group' => $group['name'], 'old' => $requestedId !== null ? ($catalog->value($requestedId)['name'] ?? $requestedName) : $requestedName];
        $taken = $takenId !== null ? $catalog->value($takenId) : null;
        $hint = $messages->message('option.replaced', $params + ['new' => $taken['name'] ?? ''], 'options.' . $group['technicalName']);
        if ($taken === null) {
            $hint['message'] = $messages->text('option.replaced_choose', $params);
        }
        $hint['requested'] = $requestedName;
        $hint['taken'] = $taken['technicalName'] ?? null;

        return $hint;
    }

    /** Bietet ein anderes Material des Produktprofils diesen Wert an (Zuordnung der Kalkulation und Profilregel)? */
    private function offeredByOtherMaterial(Catalog $catalog, string $groupId, string $valueId, string $materialId): bool
    {
        foreach ($catalog->profileMaterials() as $entry) {
            if ($entry['materialId'] === $materialId) {
                continue;
            }
            if ($catalog->assignment($entry['calculationId'], $valueId, $entry['materialId']) !== null
                && $this->allowedByProfile($catalog, $groupId, $entry['materialId'], $valueId)) {
                return true;
            }
        }

        return false;
    }

    /** Gruppen, deren Werte der Kunde wählt (über Optionssets): standard und holes (Bohrungen, I8). */
    public static function isChoiceGroup(array $group): bool
    {
        return \in_array($group['type'] ?? 'standard', ['standard', 'holes'], true);
    }

    /**
     * Bohrungen (I8): Einstellungen Gruppe ⊕ Kalkulation ⊕ Material, Prüfung und Block `holes` über Holes::evaluate.
     * Im Warenkorb gilt die Zählung aus der Datei (CalculationContext::fileHoleCount).
     *
     * @param array<string, mixed>               $input
     * @param list<array<string, mixed>>         $otherHints
     */
    private function applyHoles(NormalizedConfiguration $config, Catalog $catalog, ?array $calculation, ?array $material, array $input, int $quantity, CalculationContext $context, Messages $messages, array &$otherHints): void
    {
        foreach ($config->options as $groupId => $valueId) {
            $group = $catalog->group($groupId);
            if (($group['type'] ?? null) !== 'holes') {
                continue;
            }
            $settings = Holes::settings($group['holeSettings'] ?? null, $calculation['holeSettings'] ?? null, $material['holeSettings'] ?? null, $context->language);
            // Zählung je Motiv aus der Datei (I8-10 a), nur im Warenkorb
            $motifPlan = $context->inCart && $context->fileHolePages !== []
                ? Holes::motifPlan($context->fileHolePages, $context->fileDistribution, $config->motifs, $config->perMotif, $quantity, (string) ($calculation['motifMode'] ?? 'multiply'))
                : null;
            $result = Holes::evaluate($catalog->value($valueId) ?? [], $settings, $input, $config->width, $config->height, $quantity, $context->inCart, $context->fileHoleCount, $messages, $context->holeFileAnalysed, $motifPlan);
            if ($result['holes'] === null) {
                continue;
            }
            $config->holes = $result['holes'];
            $config->holesInput = $result['input'];
            $config->holesPerPiece = $result['perPiece'];
            array_push($config->errors, ...$result['errors']);
            array_push($otherHints, ...$result['hints']);
            array_push($config->blockers, ...$result['blockers']);

            return;
        }
    }

    /**
     * Druckdaten-Verweise aus dem Client: höchstens 20 Einträge, je Eintrag nur Skalare mit kurzen Schlüsseln/Werten.
     *
     * @param array<mixed> $artwork
     *
     * @return list<array<string, scalar|null>>
     */
    private static function limitArtwork(array $artwork): array
    {
        $result = [];
        foreach (\array_slice(array_values($artwork), 0, 20) as $entry) {
            if (!\is_array($entry)) {
                continue;
            }
            $clean = [];
            foreach (\array_slice($entry, 0, 10, true) as $key => $value) {
                if (\is_string($key) && \strlen($key) <= 64 && (\is_scalar($value) || $value === null)) {
                    $clean[$key] = \is_string($value) ? mb_substr($value, 0, 500) : $value;
                }
            }
            if ($clean !== []) {
                $result[] = $clean;
            }
        }

        return $result;
    }

    /**
     * Ganzzahl ≥ 1 aus einer Eingabe (Zahl oder numerischer Text, Nachkommastellen abgeschnitten), höchstens `$cap` –
     * ohne Überlauf bei sehr großen Werten (z. B. 1e20 oder PHP_INT_MAX); Nicht-Zahlen ergeben 1.
     */
    private static function clamp(int $value, ?int $min, ?int $max): int
    {
        if ($max !== null) {
            $value = min($value, $max);
        }

        return $min !== null ? max($value, $min) : $value;
    }

    private static function count(mixed $value, int $cap): int
    {
        if (!is_numeric($value)) {
            return 1;
        }

        return (int) min(max((float) $value, 1.0), (float) $cap);
    }

    /**
     * Wirksame Grenzen: Kalkulation, enger durch Material (Max.-Format) und Produktprofil.
     *
     * @param array<string, mixed>|null $calculation
     * @param array<string, mixed>|null $material
     *
     * @return array{widthMin: int|null, widthMax: int|null, heightMin: int|null, heightMax: int|null, allowRotation: bool, maxMotifs: int|null, maxQuantity: int|null}
     */
    public function limits(Catalog $catalog, ?array $calculation, ?array $material): array
    {
        $profile = $catalog->profile();
        $max = static fn (?int ...$v) => ($f = array_filter($v, static fn ($x) => $x !== null)) === [] ? null : max($f);
        $min = static fn (?int ...$v) => ($f = array_filter($v, static fn ($x) => $x !== null)) === [] ? null : min($f);
        $int = static fn (mixed $v) => $v === null ? null : (int) $v;

        return [
            'widthMin' => $max($int($calculation['widthMin'] ?? null), $int($profile['widthMin'] ?? null)),
            'widthMax' => $min($int($calculation['widthMax'] ?? null), $int($material['widthMax'] ?? null), $int($profile['widthMax'] ?? null)),
            'heightMin' => $max($int($calculation['heightMin'] ?? null), $int($profile['heightMin'] ?? null)),
            'heightMax' => $min($int($calculation['heightMax'] ?? null), $int($material['heightMax'] ?? null), $int($profile['heightMax'] ?? null)),
            'allowRotation' => (bool) ($calculation['allowRotation'] ?? true),
            'maxMotifs' => $int($calculation['maxMotifs'] ?? null),
            'maxQuantity' => $min($int($calculation['maxQuantity'] ?? null), $int($profile['maxQuantity'] ?? null)),
        ];
    }

    /**
     * Werte einer Gruppe, die Kalkulation (für dieses Material) und Produktprofil erlauben, in Reihenfolge.
     *
     * @param array<string, mixed>|null $rule
     *
     * @return list<string>
     */
    public function allowedValues(Catalog $catalog, string $calculationId, string $materialId, string $groupId, ?array $rule): array
    {
        $values = [];
        foreach ($catalog->valueIdsOfGroup($groupId) as $valueId) {
            if ($catalog->assignment($calculationId, $valueId, $materialId) === null) {
                continue;
            }
            if (!$this->ruleAllows($rule, $valueId)) {
                continue;
            }
            $values[] = $valueId;
        }
        // Reihenfolge der Kalkulation (position der Zuordnung), sonst die des Werts
        usort($values, static function (string $a, string $b) use ($catalog, $calculationId, $materialId) {
            return ($catalog->assignment($calculationId, $a, $materialId)['position'] ?? 0) <=> ($catalog->assignment($calculationId, $b, $materialId)['position'] ?? 0);
        });

        return $values;
    }

    /**
     * Format-Wahl aus options: Wert der ersten Format-Gruppe, die in options steht. null = keine Angabe,
     * '' = Name unbekannt.
     *
     * @param array<mixed> $options
     */
    private function formatByOption(Catalog $catalog, array $options): ?string
    {
        foreach ($catalog->groups() as $groupId => $group) {
            $name = $options[$group['technicalName'] ?? ''] ?? null;
            if (($group['type'] ?? null) === 'format' && \is_string($name) && $name !== '') {
                return $catalog->valueIdByName((string) $groupId, $name) ?? '';
            }
        }

        return null;
    }

    /**
     * Standard-Format bei festen Formaten ohne Wahl: erste Format-Gruppe mit erlaubten Werten (Zuordnung der Kalkulation,
     * Profilregel), dort der Standard (Profilregel → isDefault der Zuordnung → Reihenfolge). null = keine Vorauswahl
     * (keine Werte oder Vorauswahl abgeschaltet) – dann bleibt `format.fixed_required`.
     */
    private function defaultFormat(Catalog $catalog, NormalizedConfiguration $config): ?string
    {
        foreach ($catalog->groups() as $groupId => $group) {
            if (($group['type'] ?? null) !== 'format') {
                continue;
            }
            $rule = $catalog->profileRule((string) $groupId, $config->materialId);
            $allowed = $this->allowedValues($catalog, (string) $config->calculationId, (string) $config->materialId, (string) $groupId, $rule);
            if ($allowed === []) {
                continue;
            }
            $mode = $rule['mode'] ?? 'inherit';
            if ($mode !== 'fixed' && $mode !== 'hidden' && !$this->preselects($catalog, (string) $config->calculationId, (string) $groupId, $config->materialId)) {
                return null;
            }

            return $this->defaultValue($catalog, (string) $config->calculationId, (string) $config->materialId, $allowed, $rule);
        }

        return null;
    }

    /**
     * Wird in dieser Gruppe ein Wert vorausgewählt? Profilregel (Material vor allgemein) vor Kalkulation; Standard ja.
     */
    public function preselects(Catalog $catalog, string $calculationId, string $groupId, ?string $materialId): bool
    {
        foreach ([$materialId !== null ? $catalog->profileRule($groupId, $materialId) : null, $catalog->profileRule($groupId, null)] as $rule) {
            if (\is_array($rule) && isset($rule['preselect']) && $rule['preselect'] !== null) {
                return (bool) $rule['preselect'];
            }
        }
        $setting = $catalog->calculation($calculationId)['preselect'] ?? null;

        return !\is_array($setting) || ($setting[$groupId] ?? true) !== false;
    }

    /** @param array<string, mixed>|null $rule */
    private function ruleAllows(?array $rule, string $valueId): bool
    {
        $mode = $rule['mode'] ?? 'inherit';

        return match ($mode) {
            'restrict' => \in_array($valueId, $rule['valueIds'] ?? [], true),
            'fixed', 'hidden' => ($rule['defaultValueId'] ?? null) === null || $rule['defaultValueId'] === $valueId,
            default => true,
        };
    }

    private function allowedByProfile(Catalog $catalog, string $groupId, string $materialId, string $valueId): bool
    {
        return $this->ruleAllows($catalog->profileRule($groupId, $materialId), $valueId);
    }

    /**
     * @param list<string>              $allowed
     * @param array<string, mixed>|null $rule
     */
    private function defaultValue(Catalog $catalog, string $calculationId, string $materialId, array $allowed, ?array $rule): string
    {
        $ruleDefault = $rule['defaultValueId'] ?? null;
        if ($ruleDefault !== null && \in_array($ruleDefault, $allowed, true)) {
            return $ruleDefault;
        }
        foreach ($allowed as $valueId) {
            if (($catalog->assignment($calculationId, $valueId, $materialId)['isDefault'] ?? false) === true) {
                return $valueId;
            }
        }

        return $allowed[0];
    }

    /**
     * Bedingungen: Ausschlüsse des Werts (Bibliothek + Kalkulation) und Voraussetzungen.
     * Liefert den Wert, mit dem `valueId` kollidiert (oder der fehlt), sonst null.
     *
     * @param array<string, string> $chosen groupId → valueId der bisher gewählten Werte
     */
    private function conflict(Catalog $catalog, NormalizedConfiguration $config, string $valueId, array $chosen): ?string
    {
        $assignment = $catalog->assignment((string) $config->calculationId, $valueId, (string) $config->materialId);
        $conditions = \is_array($assignment['conditions'] ?? null) ? $assignment['conditions'] : [];
        $excludes = array_merge($conditions['excludes'] ?? [], $catalog->value($valueId)['exclusions'] ?? []);
        foreach ($chosen as $other) {
            if (\in_array($other, $excludes, true)) {
                return $other;
            }
            $otherAssignment = $catalog->assignment((string) $config->calculationId, $other, (string) $config->materialId);
            $otherExcludes = array_merge($otherAssignment['conditions']['excludes'] ?? [], $catalog->value($other)['exclusions'] ?? []);
            if (\in_array($valueId, $otherExcludes, true)) {
                return $other;
            }
        }
        foreach ($conditions['requires'] ?? [] as $required) {
            $requiredGroup = $catalog->value($required)['optionGroupId'] ?? null;
            if ($requiredGroup === null || ($chosen[$requiredGroup] ?? null) !== $required) {
                return $required;
            }
        }

        return null;
    }

    private function setGroupRequired(Catalog $catalog, string $setId, string $groupId): ?bool
    {
        foreach ($catalog->optionSet($setId)['groups'] ?? [] as $row) {
            if ($row['optionGroupId'] === $groupId && isset($row['required'])) {
                return (bool) $row['required'];
            }
        }

        return null;
    }

    /**
     * @param list<array{calculationId: string, materialId: string, surchargePercent: float}> $profileMaterials
     *
     * @return array{calculationId: string, materialId: string, surchargePercent: float}|null
     */
    private function findMaterial(array $profileMaterials, mixed $materialId): ?array
    {
        foreach ($profileMaterials as $entry) {
            if ($entry['materialId'] === $materialId) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed>|null $calculation
     * @param array<string, mixed>|null $material
     * @param array<string, mixed>      $limits
     */
    private function checkFormat(NormalizedConfiguration $config, ?array $calculation, ?array $material, array $limits, Messages $messages): void
    {
        $fits = static fn (int $w, int $h) => ($limits['widthMin'] === null || $w >= $limits['widthMin'])
            && ($limits['widthMax'] === null || $w <= $limits['widthMax'])
            && ($limits['heightMin'] === null || $h >= $limits['heightMin'])
            && ($limits['heightMax'] === null || $h <= $limits['heightMax']);

        if ($fits($config->width, $config->height)) {
            return;
        }
        if ($limits['allowRotation'] && $fits($config->height, $config->width)) {
            $config->rotated = true;

            return;
        }

        $name = (string) ($material['name'] ?? $calculation['name'] ?? '');
        $checks = [
            ['width', 'Min', $config->width, $limits['widthMin'], static fn ($v, $l) => $v < $l],
            ['width', 'Max', $config->width, $limits['widthMax'], static fn ($v, $l) => $v > $l],
            ['height', 'Min', $config->height, $limits['heightMin'], static fn ($v, $l) => $v < $l],
            ['height', 'Max', $config->height, $limits['heightMax'], static fn ($v, $l) => $v > $l],
        ];
        foreach ($checks as [$dimension, $kind, $value, $limit, $violates]) {
            if ($limit !== null && $violates($value, $limit)) {
                $config->errors[] = $messages->message(
                    'format.' . $dimension . '_' . strtolower($kind),
                    ['material' => $name, 'limit' => $messages->number($limit)],
                    'format.' . $dimension,
                    ['format.' . $dimension => $limit],
                );
            }
        }
    }

    /**
     * Mindestformat der gewählten Werte (Vertrag `minFormat`, docs/contract/README.md): Ist das Endformat je Stück für einen
     * Wert zu klein (mit Drehen zählt auch das gedrehte Format), kommt der Fehler `option.format_min` an der Gruppe mit
     * `fix` nur für die zu kleinen Maße. Der Wert bleibt gewählt (Entscheidung des Benutzers a: kein stilles Ersetzen).
     *
     * @param array<string, mixed> $limits
     */
    private function checkMinFormats(NormalizedConfiguration $config, Catalog $catalog, array $limits, Messages $messages): void
    {
        foreach ($config->options as $groupId => $valueId) {
            $value = $catalog->value($valueId);
            $min = MinFormat::effective($catalog->assignment((string) $config->calculationId, $valueId, (string) $config->materialId), $value);
            if ($min === null || MinFormat::fits($min, $config->width, $config->height, (bool) $limits['allowRotation'])) {
                continue;
            }
            $mm = static fn (int $v): string => $messages->number($v);
            $en = $messages->language() === 'en';
            $limit = match (true) {
                $min['width'] !== null && $min['height'] !== null => $mm($min['width']) . ' × ' . $mm($min['height']) . ' mm',
                $min['width'] !== null => ($en ? 'width ' : 'Breite ') . $mm($min['width']) . ' mm',
                default => ($en ? 'height ' : 'Höhe ') . $mm((int) $min['height']) . ' mm',
            };
            $fix = MinFormat::fix($min, $config->width, $config->height);
            $group = $catalog->group((string) $groupId);
            $config->errors[] = $messages->message(
                'option.format_min',
                ['value' => (string) ($value['name'] ?? $value['technicalName'] ?? ''), 'limit' => $limit],
                'options.' . ($group['technicalName'] ?? $groupId),
                $fix,
            );
        }
    }

    /**
     * Freie Eingabe (Vertrag `configuration.inputs`, M31-1 Punkt 3): Es bleiben nur Texte zu Gruppen vom Typ standard,
     * deren gewählter Wert `input` hat; andere fallen still weg. Leer und Pflicht → `option.input_required`, zu lang,
     * mit Steuerzeichen oder nicht passend zum Muster → `option.input_invalid`, je an `inputs.<gruppe>`. Der Preis
     * hängt nie vom Text ab.
     *
     * @param array<mixed> $inputs
     */
    private function applyInputs(NormalizedConfiguration $config, Catalog $catalog, array $inputs, Messages $messages): void
    {
        $config->inputs = [];
        foreach ($config->options as $groupId => $valueId) {
            // ausgeblendete Gruppen (Profil hidden) zeigen kein Textfeld
            if (\in_array($groupId, $config->hiddenGroupIds, true)) {
                continue;
            }
            $group = $catalog->group((string) $groupId);
            $value = $catalog->value($valueId);
            if ($group === null || ($group['type'] ?? 'standard') !== 'standard' || ($settings = OptionInput::settings($value)) === null) {
                continue;
            }
            $technicalName = (string) $group['technicalName'];
            $checked = OptionInput::check($inputs[$technicalName] ?? null, $settings);
            if ($checked['text'] !== null) {
                $config->inputs[(string) $groupId] = $checked['text'];
            }
            if ($checked['error'] === null) {
                continue;
            }
            $label = OptionInput::configurator($value)['label'] ?? '';
            $params = ['value' => (string) ($value['name'] ?? $value['technicalName'] ?? ''), 'label' => $label];
            if ($checked['error'] === OptionInput::ERROR_INVALID) {
                $placeholder = \is_string($value['inputPlaceholder'] ?? null) ? trim($value['inputPlaceholder']) : '';
                $params['reason'] = match ($checked['reason']) {
                    OptionInput::REASON_TOO_LONG => $messages->text('input.too_long', ['max' => $settings['maxLength']]),
                    OptionInput::REASON_CHARACTERS => $messages->text('input.characters'),
                    default => $placeholder !== '' ? $messages->text('input.pattern_example', ['example' => $placeholder]) : $messages->text('input.pattern'),
                };
            }
            $config->errors[] = $messages->message($checked['error'], $params, 'inputs.' . $technicalName);
        }
    }

    // ------------------------------------------------------------------------------------------------
    // Modul Teilung (docs/FOLIEN.md E-F0a, E-F3, E-F4)
    // ------------------------------------------------------------------------------------------------

    /**
     * Prüft, ob das Format in ein Rohformat des Materials passt (Netto = Rohmaß − Rand der gewählten Werte), blendet
     * Gruppen mit `visibleWhen = oversize` aus, wenn nicht geteilt werden muss, und rechnet sonst den Teilungsplan.
     * Materialien ohne Rohformate bleiben unverändert (Grenzen nur über widthMax/heightMax).
     *
     * @param array<string, mixed>|null              $material
     * @param array<string, mixed>                   $input   Kundenangaben direction/panels/overlap/comment
     * @param list<array<string, mixed>>             $optionHints
     * @param list<array<string, mixed>>             $removedHints
     * @param list<array<string, mixed>>             $otherHints
     */
    private function applyPanelization(NormalizedConfiguration $config, Catalog $catalog, ?array $material, array $input, Messages $messages, array &$optionHints, array &$removedHints, array &$otherHints): void
    {
        $panelizer = new Panelizer();
        $formats = Panelizer::rawFormats($material['rawFormats'] ?? null);
        $margin = $this->printMargin($config, $catalog);
        [$width, $height] = array_map(static fn (float $v) => (int) round($v), $this->dimensions($config, $catalog));
        $oversize = $formats !== [] && !$panelizer->fits($width, $height, $formats, $margin);

        if (!$oversize) {
            $this->dropOversizeGroups($config, $catalog, $optionHints, $removedHints);
            $config->panelization = $formats === [] ? null : [
                'required' => false,
                'allowed' => (bool) ($material['panelization'] ?? false),
                'maxSize' => $panelizer->maxSize($formats, $margin),
            ];

            return;
        }

        $maxSize = $panelizer->maxSize($formats, $margin);
        $allowed = (bool) ($material['panelization'] ?? false);
        $name = (string) ($material['name'] ?? '');
        if (!$allowed) {
            $this->dropOversizeGroups($config, $catalog, $optionHints, $removedHints);
            $config->panelization = ['required' => true, 'allowed' => false, 'maxSize' => $maxSize];
            // kürzere Seite auf die größte Netto-Breite setzen (dann passt es, Länge auf der Rolle ist frei)
            $field = $width <= $height ? 'format.width' : 'format.height';
            $shorter = min($width, $height);
            $maxLength = $maxSize['length'] ?? null;
            if ($maxSize !== null && $maxLength !== null && $shorter <= $maxSize['width']) {
                // Platte: die kürzere Seite passt schon, zu lang ist die längere Seite – Meldung dazu, kein fix an der
                // kürzeren Seite (der Vertrag kennt fix nur für die kürzere Seite; die Grenze nennt der Text)
                $config->errors[] = [
                    'code' => 'panelization.not_allowed',
                    'message' => $messages->text('panelization.not_allowed_length', ['material' => $name, 'limit' => $messages->number((float) $maxLength)]),
                    'field' => $width <= $height ? 'format.height' : 'format.width',
                ];

                return;
            }
            $config->errors[] = $messages->message(
                'panelization.not_allowed',
                ['material' => $name, 'limit' => $messages->number((float) ($maxSize['width'] ?? 0))],
                $field,
                $maxSize !== null ? [$field => $maxSize['width']] : null,
            );

            return;
        }

        // Art der Teilung aus dem gewählten Wert einer Oversize-Gruppe (fehlt die Gruppe: automatisch, ohne Aufpreis)
        $mode = 'auto';
        $groupPending = false;
        foreach ($catalog->groups() as $groupId => $group) {
            if (($group['visibleWhen'] ?? null) !== 'oversize') {
                continue;
            }
            if (isset($config->options[$groupId])) {
                $mode = (string) ($catalog->value($config->options[$groupId])['panelMode'] ?? 'auto') ?: 'auto';
                break;
            }
            if (\in_array($groupId, $config->pendingGroupIds, true)) {
                $groupPending = true;
            }
        }

        $direction = \in_array($input['direction'] ?? null, ['auto', 'vertical', 'horizontal'], true) ? (string) $input['direction'] : 'auto';
        $overlap = is_numeric($input['overlap'] ?? null)
            ? max(0, min(500, (int) $input['overlap']))
            : max(0, (int) ($material['panelOverlap'] ?? 0));
        $panels = is_numeric($input['panels'] ?? null) ? max(1, min(Panelizer::MAX_PANELS, (int) $input['panels'])) : null;
        $comment = \is_string($input['comment'] ?? null) ? trim(mb_substr($input['comment'], 0, 1000)) : '';

        $plan = null;
        if ($mode === 'custom') {
            $panels ??= $panelizer->minimumPanels($width, $height, $formats, $margin, $overlap, $direction);
            $plan = $panels !== null ? $panelizer->plan($width, $height, $formats, $margin, $overlap, $direction, $panels) : null;
            if ($plan === null) {
                $minimum = $panelizer->minimumPanels($width, $height, $formats, $margin, $overlap, $direction);
                $config->errors[] = $messages->message(
                    'panelization.too_few_panels',
                    ['panels' => $messages->number((float) ($panels ?? 0)), 'minimum' => $messages->number((float) ($minimum ?? 0)), 'limit' => $messages->number((float) ($maxSize['width'] ?? 0))],
                    'panelization.panels',
                    $minimum !== null ? ['panelization.panels' => $minimum] : null,
                );
            }
        } else {
            $plan = $panelizer->plan($width, $height, $formats, $margin, $overlap, $mode === 'individual' ? 'auto' : $direction);
            if ($plan === null) {
                $config->errors[] = $messages->message('panelization.impossible', ['material' => $name], 'format.width');
            }
        }
        if ($mode === 'individual' && $comment === '') {
            $config->errors[] = $messages->message('panelization.comment_required', [], 'panelization.comment');
        }

        $config->panelizationInput = array_filter([
            'direction' => $mode === 'individual' ? null : $direction,
            'panels' => $mode === 'custom' ? $panels : null,
            'overlap' => $overlap,
            'comment' => $comment !== '' ? $comment : null,
        ], static fn ($v) => $v !== null);
        $config->panelization = [
            'required' => true,
            'allowed' => true,
            'mode' => $groupPending ? null : $mode,
            'review' => $mode === 'individual',
            'maxSize' => $maxSize,
            'plan' => $plan,
        ];
        // Hinweis mit dem Plan nur bei automatischer/gewünschter Teilung; individuelle Teilung prüft ein Mitarbeiter
        if ($plan !== null && !$groupPending && $mode !== 'individual') {
            $otherHints[] = $messages->message('panelization.applied', [
                'panels' => $messages->number((float) $plan['panels']),
                'direction' => $messages->text('panelization.direction_' . $plan['direction']),
                'width' => $messages->number((float) $plan['printableWidth']),
                'overlap' => $messages->number((float) $plan['overlap']),
            ], 'panelization');
        }
    }

    /** Summe der nicht bedruckbaren Ränder der gewählten Werte (Zuordnung je Kalkulation/Material vor Optionswert). */
    private function printMargin(NormalizedConfiguration $config, Catalog $catalog): int
    {
        $margin = 0;
        foreach (array_values($config->options) as $valueId) {
            $assignment = $catalog->assignment((string) $config->calculationId, $valueId, (string) $config->materialId);
            $value = $assignment['printMargin'] ?? $catalog->value($valueId)['printMargin'] ?? null;
            $margin += is_numeric($value) ? max(0, (int) $value) : 0;
        }

        return $margin;
    }

    /**
     * Gruppen, die nur bei Übergröße erscheinen, samt Wert, Fehlern und Hinweisen entfernen.
     *
     * @param list<array<string, mixed>> $optionHints
     * @param list<array<string, mixed>> $removedHints
     */
    private function dropOversizeGroups(NormalizedConfiguration $config, Catalog $catalog, array &$optionHints, array &$removedHints): void
    {
        $fields = [];
        foreach ($catalog->groups() as $groupId => $group) {
            if (($group['visibleWhen'] ?? null) !== 'oversize') {
                continue;
            }
            unset($config->options[$groupId]);
            $config->activeGroupIds = array_values(array_diff($config->activeGroupIds, [$groupId]));
            $config->hiddenGroupIds = array_values(array_diff($config->hiddenGroupIds, [$groupId]));
            $config->pendingGroupIds = array_values(array_diff($config->pendingGroupIds, [$groupId]));
            $fields[] = 'options.' . $group['technicalName'];
        }
        if ($fields === []) {
            return;
        }
        $keep = static fn (array $message) => !\in_array($message['field'] ?? null, $fields, true);
        $config->errors = array_values(array_filter($config->errors, $keep));
        $optionHints = array_values(array_filter($optionHints, $keep));
        $removedHints = array_values(array_filter($removedHints, $keep));
    }

    /** Hinweis, wenn die gewählte Produktionszeit unter der empfohlenen Mindestzeit eines gewählten Werts liegt. */
    private function deliveryRecommendation(NormalizedConfiguration $config, Catalog $catalog, Messages $messages): ?array
    {
        if ($config->deliveryValueId === null) {
            return null;
        }
        $days = $catalog->value($config->deliveryValueId)['deliveryDays'] ?? null;
        if (!is_numeric($days)) {
            return null;
        }
        foreach ($config->options as $groupId => $valueId) {
            $value = $catalog->value($valueId);
            $minimum = $value['minDeliveryDays'] ?? null;
            if (is_numeric($minimum) && (int) $days < (int) $minimum) {
                return $messages->message('delivery.below_recommended', [
                    'value' => (string) ($value['name'] ?? ''),
                    'days' => $messages->number((float) $minimum),
                ], 'deliveryValue');
            }
        }

        return null;
    }

    private function perMotifFor(NormalizedConfiguration $config, string $motifMode, int $quantity, bool $up): int
    {
        if ($motifMode === 'split') {
            return $quantity;
        }

        return max(1, $up ? (int) ceil($quantity / $config->motifs) : intdiv($quantity, $config->motifs));
    }

    // ------------------------------------------------------------------------------------------------
    // Lieferzeit
    // ------------------------------------------------------------------------------------------------

    private function normalizeDelivery(NormalizedConfiguration $config, Catalog $catalog, mixed $requested, bool $explicit, Messages $messages): ?array
    {
        $deliveryGroup = null;
        foreach ($catalog->groups() as $groupId => $group) {
            if (($group['type'] ?? '') !== 'delivery') {
                continue;
            }
            $allowed = $this->allowedValues($catalog, (string) $config->calculationId, (string) $config->materialId, $groupId, $catalog->profileRule($groupId, $config->materialId));
            if ($allowed !== []) {
                $deliveryGroup = $groupId;
                $config->deliveryValueIds = $allowed;
                break;
            }
        }
        if ($deliveryGroup === null) {
            return null;
        }

        $available = array_values(array_filter($config->deliveryValueIds, fn (string $v) => $this->deliveryReason($config, $catalog, $v, null, $messages) === null));
        $requestedId = \is_string($requested) ? $catalog->valueIdByName($deliveryGroup, $requested) : null;
        if ($requestedId !== null && \in_array($requestedId, $available, true)) {
            $config->deliveryValueId = $requestedId;

            return null;
        }
        $pool = $available !== [] ? $available : $config->deliveryValueIds;
        $config->deliveryValueId = $this->defaultValue($catalog, (string) $config->calculationId, (string) $config->materialId, $pool, $catalog->profileRule($deliveryGroup, $config->materialId));
        if ($explicit && \is_string($requested)) {
            $old = $requestedId !== null ? ($catalog->value($requestedId)['name'] ?? $requested) : $requested;

            return $messages->message('delivery.reset', ['old' => $old, 'new' => $catalog->value($config->deliveryValueId)['name'] ?? ''], 'deliveryValue');
        }

        return null;
    }

    /** Grund, warum eine Lieferzeit nicht möglich ist (Verfügbarkeitsregeln am Wert), sonst null. */
    private function deliveryReason(NormalizedConfiguration $config, Catalog $catalog, string $valueId, ?int $perMotif, Messages $messages): ?string
    {
        $availability = $catalog->value($valueId)['availability'] ?? null;
        if (!\is_array($availability) || $availability === []) {
            return null;
        }
        $calculation = $catalog->calculation($config->calculationId);
        $quantity = $config->quantity((string) ($calculation['motifMode'] ?? 'multiply'), $perMotif);
        if (!empty($availability['materialIds']) && !\in_array($config->materialId, $availability['materialIds'], true)) {
            return $messages->text('delivery.material', ['material' => $catalog->material($config->materialId)['name'] ?? '']);
        }
        if (isset($availability['maxQuantity']) && $quantity > (int) $availability['maxQuantity']) {
            return $messages->text('delivery.max_quantity', ['limit' => $messages->number((int) $availability['maxQuantity'])]);
        }
        if (isset($availability['maxArea'])) {
            [$width, $height] = $this->dimensions($config, $catalog);
            $area = $width * $height / 1_000_000 * $quantity;
            if ($area > (float) $availability['maxArea'] + 1e-9) {
                return $messages->text('delivery.max_area', ['limit' => $messages->plain((float) $availability['maxArea'])]);
            }
        }

        return null;
    }

    /** @return list<array{value: string, available: bool, date: string|null, reason: string|null}> */
    private function delivery(NormalizedConfiguration $config, Catalog $catalog, CalculationContext $context, Messages $messages): array
    {
        $calendar = new DeliveryCalendar($context);
        $rows = [];
        foreach ($config->deliveryValueIds as $valueId) {
            $value = $catalog->value($valueId);
            $reason = $this->deliveryReason($config, $catalog, $valueId, null, $messages);
            $row = [
                'value' => (string) $value['technicalName'],
                'available' => $reason === null,
                'date' => $reason === null && isset($value['deliveryDays']) ? $calendar->dateFor((int) $value['deliveryDays'])->format('Y-m-d') : null,
                'reason' => $reason,
            ];
            // F3: geschlossene Werktage bis zum Liefertermin (nur wenn es welche gibt, Vertrag: fehlt = keine)
            $closed = $row['date'] !== null ? $calendar->closedDaysFor((int) $value['deliveryDays']) : [];
            if ($closed !== []) {
                $row['closedDays'] = $closed;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    // ------------------------------------------------------------------------------------------------
    // Preis
    // ------------------------------------------------------------------------------------------------

    /**
     * Rechnet eine Seite. `perMotif`/`deliveryValueId` überschreiben die Konfiguration (Matrix, Bestpreis).
     *
     * @return array<string, mixed>|null null = keine passende Preistabelle
     */
    public function price(NormalizedConfiguration $config, Catalog $catalog, CalculationContext $context, string $side, ?int $perMotif = null, ?string $deliveryValueId = null): ?array
    {
        $calculation = $catalog->calculation($config->calculationId) ?? [];
        $material = $catalog->material($config->materialId) ?? [];
        $profile = $catalog->profile();
        $perMotif ??= $config->perMotif;
        $motifMode = (string) ($calculation['motifMode'] ?? 'multiply');
        $quantity = $config->quantity($motifMode, $perMotif);
        $tierQuantity = ($calculation['tierScope'] ?? 'total') === 'per_motif' ? $quantity / max(1, $config->motifs) : (float) $quantity;

        [$width, $height] = $this->dimensions($config, $catalog);
        // Fläche der Position = Länge × Breite × Stück; Mindestfläche/Rundung je Position (areaScope total) oder je Stück
        $rawPieceArea = $width * $height / 1_000_000;
        $areaRules = $this->areaRules($calculation, $material);
        $billedArea = $this->billedArea($areaRules, $width, $height, $quantity);
        $pieceArea = $billedArea / max(1, $quantity); // abgerechnete Fläche je Stück (für Preise je m²)
        $perimeter = 2 * ($width + $height) / 1000;
        $unitAmount = match ($calculation['unit'] ?? 'area') {
            'area' => $pieceArea,
            'length' => max($width, $height) / 1000,
            default => 1.0,
        };
        $measure = static fn (string $basis) => match ($basis) {
            'quantity' => $tierQuantity,
            'total_area' => $pieceArea * $tierQuantity,
            'piece_area' => ($calculation['areaScope'] ?? 'total') === 'piece' ? $pieceArea : $rawPieceArea,
            default => 0.0,
        };
        $lines = [];

        $valueIds = $this->selectedValueIds($config, $deliveryValueId);

        // Preisanteile sammeln
        $components = [];
        $add = static function (array $list, string $source) use (&$components, $side): void {
            foreach ($list as $component) {
                if (!\is_array($component) || !isset($component['type'])) {
                    continue;
                }
                $amount = $component[$side] ?? null;
                if (!is_numeric($amount)) {
                    continue;
                }
                $components[] = ['type' => (string) $component['type'], 'amount' => (float) $amount, 'source' => $source];
            }
        };
        $add(\is_array($calculation['priceComponents'] ?? null) ? $calculation['priceComponents'] : [], 'calculation');
        $add(\is_array($material['priceComponents'] ?? null) ? $material['priceComponents'] : [], 'material');
        if ($side === 'sale') {
            $add(\is_array($profile['priceComponents'] ?? null) ? $profile['priceComponents'] : [], 'profile');
        }
        $baseArea = null;
        foreach ($valueIds as $valueId) {
            $assignment = $catalog->assignment((string) $config->calculationId, $valueId, (string) $config->materialId);
            if ($assignment === null) {
                continue;
            }
            $list = \is_array($assignment['priceComponents'] ?? null) ? $assignment['priceComponents'] : [];
            $tier = Tiers::forSide($assignment['tiers'] ?? null, $calculation['tierBasis'] ?? null, $side);
            $step = $tier !== null ? Tiers::pick($tier, $measure($tier['basis'])) : null;
            $source = 'option:' . ($catalog->value($valueId)['technicalName'] ?? $valueId);
            $primary = null;
            foreach ($list as $index => $component) {
                if (($component['type'] ?? null) === 'base_area') {
                    $primary = $index;
                }
            }
            $primary ??= array_key_first($list);
            foreach ($list as $index => $component) {
                if (!\is_array($component) || !is_numeric($component[$side] ?? null)) {
                    continue;
                }
                $amount = (float) $component[$side];
                if ($step !== null && isset($step['price']) && $index === $primary) {
                    $amount = $step['price'];
                } elseif ($step !== null && isset($step['discount'])) {
                    $amount *= 1 - $step['discount'] / 100;
                }
                if ($component['type'] === 'base_area') {
                    $baseArea = ['amount' => $amount, 'source' => $source];
                    continue;
                }
                $components[] = ['type' => (string) $component['type'], 'amount' => $amount, 'source' => $source, 'valueId' => $valueId];
            }
        }
        $sum = static fn (string $type) => array_sum(array_map(static fn (array $c) => $c['amount'], array_filter($components, static fn (array $c) => $c['type'] === $type)));
        // leere Liste → 1; ein gepflegter Faktor 0 bleibt 0 (nicht still zu 1)
        $factors = array_map(static fn (array $c) => (float) $c['amount'], array_values(array_filter($components, static fn (array $c) => $c['type'] === 'factor')));
        $factor = $factors === [] ? 1.0 : array_product($factors);

        // Kundengruppe (nur VK): %-Aufschlag und eigene VK-Staffeln an Material/Kalkulation (KONZEPT 2c). Eine
        // Gruppenstaffel ersetzt die Basis-VK-Staffel ihrer Ebene; ein daraus bestimmter Satz ist schon der Preis der
        // Gruppe und wird deshalb vorab durch den Gruppenfaktor geteilt – der Aufschlag am Ende hebt das genau auf,
        // während er auf alle übrigen Anteile (Optionen, Rüstkosten, Logistik …) wie bisher wirkt.
        $groupRule = $side === 'sale' ? $catalog->customerGroupRule((string) $config->calculationId, $context->customerGroupId) : null;
        $groupFactor = 1 + (float) ($groupRule['surchargePercent'] ?? 0) / 100;
        $groupMaterial = $side === 'sale' ? $catalog->customerGroupTier('material', $config->materialId, $context->customerGroupId) : null;
        $groupCalculation = $side === 'sale' ? $catalog->customerGroupTier('calculation', $config->calculationId, $context->customerGroupId) : null;

        // Staffel der Kalkulation (Preis ersetzt Materialpreis, Rabatt auf Zwischensumme)
        $calculationTier = $groupCalculation !== null
            ? $groupCalculation['tier']
            : Tiers::forSide($calculation['tiers'] ?? null, $calculation['tierBasis'] ?? null, $side);
        $tierInfo = [
            'key' => 'tierSource',
            'material' => ['source' => $groupMaterial !== null ? 'customerGroup' : 'base', 'id' => $groupMaterial['id'] ?? null, 'from' => null],
            'calculation' => ['source' => $groupCalculation !== null ? 'customerGroup' : 'base', 'id' => $groupCalculation['id'] ?? null, 'from' => null],
            'rate' => null,
            'effectiveRate' => null,
            'surchargeExempt' => false,
        ];

        $marginFloor = null;

        // Preistabelle (ersetzt Satz × Fläche)
        $tablePiece = null;
        $tables = self::activePriceTables($calculation);
        if ($tables !== []) {
            $table = $this->matchPriceTable($tables, (string) $config->materialId, $valueIds);
            if ($table === null) {
                return null;
            }
            $row = $this->priceTableRow($table, $tierQuantity, $side);
            if ($row === null) {
                return null;
            }
            $tablePiece = ($table['priceType'] ?? 'piece') === 'total' ? $row['price'] / max(1, $row['quantity']) : $row['price'];
            $lines[] = ['key' => 'priceTable', 'table' => $table['name'] ?? ($table['id'] ?? null), 'rowQuantity' => $row['quantity'], 'piece' => $tablePiece];
        }

        // Materialpreis bzw. base_area
        if ($baseArea !== null) {
            $rate = $baseArea['amount'];
            $lines[] = ['key' => 'baseArea', 'source' => $baseArea['source'], 'amount' => $rate];
            $tierInfo['material'] = ['source' => 'baseArea', 'id' => null, 'from' => null];
        } else {
            $rate = (float) ($side === 'sale' ? ($material['priceSale'] ?? 0) : ($material['pricePurchase'] ?? 0));
            $materialTier = Tiers::forSide($material['tiers'] ?? null, $material['tierBasis'] ?? $calculation['tierBasis'] ?? null, $side);
            $rateFromGroup = false;
            if ($groupMaterial !== null) {
                // Gruppenstaffel am Material ersetzt VK je Einheit (falls gepflegt) und die VK-Staffel des Materials
                if ($groupMaterial['priceSale'] !== null) {
                    $rate = $groupMaterial['priceSale'];
                    $rateFromGroup = true;
                }
                $materialTier = $groupMaterial['tier'];
            }
            $usesCalculationTier = $materialTier === null && $calculationTier !== null && isset($calculationTier['steps'][0]['price']);
            $tier = $materialTier ?? ($usesCalculationTier ? $calculationTier : null);
            if ($tier !== null) {
                $step = Tiers::pick($tier, $measure($tier['basis']));
                $level = $usesCalculationTier ? 'calculation' : 'material';
                $tierInfo[$level]['from'] = $step['from'] ?? null;
                if ($step !== null && isset($step['price'])) {
                    $rate = $step['price'];
                    $rateFromGroup = $usesCalculationTier ? $groupCalculation !== null : $groupMaterial !== null;
                } elseif ($step !== null && isset($step['discount'])) {
                    $rate *= 1 - $step['discount'] / 100;
                }
            }
            $lines[] = ['key' => 'material', 'amount' => $rate];
            if ($rateFromGroup) {
                $tierInfo['rate'] = $rate;
                $tierInfo['surchargeExempt'] = true;
                // Untergrenze (KONZEPT 3.5a Punkt 4): Gruppensatz nie unter EK ÷ (1 − Mindestmarge) derselben Stufe;
                // ohne EK keine Untergrenze. Schaltbar (`minMarginFloorActive`, Vorgabe aus): aus = nur zeigen, wo sie
                // greifen würde (`below`), nichts anheben. Nur intern (Admin-Rechenweg mit EK-Recht), nie im Schnappschuss.
                $thresholds = MarginGuard::thresholds($calculation, $context);
                $purchaseRate = $this->purchaseRate($calculation, $material, $measure);
                $floor = MarginGuard::floor($purchaseRate, $thresholds['minMargin']);
                $marginFloor = [
                    'purchaseRate' => $purchaseRate,
                    'minMargin' => $thresholds['minMargin'],
                    'minSource' => $thresholds['minSource'],
                    'floor' => $floor !== null ? round($floor, 6) : null,
                    'active' => $context->minMarginFloorActive,
                    'below' => $floor !== null && $rate < $floor - 1e-9,
                ];
                $marginFloor['applied'] = $marginFloor['active'] && $marginFloor['below'];
                if ($marginFloor['applied']) {
                    $rate = $floor;
                }
                if ($groupFactor > 0) {
                    $rate /= $groupFactor;
                }
                $tierInfo['effectiveRate'] = round($rate, 6);
            }
        }

        $perArea = $sum('per_area');
        if ($tablePiece !== null) {
            $piece = $tablePiece + $perArea * $factor * $pieceArea;
        } else {
            $piece = ($rate + $perArea) * $factor * $unitAmount;
        }
        // per_area_net: € je m² der tatsächlichen Fläche je Stück (ohne Mindestfläche/Rundung), z. B. Durchschneiden (E-F5)
        $piece += $sum('per_area_net') * $rawPieceArea;
        $piece += $sum('per_piece') + $perimeter * $sum('per_perimeter');
        // Bohrungen (I8): € je Bohrung × Bohrungen je Stück (0, solange die Zahl aus der Datei fehlt)
        if ($config->holesPerPiece > 0) {
            $piece += $config->holesPerPiece * $sum('per_hole');
            $lines[] = ['key' => 'holes', 'perPiece' => $config->holesPerPiece, 'amount' => $sum('per_hole')];
        }
        $setup = (float) ($side === 'sale' ? ($calculation['setupPriceSale'] ?? 0) : ($calculation['setupPricePurchase'] ?? 0));
        $subtotal = $piece * $quantity + $config->motifs * $sum('per_motif') + $setup + $sum('per_order');

        $discount = 0.0;
        if ($calculationTier !== null && !isset($calculationTier['steps'][0]['price'])) {
            // Gruppenstaffel mit Basis Gesamtpreis: Schwellen in Preisen der Gruppe (Zwischensumme × Gruppenfaktor)
            $value = $calculationTier['basis'] === 'total_price' ? $subtotal * ($groupCalculation !== null ? $groupFactor : 1.0) : $measure($calculationTier['basis']);
            $step = Tiers::pick($calculationTier, $value);
            $discount = (float) ($step['discount'] ?? 0);
            $tierInfo['calculation']['from'] = $step['from'] ?? null;
        }
        $subtotal *= 1 - $discount / 100;
        $percent = $sum('percent');
        $subtotal *= 1 + $percent / 100;
        $surcharge = 0.0;
        if ($side === 'sale') {
            $surcharge = (float) ($profile['surchargePercent'] ?? 0) + $config->profileMaterialSurcharge;
            $subtotal *= 1 + $surcharge / 100;
        }
        // Pauschalen je Position (per_order, z. B. Daten-Check) mit denselben Faktoren wie in der Zwischensumme; beim VK
        // kommen sie nach dem Mindestpreis dazu (Vertrag 20.12.2026, A3), beim EK bleiben sie wie bisher darin
        $flatFactor = (1 - $discount / 100) * (1 + $percent / 100) * (1 + $surcharge / 100);
        $orderFlat = $side === 'sale' ? $sum('per_order') * $flatFactor : 0.0;
        // F4: dieselben Pauschalen einzeln (je Optionswert bzw. Kalkulation/Material/Profil) für den Preisaufbau im Shop
        $orderFlats = [];
        if ($side === 'sale') {
            foreach ($components as $component) {
                if ($component['type'] === 'per_order') {
                    $orderFlats[] = ['valueId' => $component['valueId'] ?? null, 'amount' => $component['amount'] * $flatFactor];
                }
            }
        }

        // Logistikanteil (KONZEPT 3d): nur VK, nach Profil-Aufschlag, vor Mindestpreis; unsichtbar für den Kunden
        $logisticsLines = [];
        $logisticsAmount = 0.0;
        if ($side === 'sale') {
            $rules = Logistics::effectiveRules($catalog, (string) $config->calculationId, (string) $config->materialId, $valueIds, $context->now);
            if ($rules !== []) {
                $goodsPurchase = 0.0;
                foreach ($rules as $rule) {
                    if (($rule['form'] ?? null) === 'percent') {
                        // Basis = Waren-EK der Position (Entscheidung 3d.8 Nr. 1); ohne EK wirkt die Regel nicht
                        $goodsPurchase = (float) ($this->price($config, $catalog, $context, 'purchase', $perMotif, $deliveryValueId)['subtotal'] ?? 0);
                        break;
                    }
                }
                $measures = [
                    'longestSide' => (float) max($width, $height),
                    'billedArea' => $billedArea,
                    'quantity' => (float) $quantity,
                    'goodsPurchase' => $goodsPurchase,
                ];
                foreach ($rules as $rule) {
                    $override = ($rule['minimumScope'] ?? null) === 'order' ? ($this->logisticsOverrides[(string) ($rule['id'] ?? '')] ?? null) : null;
                    $line = Logistics::line($rule, $measures, $override);
                    if (($rule['optionValueId'] ?? null) !== null) {
                        $group = $catalog->group($catalog->value($rule['optionValueId'])['optionGroupId'] ?? null);
                        $line['groupScope'] = (string) ($group['scope'] ?? 'position');
                    }
                    $logisticsLines[] = $line;
                    $logisticsAmount += $line['amount'];
                }
            }
        }
        $goodsSubtotal = $subtotal;
        $subtotal += $logisticsAmount;

        $minimumSource = 'base';
        if ($side === 'sale') {
            $baseMinimum = (float) ($material['minimumPriceSale'] ?? $calculation['minimumPriceSale'] ?? 0);
            if (($groupRule['minimumPriceSale'] ?? null) !== null) {
                // Mindestpreis der Kundengruppe ist schon ihr Preis: vorab durch den Gruppenfaktor teilen, der Aufschlag
                // am Ende hebt das genau auf (wie beim Gruppensatz, KONZEPT 2c)
                $baseMinimum = $groupFactor > 0 ? (float) $groupRule['minimumPriceSale'] / $groupFactor : (float) $groupRule['minimumPriceSale'];
                $minimumSource = 'customerGroup';
            }
            $minimum = max($baseMinimum, (float) ($profile['minimumPriceSale'] ?? 0));
        } else {
            $minimum = (float) ($material['minimumPricePurchase'] ?? $calculation['minimumPricePurchase'] ?? 0);
        }
        $goods = $subtotal - $orderFlat;
        $minimumApplied = $minimum > $goods + 1e-9;
        $total = max($minimum, $goods) + $orderFlat;
        // greift der Mindestpreis, steckt der Logistikanteil anteilig darin (Pauschalen liegen außerhalb)
        $logisticsInTotal = $goods > 0 ? max($minimum, $goods) * $logisticsAmount / $goods : 0.0;

        $customerGroupPercent = 0.0;
        $rounding = null;
        if ($groupRule !== null) {
            $customerGroupPercent = $groupRule['surchargePercent'];
            $rounding = $groupRule['priceRounding'] ?? (isset($calculation['priceRounding']) ? (float) $calculation['priceRounding'] : null);
            $total *= 1 + $customerGroupPercent / 100;
            $minimum *= 1 + $customerGroupPercent / 100;
            $orderFlat *= 1 + $customerGroupPercent / 100;
            foreach ($orderFlats as $i => $flat) {
                $orderFlats[$i]['amount'] *= 1 + $customerGroupPercent / 100;
            }
            $logisticsInTotal *= 1 + $customerGroupPercent / 100;
        }
        // Basiswährung → Währung des Verkaufskanals (beide Seiten, damit Deckungsbeitrag in einer Währung bleibt)
        $total *= $context->currencyFactor;
        $minimum *= $context->currencyFactor;
        $orderFlat *= $context->currencyFactor;
        foreach ($orderFlats as $i => $flat) {
            $orderFlats[$i]['amount'] *= $context->currencyFactor;
        }
        $total = self::roundPrice($total, $rounding);
        $floor = round($minimum + $orderFlat, 2);
        if ($minimumApplied && $rounding !== null && $rounding > 0 && $total + 0.005 < $floor) {
            // Endpreis-Rundung (z. B. auf ganze Euro) darf nicht unter Mindestpreis + Pauschalen führen: auf den nächsten
            // Rundungsschritt aufrunden (die normale Cent-Rundung des Mindestpreises selbst bleibt)
            $total = round(ceil($floor / $rounding - 1e-9) * $rounding, 2);
        }
        // Gesamtpreis bleibt exakt (Entscheidung 09.11.2026): kein „Stückpreis auf Cent × Menge“, weil das große Auflagen
        // mit kleinen Stückpreisen spürbar verteuert (300 Flyer 35,00 € → 36,00 €); der Stückpreis ist nur Anzeige
        $logistics = $logisticsLines === [] ? null : [
            'amount' => round($logisticsAmount, 6),
            'goodsSubtotal' => round($goodsSubtotal, 6),
            'sale' => round($logisticsInTotal, 2),
            'sharePercent' => $total > 0 ? round($logisticsInTotal / $total * 100, 2) : 0.0,
            'lines' => $logisticsLines,
        ];

        return [
            'side' => $side,
            'total' => $total,
            'quantity' => $quantity,
            'perMotif' => $perMotif,
            // Flächenwerte (auch für eigene Formeln und spätere Plugins, z. B. Versand nach Format)
            'pieceArea' => round($pieceArea, 6),
            'rawPieceArea' => round($rawPieceArea, 6),
            'area' => round($rawPieceArea * $quantity, 6),
            'billedArea' => round($billedArea, 6),
            'minArea' => isset($areaRules['minArea']) ? (float) $areaRules['minArea'] : null,
            'areaRounding' => isset($areaRules['areaRounding']) ? (float) $areaRules['areaRounding'] : null,
            'areaScope' => (string) ($calculation['areaScope'] ?? 'total'),
            // Gewicht (kg) aus Gewicht je m² des Materials × tatsächliche Fläche – für Versand-/Verpackungskosten
            'weight' => isset($material['weightPerSqm']) ? [
                'perSqm' => (float) $material['weightPerSqm'],
                'piece' => round($rawPieceArea * (float) $material['weightPerSqm'], 4),
                'total' => round($rawPieceArea * (float) $material['weightPerSqm'] * $quantity, 4),
            ] : null,
            'perimeter' => round($perimeter, 6),
            'width' => $width,
            'height' => $height,
            'minimumApplied' => $minimumApplied,
            'minimumDisplayed' => round($minimum, 2),
            // Pauschalen je Position einzeln (nur VK, F4); Summe = orderFlat
            'orderFlats' => $orderFlats,
            // Zwischensumme vor Mindestpreis (VK inkl. Logistik); EK-Seite = Waren-EK für Logistik `percent`
            'subtotal' => round($subtotal, 6),
            // nur intern (Admin-Rechenweg, Logistik-Schnappschuss) – CalculationResult gibt es nie nach außen
            'logistics' => $logistics,
            // nur intern (Admin-Rechenweg mit EK-Recht): Untergrenze des Kundengruppen-Satzes, null = kein Gruppensatz
            'marginFloor' => $marginFloor,
            'lines' => array_merge($lines, [
                ['key' => 'components', 'items' => $components],
                ['key' => 'piece', 'amount' => round($piece, 6)],
                ['key' => 'setup', 'amount' => $setup],
                ['key' => 'tierDiscountPercent', 'amount' => $discount],
                ['key' => 'percent', 'amount' => $percent],
                ['key' => 'profileSurchargePercent', 'amount' => $surcharge],
                ['key' => 'subtotal', 'amount' => round($subtotal, 6)],
                ['key' => 'orderFlat', 'amount' => round($orderFlat, 6)],
                ['key' => 'minimum', 'amount' => $minimum],
                ['key' => 'minimumSource', 'source' => $minimumSource],
                ['key' => 'customerGroupPercent', 'amount' => $customerGroupPercent],
            ], $side === 'sale' ? [$tierInfo] : []),
        ];
    }

    /**
     * EK je Einheit des Materials an der Stelle der Konfiguration, wie die EK-Seite von price() ihn bestimmt:
     * Material-EK-Staffel, sonst EK-Preisstaffel der Kalkulation, sonst `pricePurchase`. null = kein EK gepflegt.
     *
     * @param array<string, mixed> $calculation
     * @param array<string, mixed> $material
     * @param \Closure(string): float $measure Messwert je Staffelbasis
     */
    private function purchaseRate(array $calculation, array $material, \Closure $measure): ?float
    {
        [$base, $tier] = self::purchaseTier($calculation, $material);

        return $tier !== null ? MarginGuard::rateAt($base, $tier, $measure($tier['basis'])) : $base;
    }

    /**
     * Grundsatz und Staffel der EK-Seite (Material vor Kalkulations-Preisstaffel).
     *
     * @param array<string, mixed> $calculation
     * @param array<string, mixed> $material
     *
     * @return array{0: ?float, 1: array{basis: string, steps: list<array{from: float, price?: float, discount?: float}>}|null}
     */
    private static function purchaseTier(array $calculation, array $material): array
    {
        $base = is_numeric($material['pricePurchase'] ?? null) ? (float) $material['pricePurchase'] : null;
        $tier = Tiers::forSide($material['tiers'] ?? null, $material['tierBasis'] ?? $calculation['tierBasis'] ?? null, 'purchase');
        if ($tier === null) {
            $calculationTier = Tiers::forSide($calculation['tiers'] ?? null, $calculation['tierBasis'] ?? null, 'purchase');
            $tier = $calculationTier !== null && isset($calculationTier['steps'][0]['price']) ? $calculationTier : null;
        }

        return [$base, $tier];
    }

    /**
     * Margenprüfung je Staffelstufe für den Admin-Testrechner (KONZEPT 3.5a Punkte 1 und 3): EK, VK, Marge, Ampel und
     * VK-Vorschlag je Stufe über die Vereinigung der EK- und VK-Stufen des Materialsatzes, dazu der Satz der
     * Kundengruppe des Kontexts mit Untergrenze. Enthält EK – nur mit EK-Recht ausgeben (KONZEPT 3b).
     *
     * @return array<string, mixed>|null null = Konfiguration ungültig
     */
    public function marginCheck(NormalizedConfiguration $config, Catalog $catalog, CalculationContext $context): ?array
    {
        if (!$config->isValid()) {
            return null;
        }
        $calculation = $catalog->calculation($config->calculationId) ?? [];
        $material = $catalog->material($config->materialId) ?? [];
        $thresholds = MarginGuard::thresholds($calculation, $context);
        $head = $thresholds + ['floorActive' => $context->minMarginFloorActive, 'level' => 'material'];

        // Satz aus Optionszuordnung (base_area) oder Preistabelle: kein Materialsatz, keine Prüfung je Stufe
        $sale = $this->price($config, $catalog, $context, 'sale');
        foreach ($sale['lines'] ?? [] as $line) {
            if (\in_array($line['key'] ?? null, ['baseArea', 'priceTable'], true)) {
                return $head + ['level' => $line['key'], 'basis' => null, 'basisMismatch' => null, 'tiers' => []];
            }
        }

        $measure = $this->measureFor($config, $catalog, $calculation, $material);
        [$purchaseBase, $purchaseTier] = self::purchaseTier($calculation, $material);
        $saleBase = is_numeric($material['priceSale'] ?? null) ? (float) $material['priceSale'] : null;
        $materialSaleTier = Tiers::forSide($material['tiers'] ?? null, $material['tierBasis'] ?? $calculation['tierBasis'] ?? null, 'sale');
        $saleTier = $materialSaleTier;
        if ($saleTier === null) {
            $calculationTier = Tiers::forSide($calculation['tiers'] ?? null, $calculation['tierBasis'] ?? null, 'sale');
            if ($calculationTier !== null && isset($calculationTier['steps'][0]['price'])) {
                $saleTier = $calculationTier;
                $head['level'] = 'calculation';
            }
        }

        $group = null;
        $groupMaterial = $catalog->customerGroupTier('material', $config->materialId, $context->customerGroupId);
        $groupCalculation = $catalog->customerGroupTier('calculation', $config->calculationId, $context->customerGroupId);
        if ($groupMaterial !== null) {
            $group = ['rate' => $groupMaterial['priceSale'], 'fallback' => $saleBase, 'tier' => $groupMaterial['tier']];
        } elseif ($materialSaleTier === null && isset($groupCalculation['tier']['steps'][0]['price'])) {
            // wie price(): Preisstaffel der Gruppe an der Kalkulation ersetzt den Materialpreis, wenn das Material keine Staffel hat
            $group = ['rate' => null, 'fallback' => $saleBase, 'tier' => $groupCalculation['tier']];
            $head['level'] = 'calculation';
        }
        $basis = $saleTier['basis'] ?? $purchaseTier['basis'] ?? $group['tier']['basis'] ?? null;
        $current = $basis !== null ? $measure($basis) : null;

        return $head + MarginGuard::tierCheck($purchaseBase, $purchaseTier, $saleBase, $saleTier, $group, $thresholds, $current);
    }

    /**
     * Messwert je Staffelbasis wie in price() (Stückzahl, Gesamtfläche, Fläche je Stück).
     *
     * @param array<string, mixed> $calculation
     * @param array<string, mixed> $material
     *
     * @return \Closure(string): float
     */
    private function measureFor(NormalizedConfiguration $config, Catalog $catalog, array $calculation, array $material): \Closure
    {
        $motifMode = (string) ($calculation['motifMode'] ?? 'multiply');
        $quantity = $config->quantity($motifMode, $config->perMotif);
        $tierQuantity = ($calculation['tierScope'] ?? 'total') === 'per_motif' ? $quantity / max(1, $config->motifs) : (float) $quantity;
        [$width, $height] = $this->dimensions($config, $catalog);
        $rawPieceArea = $width * $height / 1_000_000;
        $pieceArea = $this->billedArea($this->areaRules($calculation, $material), $width, $height, $quantity) / max(1, $quantity);

        return static fn (string $basis) => match ($basis) {
            'quantity' => $tierQuantity,
            'total_area' => $pieceArea * $tierQuantity,
            'piece_area' => ($calculation['areaScope'] ?? 'total') === 'piece' ? $pieceArea : $rawPieceArea,
            default => 0.0,
        };
    }

    /**
     * Produktionszeit-Aufschlag im Endpreis (KONZEPT 3d.5): Preis mit gewählter Lieferzeit − Preis mit der
     * Standard-Lieferzeit, beide ohne Logistikanteil. 0 bei Standard oder ohne Lieferzeit-Gruppe.
     *
     * @param array<string, mixed> $sale
     */
    private function productionTime(NormalizedConfiguration $config, Catalog $catalog, CalculationContext $context, array $sale): ?float
    {
        if ($config->deliveryValueId === null || $config->deliveryValueIds === []) {
            return 0.0;
        }
        $groupId = (string) ($catalog->value($config->deliveryValueId)['optionGroupId'] ?? '');
        $standard = $this->defaultValue($catalog, (string) $config->calculationId, (string) $config->materialId, $config->deliveryValueIds, $catalog->profileRule($groupId, $config->materialId));
        if ($standard === $config->deliveryValueId) {
            return 0.0;
        }
        $standardPrice = $this->price($config, $catalog, $context, 'sale', null, $standard);
        if ($standardPrice === null) {
            return null;
        }
        $withoutLogistics = static fn (array $price) => (float) $price['total'] - (float) ($price['logistics']['sale'] ?? 0);

        return round($withoutLogistics($sale) - $withoutLogistics($standardPrice), 2);
    }

    public static function roundPrice(float $amount, ?float $step): float
    {
        if ($step !== null && $step > 0) {
            return round(round($amount / $step) * $step, 2);
        }

        return round($amount + 1e-9, 2);
    }

    /** @return array{0: float, 1: float} Breite/Höhe in mm inkl. Formatzugaben der gewählten Werte */
    public function dimensions(NormalizedConfiguration $config, Catalog $catalog): array
    {
        $width = (float) $config->width;
        $height = (float) $config->height;
        $values = array_values($config->options);
        if ($config->deliveryValueId !== null) {
            $values[] = $config->deliveryValueId;
        }
        $widthAdd = 0.0;
        $heightAdd = 0.0;
        foreach ($values as $valueId) {
            $value = $catalog->value($valueId) ?? [];
            $width *= (float) ($value['widthFactor'] ?? 1) ?: 1.0;
            $height *= (float) ($value['heightFactor'] ?? 1) ?: 1.0;
            $widthAdd += (float) ($value['widthAdd'] ?? 0);
            $heightAdd += (float) ($value['heightAdd'] ?? 0);
        }

        return [$width + $widthAdd, $height + $heightAdd];
    }

    /**
     * Flächenregeln: Mindestfläche und Flächenrundung des Materials überschreiben die der Kalkulation
     * (Folie A ab 1 m², Folie B ab 0,5 m²); Bezug (areaScope) kommt aus der Kalkulation.
     *
     * @param array<string, mixed>|null $calculation
     * @param array<string, mixed>|null $material
     *
     * @return array{minArea: mixed, areaRounding: mixed, areaScope: string}
     */
    public function areaRules(?array $calculation, ?array $material): array
    {
        return [
            'minArea' => $material['minArea'] ?? $calculation['minArea'] ?? null,
            'areaRounding' => $material['areaRounding'] ?? $calculation['areaRounding'] ?? null,
            'areaScope' => (string) ($calculation['areaScope'] ?? 'total'),
        ];
    }

    /**
     * Abgerechnete Fläche der Position in m².
     * areaScope `total` (Standard): Gesamtfläche L × B × Stück, aufgerundet auf `areaRounding`, mindestens `minArea`
     * (Folie: bis 1 m² gleicher Preis, darüber in Schritten). areaScope `piece`: dasselbe je Stück, dann × Stück.
     *
     * @param array<string, mixed>|null $rules Flächenregeln aus areaRules()
     */
    public function billedArea(?array $rules, float $width, float $height, int $quantity): float
    {
        if (($rules['areaScope'] ?? 'total') === 'piece') {
            return $this->pieceArea($rules, $width, $height) * $quantity;
        }

        return self::roundArea($width * $height / 1_000_000 * $quantity, $rules);
    }

    /**
     * Gemeinsame Flächenrundung für beide Bezüge (Position und Stück): auf `areaRounding` aufrunden, mindestens `minArea`.
     * Vor dem Aufrunden wird auf 9 Stellen gerundet, damit Fließkomma-Reste an der Schwelle (1,3 / 0,1 = 12,999…)
     * nicht einen Schritt zu viel ergeben – eine Fläche genau auf der Schwelle bleibt auf der Schwelle.
     *
     * @param array<string, mixed>|null $rules Flächenregeln aus areaRules()
     */
    public static function roundArea(float $area, ?array $rules): float
    {
        $rounding = (float) ($rules['areaRounding'] ?? 0);
        if ($rounding > 0) {
            $area = round(ceil(round($area / $rounding, 9)) * $rounding, 9);
        }

        return max((float) ($rules['minArea'] ?? 0), $area);
    }

    /**
     * Abgerechnete Fläche je Stück bei areaScope `piece`.
     *
     * @param array<string, mixed>|null $rules Flächenregeln aus areaRules()
     */
    public function pieceArea(?array $rules, float $width, float $height): float
    {
        return self::roundArea($width * $height / 1_000_000, $rules);
    }

    /**
     * Gewählte Werte, die Preise tragen: Optionen + Lieferzeit (ggf. überschrieben, Matrix) + Festformat.
     * Dieselbe Quelle für price() und bestPrice().
     *
     * @return list<string>
     */
    private function selectedValueIds(NormalizedConfiguration $config, ?string $deliveryValueId = null): array
    {
        $valueIds = array_values($config->options);
        $deliveryValueId ??= $config->deliveryValueId;
        if ($deliveryValueId !== null) {
            $valueIds[] = $deliveryValueId;
        }
        if ($config->formatValueId !== null) {
            $valueIds[] = $config->formatValueId;
        }

        return $valueIds;
    }

    /**
     * Aktive Preistabellen der Kalkulation (inaktive zählen weder für den Preis noch für den Bestpreis).
     *
     * @param array<string, mixed> $calculation
     *
     * @return list<array<string, mixed>>
     */
    private static function activePriceTables(array $calculation): array
    {
        return array_values(array_filter($calculation['priceTables'] ?? [], static fn (array $t) => ($t['active'] ?? true) !== false));
    }

    /**
     * Spezifischste passende Preistabelle: alle Schlüsselwerte gewählt; mehr Schlüssel und Material vor ohne.
     *
     * @param list<array<string, mixed>> $tables
     * @param list<string>               $valueIds
     *
     * @return array<string, mixed>|null
     */
    private function matchPriceTable(array $tables, string $materialId, array $valueIds): ?array
    {
        $best = null;
        $bestScore = -1;
        foreach ($tables as $table) {
            if (($table['materialId'] ?? null) !== null && $table['materialId'] !== $materialId) {
                continue;
            }
            $keys = $table['optionValueIds'] ?? [];
            if (array_diff($keys, $valueIds) !== []) {
                continue;
            }
            $score = \count($keys) * 2 + (($table['materialId'] ?? null) !== null ? 1 : 0);
            if ($score > $bestScore || ($score === $bestScore && ($table['position'] ?? 0) < ($best['position'] ?? 0))) {
                $best = $table;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * Zeile für die Menge: letzte Zeile mit quantity ≤ Menge, unter der ersten Zeile die erste.
     *
     * @param array<string, mixed> $table
     *
     * @return array{quantity: int, price: float}|null
     */
    private function priceTableRow(array $table, float $quantity, string $side): ?array
    {
        $rows = array_values(array_filter($table['rows'] ?? [], static fn (array $r) => is_numeric($r[$side === 'sale' ? 'priceSale' : 'pricePurchase'] ?? null)));
        if ($rows === []) {
            return null;
        }
        usort($rows, static fn (array $a, array $b) => $a['quantity'] <=> $b['quantity']);
        $found = $rows[0];
        foreach ($rows as $row) {
            if ($row['quantity'] <= $quantity + 1e-9) {
                $found = $row;
            }
        }

        return ['quantity' => (int) $found['quantity'], 'price' => (float) $found[$side === 'sale' ? 'priceSale' : 'pricePurchase']];
    }

    // ------------------------------------------------------------------------------------------------
    // Bestpreis und Matrix
    // ------------------------------------------------------------------------------------------------

    /**
     * Bestpreisregel (PRODUKTBEISPIELE Lücke 6): kostet eine größere Menge an einer Staffelschwelle weniger?
     *
     * @param array<string, mixed> $sale
     *
     * @return array{perMotif: int, quantity: int, total: float}|null
     */
    private function bestPrice(NormalizedConfiguration $config, Catalog $catalog, CalculationContext $context, array $sale): ?array
    {
        $calculation = $catalog->calculation($config->calculationId) ?? [];
        if (($calculation['bestPriceMode'] ?? 'hint') === 'none') {
            return null;
        }
        $motifMode = (string) ($calculation['motifMode'] ?? 'multiply');
        $perMotifScope = ($calculation['tierScope'] ?? 'total') === 'per_motif';
        $pieceArea = (float) $sale['pieceArea'];
        $material = $catalog->material($config->materialId) ?? [];

        $thresholds = $this->bestPriceThresholds($config, $catalog, $context->customerGroupId);
        if ($thresholds === []) {
            return null;
        }

        $current = (float) $sale['total'];
        $limits = $this->limits($catalog, $calculation, $material);
        $best = null;
        $candidates = [];
        foreach ($thresholds as [$basis, $from]) {
            $measureQuantity = $basis === 'total_area' ? (int) ceil($from / max($pieceArea, 1e-9) - 1e-9) : (int) ceil($from - 1e-9);
            // Messmenge → Stück je Motiv
            if ($motifMode === 'split') {
                $perMotif = $perMotifScope ? $measureQuantity * $config->motifs : $measureQuantity;
            } else {
                $perMotif = $perMotifScope ? $measureQuantity : (int) ceil($measureQuantity / $config->motifs);
            }
            if ($perMotif <= $config->perMotif) {
                continue;
            }
            $candidates[$perMotif] = true;
        }
        ksort($candidates);
        $messages = new Messages($context->language);
        foreach (array_keys($candidates) as $perMotif) {
            $quantity = $config->quantity($motifMode, $perMotif);
            if ($quantity > min($limits['maxQuantity'] ?? self::HARD_MAX_QUANTITY, self::HARD_MAX_QUANTITY)) {
                continue;
            }
            // die größere Menge muss mit der gewählten Lieferzeit lieferbar sein (Verfügbarkeit nach Menge/Fläche)
            if ($config->deliveryValueId !== null && $this->deliveryReason($config, $catalog, $config->deliveryValueId, $perMotif, $messages) !== null) {
                continue;
            }
            $price = $this->price($config, $catalog, $context, 'sale', $perMotif);
            if ($price === null) {
                continue;
            }
            if ($price['total'] < $current - 0.004 && ($best === null || $price['total'] < $best['total'])) {
                $best = ['perMotif' => $perMotif, 'quantity' => $quantity, 'total' => $price['total']];
            }
        }

        return $best;
    }

    /**
     * Staffelschwellen für die Bestpreisregel – aus denselben Quellen wie price(): Material, Kalkulation, alle gewählten
     * Werte (Optionen, Lieferzeit, Festformat) und nur aktive Preistabellen. Nur Basis Menge oder Gesamtfläche.
     *
     * @return list<array{0: string, 1: float}> [basis, from]
     */
    public function bestPriceThresholds(NormalizedConfiguration $config, Catalog $catalog, ?string $customerGroupId = null): array
    {
        $calculation = $catalog->calculation($config->calculationId) ?? [];
        $material = $catalog->material($config->materialId) ?? [];
        $groupMaterial = $catalog->customerGroupTier('material', $config->materialId, $customerGroupId);
        $groupCalculation = $catalog->customerGroupTier('calculation', $config->calculationId, $customerGroupId);
        $thresholds = [];
        $collect = static function (?array $tier) use (&$thresholds): void {
            if ($tier === null || !\in_array($tier['basis'], ['quantity', 'total_area'], true)) {
                return;
            }
            foreach ($tier['steps'] as $step) {
                $thresholds[] = [$tier['basis'], $step['from']];
            }
        };
        // Gruppenstaffel (KONZEPT 2c) ersetzt die Basis-VK-Staffel ihrer Ebene – auch für die Bestpreis-Schwellen
        $collect($groupMaterial !== null ? $groupMaterial['tier'] : Tiers::forSide($material['tiers'] ?? null, $material['tierBasis'] ?? $calculation['tierBasis'] ?? null, 'sale'));
        $collect($groupCalculation !== null ? $groupCalculation['tier'] : Tiers::forSide($calculation['tiers'] ?? null, $calculation['tierBasis'] ?? null, 'sale'));
        foreach ($this->selectedValueIds($config) as $valueId) {
            $assignment = $catalog->assignment((string) $config->calculationId, $valueId, (string) $config->materialId);
            $collect(Tiers::forSide($assignment['tiers'] ?? null, $calculation['tierBasis'] ?? null, 'sale'));
        }
        foreach (self::activePriceTables($calculation) as $table) {
            foreach ($table['rows'] ?? [] as $row) {
                $thresholds[] = ['quantity', (float) $row['quantity']];
            }
        }

        return $thresholds;
    }

    /**
     * Preismatrix Menge × Lieferzeit (geführte Darstellung). `quantity` = Stück je Motiv (bei `split` Gesamtmenge).
     *
     * @return list<array{quantity: int, delivery: string, total: float|null}>
     */
    private function matrix(NormalizedConfiguration $config, Catalog $catalog, CalculationContext $context, Messages $messages): array
    {
        $profile = $catalog->profile();
        $calculation = $catalog->calculation($config->calculationId) ?? [];
        $steps = $profile['quantitySteps'] ?? null;
        if (!\is_array($steps) || $steps === []) {
            $steps = $calculation['quantitySteps'] ?? [1, 2, 5, 10, 25, 50, 100];
        }
        $rows = [];
        foreach ($steps as $step) {
            $perMotif = max(1, (int) $step);
            foreach ($config->deliveryValueIds !== [] ? $config->deliveryValueIds : [null] as $valueId) {
                $total = null;
                if ($valueId === null || $this->deliveryReason($config, $catalog, $valueId, $perMotif, $messages) === null) {
                    $price = $this->price($config, $catalog, $context, 'sale', $perMotif, $valueId);
                    $total = $price['total'] ?? null;
                }
                $rows[] = [
                    'quantity' => $perMotif,
                    'delivery' => $valueId !== null ? (string) ($catalog->value($valueId)['technicalName'] ?? '') : '',
                    'total' => $total,
                ];
            }
        }

        return $rows;
    }
}
