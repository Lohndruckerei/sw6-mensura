<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

/**
 * Texte zu den festen `code`s des Vertrags (docs/contract/README.md Regel 5), de und en.
 * Das Frontend entscheidet nach `code`; der Text ist nur zur Anzeige.
 */
final class Messages
{
    private const TEXTS = [
        'de' => [
            'product.not_configurable' => 'Dieses Produkt ist nicht konfigurierbar',
            'cart.configuration_required' => 'Bitte zuerst im Konfigurator auf der Produktseite Material, Maße und Ausführung wählen',
            'material.reset' => 'Das gewählte Material gibt es hier nicht – jetzt „{new}“',
            'material.unavailable' => 'Für dieses Produkt ist kein Material verfügbar',
            'format.width_min' => '{material}: Breite mindestens {limit} mm',
            'format.width_max' => '{material}: Breite höchstens {limit} mm',
            'format.height_min' => '{material}: Höhe mindestens {limit} mm',
            'format.height_max' => '{material}: Höhe höchstens {limit} mm',
            'format.fixed_required' => 'Bitte ein Format aus der Liste wählen',
            'format.value_reset' => 'Das gewählte Format gibt es hier nicht – bitte Maße prüfen',
            'quantity.min' => 'Mindestmenge {limit} Stück',
            'quantity.max' => 'Höchstmenge {limit} Stück',
            'quantity.motifs_max' => 'Höchstens {limit} Motive',
            'quantity.reset' => 'Die Angabe „{old}“ ist keine gültige Anzahl – jetzt {new}',
            'option.removed' => '{group} entfällt bei {calculation}',
            'option.reset' => '{group} „{old}“ gibt es bei {calculation} nicht – jetzt „{new}“',
            'option.fixed' => '{group} ist bei diesem Produkt fest „{new}“',
            'option.replaced' => '{group} „{old}“ gibt es bei diesem Produkt nicht – jetzt „{new}“',
            'option.replaced_choose' => '{group} „{old}“ gibt es bei diesem Produkt nicht – bitte wählen',
            'option.unknown' => 'Unbekannte Option „{group}“ wurde entfernt',
            'option.excluded' => '{group} „{old}“ passt nicht zu „{other}“ – jetzt „{new}“',
            'option.unavailable' => '{group}: Für diese Kombination gibt es keine Auswahl',
            'option.format_min' => '{value}: erst ab {limit}',
            'option.input_required' => '{value}: Bitte „{label}“ angeben',
            'option.input_invalid' => '{value}: „{label}“ – {reason}',
            'input.too_long' => 'höchstens {max} Zeichen',
            'input.characters' => 'Steuer- und Sonderzeichen wie Zeilenumbrüche sind nicht erlaubt',
            'input.pattern' => 'die Angabe passt nicht zum erwarteten Format',
            'input.pattern_example' => 'die Angabe passt nicht zum erwarteten Format (Beispiel: {example})',
            'option.choose' => 'Bitte {group} wählen',
            'delivery.reset' => 'Lieferzeit „{old}“ ist für diese Bestellung nicht möglich – jetzt „{new}“',
            'delivery.max_quantity' => 'nur bis {limit} Stück',
            'delivery.max_area' => 'nur bis {limit} m²',
            'delivery.material' => 'nicht für {material}',
            'delivery.below_recommended' => 'Empfohlen sind mindestens {days} Arbeitstage ({value}) – die kürzere Produktionszeit geschieht auf eigenes Risiko',
            'panelization.applied' => 'Größer als das Material: wird in {panels} Teilen gedruckt ({direction}, je höchstens {width} mm breit, {overlap} mm Überlappung)',
            'panelization.not_allowed' => '{material} kann nicht geteilt werden: kürzere Seite höchstens {limit} mm',
            'panelization.not_allowed_length' => '{material} kann nicht geteilt werden: längere Seite höchstens {limit} mm',
            'panelization.too_few_panels' => 'Mit {panels} Bahnen wird jede Bahn breiter als {limit} mm – mindestens {minimum} Bahnen',
            'panelization.impossible' => '{material}: Dieses Format lässt sich nicht teilen – bitte anfragen',
            'panelization.comment_required' => 'Bitte beschreiben, wie geteilt werden soll',
            'hole.count_required' => 'Bitte die Anzahl der Bohrungen je Stück angeben',
            'hole.count_range' => 'Anzahl der Bohrungen je Stück: {min} bis {max}',
            'hole.diameter_min' => 'Dieser Bohrdurchmesser ist nicht möglich – mindestens {min}, aus der Liste wählen',
            'hole.edge_min' => 'Randabstand mindestens {min} mm (2 × Durchmesser)',
            'hole.edge_too_large' => 'Mit {edge} mm Randabstand passen die Bohrungen nicht auf das Format',
            'hole.count_pending' => 'Die Bohrungen werden aus der Druckdatei gezählt – der Preis enthält sie noch nicht',
            'hole.file_required' => 'Für „Bohrungen automatisch ermitteln“ bitte die Druckdatei hochladen',
            'repeat.ref' => 'Best.-Nr. {label}',
            'repeat.ref_unknown' => 'der gewählten Position',
            'repeat.dropped_not_found' => '„Einstellungen wie {ref}“: Diese Bestellung oder Position gibt es nicht – der Bezug entfällt',
            'repeat.dropped_foreign' => '„Einstellungen wie {ref}“ geht nur mit eigenen Bestellungen und angemeldet – der Bezug entfällt',
            'repeat.dropped_not_configurable' => '„Einstellungen wie {ref}“: Diese Position wurde nicht im Konfigurator bestellt – der Bezug entfällt',
            'hole.count_from_file' => 'In der Druckdatei sind {count} Bohrungen je Stück markiert – diese Zahl gilt',
            'hole.per_motif_unknown' => 'Die Bohrungen der Druckdatei ließen sich nicht je Motiv zuordnen – gerechnet wird mit {count} Bohrungen je Stück',
            'panelization.direction_vertical' => 'senkrechte Nähte',
            'panelization.direction_horizontal' => 'waagerechte Nähte',
            'price.minimum_applied' => 'Mindestpreis {price} je Position',
            'price.best_price' => 'Ab {quantity} Stück kostet die Position nur {price} – mehr bestellen lohnt sich',
            'price.best_price_applied' => 'Bestpreis: Sie zahlen den günstigeren Preis von {quantity} Stück ({price})',
            'price.not_available' => 'Für diese Kombination gibt es keinen Preis – bitte anfragen',
            'hint.none' => 'ohne Aufpreis',
            'unit.piece' => 'Stk',
            'unit.motif' => 'Motiv',
            'unit.perimeter' => 'lfm',
            'unit.hole' => 'Bohrung',
            'step.material' => 'Material',
            'step.format' => 'Format',
            'step.options' => 'Ausführung',
            'step.quantity' => 'Menge & Lieferzeit',
        ],
        'en' => [
            'product.not_configurable' => 'This product cannot be configured',
            'cart.configuration_required' => 'Please choose material, size and finish in the configurator on the product page first',
            'material.reset' => 'The selected material is not available here – now “{new}”',
            'material.unavailable' => 'No material is available for this product',
            'format.width_min' => '{material}: width at least {limit} mm',
            'format.width_max' => '{material}: width at most {limit} mm',
            'format.height_min' => '{material}: height at least {limit} mm',
            'format.height_max' => '{material}: height at most {limit} mm',
            'format.fixed_required' => 'Please choose a format from the list',
            'format.value_reset' => 'The selected format is not available here – please check the size',
            'quantity.min' => 'Minimum quantity {limit} pcs',
            'quantity.max' => 'Maximum quantity {limit} pcs',
            'quantity.motifs_max' => 'At most {limit} motifs',
            'quantity.reset' => '“{old}” is not a valid number – now {new}',
            'option.removed' => '{group} is not available for {calculation}',
            'option.reset' => '{group} “{old}” is not available for {calculation} – now “{new}”',
            'option.fixed' => '{group} is fixed to “{new}” for this product',
            'option.replaced' => '{group} “{old}” is not available for this product – now “{new}”',
            'option.replaced_choose' => '{group} “{old}” is not available for this product – please choose',
            'option.unknown' => 'Unknown option “{group}” was removed',
            'option.excluded' => '{group} “{old}” does not match “{other}” – now “{new}”',
            'option.unavailable' => '{group}: no choice available for this combination',
            'option.format_min' => '{value}: only from {limit}',
            'option.input_required' => '{value}: please enter “{label}”',
            'option.input_invalid' => '{value}: “{label}” – {reason}',
            'input.too_long' => 'at most {max} characters',
            'input.characters' => 'control characters such as line breaks are not allowed',
            'input.pattern' => 'the entry does not match the expected format',
            'input.pattern_example' => 'the entry does not match the expected format (example: {example})',
            'option.choose' => 'Please choose {group}',
            'delivery.reset' => 'Delivery “{old}” is not possible for this order – now “{new}”',
            'delivery.max_quantity' => 'only up to {limit} pcs',
            'delivery.max_area' => 'only up to {limit} m²',
            'delivery.material' => 'not for {material}',
            'delivery.below_recommended' => 'At least {days} working days are recommended ({value}) – a shorter production time is at your own risk',
            'panelization.applied' => 'Larger than the material: printed in {panels} parts ({direction}, each at most {width} mm wide, {overlap} mm overlap)',
            'panelization.not_allowed' => '{material} cannot be split: shorter side at most {limit} mm',
            'panelization.not_allowed_length' => '{material} cannot be split: longer side at most {limit} mm',
            'panelization.too_few_panels' => 'With {panels} panels each panel is wider than {limit} mm – at least {minimum} panels',
            'panelization.impossible' => '{material}: this size cannot be split – please ask for a quote',
            'panelization.comment_required' => 'Please describe how the print should be split',
            'hole.count_required' => 'Please enter the number of holes per piece',
            'hole.count_range' => 'Holes per piece: {min} to {max}',
            'hole.diameter_min' => 'This hole diameter is not possible – at least {min}, choose from the list',
            'hole.edge_min' => 'Edge distance at least {min} mm (2 × diameter)',
            'hole.edge_too_large' => 'With an edge distance of {edge} mm the holes do not fit the size',
            'hole.count_pending' => 'The holes are counted from the print file – the price does not include them yet',
            'hole.file_required' => 'Please upload the print file for “detect holes automatically”',
            'repeat.ref' => 'order {label}',
            'repeat.ref_unknown' => 'the chosen item',
            'repeat.dropped_not_found' => '“Same settings as {ref}”: this order or item does not exist – the reference is dropped',
            'repeat.dropped_foreign' => '“Same settings as {ref}” only works with your own orders while logged in – the reference is dropped',
            'repeat.dropped_not_configurable' => '“Same settings as {ref}”: this item was not ordered with the configurator – the reference is dropped',
            'hole.count_from_file' => 'The print file marks {count} holes per piece – this number applies',
            'hole.per_motif_unknown' => 'The holes in the print file could not be assigned per motif – calculated with {count} holes per piece',
            'panelization.direction_vertical' => 'vertical seams',
            'panelization.direction_horizontal' => 'horizontal seams',
            'price.minimum_applied' => 'Minimum price {price} per item',
            'price.best_price' => 'From {quantity} pcs the item costs only {price} – ordering more pays off',
            'price.best_price_applied' => 'Best price: you pay the lower price of {quantity} pcs ({price})',
            'price.not_available' => 'No price for this combination – please ask for a quote',
            'hint.none' => 'no surcharge',
            'unit.piece' => 'pc',
            'unit.motif' => 'motif',
            'unit.perimeter' => 'rm',
            'unit.hole' => 'hole',
            'step.material' => 'Material',
            'step.format' => 'Size',
            'step.options' => 'Options',
            'step.quantity' => 'Quantity & delivery',
        ],
    ];

