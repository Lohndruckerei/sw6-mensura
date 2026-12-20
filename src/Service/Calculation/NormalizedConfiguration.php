<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

/**
 * Geprüfte Konfiguration einer Position (Ergebnis von PriceEngine::normalize), intern mit IDs.
 * `toArray()` liefert die Vertragsform (docs/contract/schema/configuration.schema.json).
 */
final class NormalizedConfiguration
{
    public string $productId = '';
    public ?string $materialId = null;
    public ?string $calculationId = null;
    public float $profileMaterialSurcharge = 0.0;

    public int $width = 0;
    public int $height = 0;
    public ?string $formatValueId = null;
    public bool $rotated = false;

    public int $motifs = 1;
    public int $perMotif = 1;

    /** @var array<string, string> groupId → valueId (sichtbare Gruppen in Reihenfolge, danach ausgeblendete) */
    public array $options = [];
    /** @var list<string> sichtbare Gruppen-IDs in Reihenfolge */
    public array $activeGroupIds = [];
    /** @var list<string> ausgeblendete Gruppen (Profil `hidden`): Wert wird berechnet, aber nicht angezeigt */
    public array $hiddenGroupIds = [];
    /** @var list<string> sichtbare Gruppen ohne Vorauswahl, in denen der Kunde noch wählen muss */
    public array $pendingGroupIds = [];

    public ?string $deliveryValueId = null;
    /** @var list<string> erlaubte Lieferzeit-Werte in Reihenfolge */
    public array $deliveryValueIds = [];

    /**
     * Modul Teilung: Eingaben des Kunden (direction, panels, overlap, comment), nur gesetzt, wenn geteilt wird
     *
     * @var array<string, mixed>|null
     */
    public ?array $panelizationInput = null;
    /**
     * Ergebnis der Teilung (required, allowed, mode, Plan …), null = Material ohne Rohformate
     *
     * @var array<string, mixed>|null
     */
    public ?array $panelization = null;

    /**
     * Bohrungen (I8): Eingabe in Vertragsform (configuration.holes) und Ergebnis-Block (calculate/Payload `holes`),
     * je null ohne Bohrungen; `holesPerPiece` rechnet mit `per_hole` (0 = noch unbekannt; bei Zählung je Motiv der Schnitt)
     *
     * @var array<string, mixed>|null
     */
    public ?array $holesInput = null;
    /** @var array<string, mixed>|null */
    public ?array $holes = null;
    public int|float $holesPerPiece = 0;

    /**
     * Freie Eingabe (Vertrag configuration.inputs): groupId → geprüfter Text, nur Gruppen, deren gewählter Wert `input`
     * hat; Reihenfolge wie options. Nie Einfluss auf den Preis.
     *
     * @var array<string, string>
     */
    public array $inputs = [];

    public ?string $reference = null;
    /**
     * „Einstellungen wie Best.-Nr. …“ (N3): Eingabe (RepeatOf::parse) und geprüfter Bezug. `repeatOf` setzt nur der
     * Server (lineItemId, orderNumber, position, source, filesReused); ohne Prüfung (Administration) bleibt es null und
     * die Eingabe wird unverändert weitergegeben.
     *
     * @var array<string, mixed>|null
     */
    public ?array $repeatOfInput = null;
    public bool $repeatOfChecked = false;
    /** @var array{lineItemId: string, orderNumber: string, position: int, source: string, filesReused: bool}|null */
    public ?array $repeatOf = null;
    /** @var list<array<string, mixed>>|null */
    public ?array $artwork = null;

    /** @var list<array<string, mixed>> */
    public array $errors = [];
    /** @var list<array<string, mixed>> */
    public array $hints = [];
    /**
     * Nur Warenkorb: Position bleibt mit Preis, ist aber nicht bestellbar (z. B. hole.file_required)
     *
     * @var list<array<string, mixed>>
     */
    public array $blockers = [];

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /** Gesamtmenge: Motive × Stück je Motiv (multiply) bzw. Gesamtmenge (split). */
    public function quantity(string $motifMode, ?int $perMotif = null): int
    {
        $perMotif ??= $this->perMotif;

        return $motifMode === 'split' ? $perMotif : $this->motifs * $perMotif;
    }

    /** @return array<string, mixed> */
    public function toArray(Catalog $catalog): array
    {
        $options = [];
        foreach ($this->options as $groupId => $valueId) {
            $group = $catalog->group($groupId);
            $value = $catalog->value($valueId);
            if ($group !== null && $value !== null) {
                $options[$group['technicalName']] = $value['technicalName'];
            }
        }

        $format = ['width' => $this->width, 'height' => $this->height];
        if ($this->formatValueId !== null) {
            $format['formatValueId'] = $this->formatValueId;
            // gewähltes Format auch unter options (Format-Gruppe), damit das Frontend die Vorbelegung der Gruppe findet
            $formatValue = $catalog->value($this->formatValueId);
            $formatGroup = $catalog->group($formatValue['optionGroupId'] ?? null);
            if ($formatValue !== null && $formatGroup !== null) {
                $options[$formatGroup['technicalName']] = $formatValue['technicalName'];
            }
        }

        $result = [
            'schema' => 1,
            'productId' => $this->productId,
            'materialId' => $this->materialId,
        ];
        // PT-1 (Vertrag 20.12.2026): Kalkulation, nach der gerechnet wurde – legt immer der Server fest (Material bzw.
        // Profil); eine mitgeschickte Angabe liest normalize() nie. Proba wählt damit das Prüfprofil.
        if ($this->calculationId !== null && $this->calculationId !== '') {
            $result['calculationId'] = $this->calculationId;
        }
        $result += [
            'format' => $format,
            'motifs' => $this->motifs,
            'perMotif' => $this->perMotif,
            'options' => (object) $options,
        ];
        if ($this->deliveryValueId !== null) {
            $result['deliveryValue'] = $catalog->value($this->deliveryValueId)['technicalName'] ?? null;
        }
        if ($this->panelizationInput !== null && $this->panelizationInput !== []) {
            $result['panelization'] = $this->panelizationInput;
        }
        if ($this->holesInput !== null) {
            $result['holes'] = $this->holesInput;
        }
        if ($this->inputs !== []) {
            $inputs = [];
            foreach ($this->inputs as $groupId => $text) {
                $group = $catalog->group($groupId);
                if ($group !== null) {
                    $inputs[$group['technicalName']] = $text;
                }
            }
            $result['inputs'] = (object) $inputs;
        }
        if ($this->reference !== null) {
            $result['reference'] = $this->reference;
        }
        if ($this->repeatOf !== null) {
            $result['repeatOf'] = $this->repeatOf;
        } elseif ($this->repeatOfInput !== null && !$this->repeatOfChecked) {
            $result['repeatOf'] = array_filter($this->repeatOfInput, static fn ($value) => $value !== null);
        }
        if ($this->artwork !== null) {
            $result['artwork'] = $this->artwork;
        }

        return $result;
    }
}