    public function __construct(private readonly string $language = 'de')
    {
    }

    public function language(): string
    {
        return $this->language;
    }

    /**
     * @param array<string, string|int|float> $params
     */
    public function text(string $code, array $params = []): string
    {
        $text = self::TEXTS[$this->language][$code] ?? self::TEXTS['de'][$code] ?? $code;
        foreach ($params as $key => $value) {
            $text = str_replace('{' . $key . '}', (string) $value, $text);
        }

        return $text;
    }

    /**
     * @param array<string, string|int|float> $params
     *
     * @return array{code: string, message: string, field: string|null, fix?: array<string, mixed>}
     */
    public function message(string $code, array $params = [], ?string $field = null, ?array $fix = null): array
    {
        $message = ['code' => $code, 'message' => $this->text($code, $params), 'field' => $field];
        if ($fix !== null) {
            $message['fix'] = $fix;
        }

        return $message;
    }

    public function money(float $amount): string
    {
        return $this->language === 'en'
            ? number_format($amount, 2, '.', ',') . ' €'
            : number_format($amount, 2, ',', '.') . ' €';
    }

    public function number(float $value, int $decimals = 0): string
    {
        return $this->language === 'en'
            ? number_format($value, $decimals, '.', ',')
            : number_format($value, $decimals, ',', '.');
    }

    /** Zahl ohne überflüssige Nachkommastellen (30 → „30“, 12,5 → „12,5“). */
    public function plain(float $value): string
    {
        $decimals = abs($value - round($value)) < 1e-9 ? 0 : (abs($value * 10 - round($value * 10)) < 1e-9 ? 1 : 2);

        return $this->number($value, $decimals);
    }
}
