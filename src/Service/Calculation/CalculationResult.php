<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

/**
 * Ergebnis einer Berechnung.
 *
 * - `toStoreApi()`: Antwort laut docs/contract/schema/calculation-result.schema.json – ohne Einkaufspreise
 * - `toSnapshot()`: Rechenweg mit EK und VK für `ld_mensura_order_line_item` (nur Admin-API)
 */
final class CalculationResult
{
    /** @var array<string, mixed>|null */
    private ?array $sale = null;
    /** @var array<string, mixed>|null */
    private ?array $purchase = null;
    /** @var list<array<string, mixed>> */
    private array $delivery = [];
    /** @var list<array<string, mixed>>|null */
    private ?array $matrix = null;
    /** @var array<string, mixed>|null Preise je Kachel (Alternatives, nur auf Anfrage) */
    private ?array $alternatives = null;
    /** @var array<string, mixed>|null nächster Annahmeschluss (F3) */
    private ?array $orderDeadline = null;

    public function __construct(
        private readonly NormalizedConfiguration $configuration,
        private readonly Catalog $catalog,
        private readonly CalculationContext $context,
    ) {
    }

    /**
     * @param array<string, mixed>      $sale
     * @param array<string, mixed>|null $purchase
     */
    public function setPrices(array $sale, ?array $purchase): void
    {
        $this->sale = $sale;
        $this->purchase = $purchase;
    }

    /** @param list<array<string, mixed>> $delivery */
    public function setDelivery(array $delivery): void
    {
        $this->delivery = $delivery;
    }

    /** @param array<string, mixed>|null $orderDeadline */
    public function setOrderDeadline(?array $orderDeadline): void
    {
        $this->orderDeadline = $orderDeadline;
    }

    /** @param list<array<string, mixed>> $matrix */
    public function setMatrix(array $matrix): void
    {
        $this->matrix = $matrix;
    }

    /** @param array<string, mixed> $alternatives */
    public function setAlternatives(array $alternatives): void
    {
        $this->alternatives = $alternatives;
    }

    public function isValid(): bool
    {
        return $this->configuration->isValid() && $this->sale !== null;
    }

    public function getConfiguration(): NormalizedConfiguration
    {
        return $this->configuration;
    }

    /**
     * Gebuchte Produktionszeit in Arbeitstagen (INTEGRATION.md 1/2, `productionDays`): `deliveryDays` des gewählten Werts
     * der Lieferzeit-Gruppe (Typ `delivery`). null ohne Lieferzeit-Gruppe oder ohne Tage am Wert. Typ number (heute ganze
     * Tage, später auch halbe möglich).
     */
    public function productionDays(): int|float|null
    {
        $valueId = $this->configuration->deliveryValueId;
        $value = $valueId !== null ? $this->catalog->value($valueId) : null;
        if ($value === null || ($this->catalog->group($value['optionGroupId'] ?? null)['type'] ?? null) !== 'delivery') {
            return null;
        }
        $days = $value['deliveryDays'] ?? null;
        if (!is_numeric($days)) {
            return null;
        }

        return (float) $days == (int) $days ? (int) $days : (float) $days;
    }

    public function getSaleTotal(): ?float
    {
        return $this->sale['total'] ?? null;
    }

    public function getPurchaseTotal(): ?float
    {
        return $this->purchase['total'] ?? null;
    }

    /**
     * Lieferantenvorschlag (Material vor Kalkulation), ID aus dem LieferLotse ohne Fremdschlüssel. Beim Material ist das
     * der Standard-Lieferant im LieferLotse, sonst das eigene Feld (CatalogLoader, Integration\MaterialSuppliers).
     */
    public function getSupplierId(): ?string
    {
        $material = $this->catalog->material($this->configuration->materialId) ?? [];
        $calculation = $this->catalog->calculation($this->configuration->calculationId) ?? [];

        return $material['supplierId'] ?? $calculation['supplierId'] ?? null;
    }

    /**
     * Logistikanteil der Position (KONZEPT 3d) – nur intern: Admin-Rechenweg mit Recht `ld_mensura.logistics`
     * und Logistik-Schnappschuss. Null, wenn keine Regel wirkt.
     *
     * @return array{amount: float, goodsSubtotal: float, sale: float, sharePercent: float, lines: list<array<string, mixed>>}|null
     */
    public function getLogistics(): ?array
    {
        return $this->sale['logistics'] ?? null;
    }

    /**
     * Untergrenze des Kundengruppen-Satzes (KONZEPT 3.5a Punkt 4), nur intern: null = kein Satz aus der Gruppe.
     *
     * @return array{purchaseRate: ?float, minMargin: float, minSource: string, floor: ?float, active: bool, below: bool, applied: bool}|null
     */
    public function getMarginFloor(): ?array
    {
        return $this->sale['marginFloor'] ?? null;
    }

    /**
     * Logistik-Schnappschuss für `ld_mensura_order_line_item_logistics` (KONZEPT 3d.5, INTEGRATION.md 7.1):
     * Logistikanteil und Produktionszeit-Aufschlag im Endpreis getrennt, Zeilen mit den gemeinsamen Schlüsseln
     * (calculationKey, materialKey, deliveryKey bzw. optionKey) statt Fremdschlüsseln. Nur Admin-API.
     *
     * @return array<string, mixed>|null
     */
    public function toLogisticsSnapshot(): ?array
    {
        if ($this->sale === null) {
            return null;
        }
        $logistics = $this->sale['logistics'] ?? null;
        $logisticsSale = round((float) ($logistics['sale'] ?? 0), 2);
        $sale = (float) $this->sale['total'];
        $purchase = $this->purchase['total'] ?? null;

        $lines = [];
        foreach ($logistics['lines'] ?? [] as $line) {
            $keys = [];
            if ($line['optionValueId'] !== null) {
                $value = $this->catalog->value($line['optionValueId']) ?? [];
                $type = $this->catalog->group($value['optionGroupId'] ?? null)['type'] ?? 'standard';
                $keys[$type === 'delivery' ? 'deliveryKey' : 'optionKey'] = $value['technicalName'] ?? null;
            } elseif ($line['materialId'] !== null) {
                $keys['materialKey'] = $this->catalog->material($line['materialId'])['technicalName'] ?? null;
            }
            if ($line['calculationId'] !== null) {
                $keys['calculationKey'] = $this->catalog->calculation($line['calculationId'])['technicalName'] ?? null;
            }
            unset($line['calculationId'], $line['materialId'], $line['optionValueId']);
            $lines[] = $keys + $line;
        }

        return [
            'schemaVersion' => 1,
            'logisticsSale' => $logisticsSale,
            'productionTimeSale' => $this->sale['productionTime'] ?? null,
            'sharePercent' => (float) ($logistics['sharePercent'] ?? 0.0),
            'goodsContributionMargin' => $purchase !== null ? round($sale - $logisticsSale - (float) $purchase, 2) : null,
            'lines' => $lines,
        ];
    }

    /**
     * @param array<string, mixed>|null $side
     *
     * @return array<string, mixed>|null
     */
    private static function withoutLogistics(?array $side): ?array
    {
        if ($side !== null) {
            // productionTime verrät zusammen mit den Summen den Express-Logistikanteil; marginFloor enthält EK und
            // Mindestmarge (KONZEPT 3.5a) und gehört nur in den Admin-Rechenweg mit EK-Recht
            unset($side['logistics'], $side['productionTime'], $side['marginFloor']);
        }

        return $side;
    }

    /**
     * Gewicht der Position in kg (Material: Gewicht je m² × Fläche), null wenn am Material nicht gepflegt.
     *
     * @return array{perSqm: float, piece: float, total: float}|null
     */
    public function getWeight(): ?array
    {
        return $this->sale['weight'] ?? null;
    }

    /**
     * Flächenwerte der Position (m²): je Stück, gesamt (L × B × Stück), abgerechnet (nach Mindestfläche/Rundung),
     * dazu Mindestfläche, Schrittweite und Bezug. Für Payload, Formeln und spätere Plugins (z. B. Versand).
     *
     * @return array{piece: float, total: float, billed: float, minArea: float|null, rounding: float|null, scope: string, width: float, height: float, perimeter: float}|null
     */
    public function getAreas(): ?array
    {
        if ($this->sale === null) {
            return null;
        }

        return [
            'piece' => (float) $this->sale['rawPieceArea'],
            'total' => (float) $this->sale['area'],
            'billed' => (float) $this->sale['billedArea'],
            'minArea' => $this->sale['minArea'],
            'rounding' => $this->sale['areaRounding'],
            'scope' => (string) $this->sale['areaScope'],
            'width' => (float) $this->sale['width'],
            'height' => (float) $this->sale['height'],
            'perimeter' => (float) $this->sale['perimeter'],
        ];
    }

    /** @return array<string, mixed> */
    public function toStoreApi(): array
    {
        $config = $this->configuration;
        $response = [
            'apiVersion' => 1,
            'valid' => $this->isValid(),
            'errors' => $config->errors,
            'hints' => $config->hints,
            'configuration' => $config->toArray($this->catalog),
            'activeGroups' => array_values(array_map(fn (string $id) => (string) ($this->catalog->group($id)['technicalName'] ?? $id), $config->activeGroupIds)),
        ];
        if ($this->isValid() && $this->sale !== null) {
            $quantity = (int) $this->sale['quantity'];
            $area = (float) $this->sale['area'];
            $total = (float) $this->sale['total'];
            $response['price'] = [
                'total' => $total,
            ];
            // Bruttopreis nur, wenn der Steuersatz bekannt ist (Store-API: Steuer des Produkts für den Kunden)
            if ($this->context->taxRate !== null) {
                $response['price']['totalGross'] = round($total * (1 + $this->context->taxRate / 100), 2);
            }
            $response['price'] += [
                'perPiece' => round($total / max(1, $quantity), 2),
                'perSqm' => $area > 0 ? round($total / $area, 2) : 0.0,
                'quantity' => $quantity,
                'area' => round($area, 4),
                'areas' => [
                    'piece' => round((float) $this->sale['rawPieceArea'], 6),
                    'total' => round($area, 6),
                    'billed' => round((float) $this->sale['billedArea'], 6),
                    'minArea' => $this->sale['minArea'],
                    'rounding' => $this->sale['areaRounding'],
                ],
                'minimumApplied' => (bool) $this->sale['minimumApplied'],
                'currency' => $this->context->currency,
            ];
            $response['priceComposition'] = $this->priceComposition($total);
        }
        if ($this->orderDeadline !== null) {
            $response['orderDeadline'] = $this->orderDeadline;
        }
        if ($config->panelization !== null) {
            // Modul Teilung: ob geteilt wird und wie (Plan in mm für die Vorschau), ohne Preise
            $response['panelization'] = $config->panelization;
        }
        if ($config->holes !== null) {
            // Bohrungen (I8): Lage, Anzahl je Stück und gesamt, Herkunft der Zahl; ohne Preise
            $response['holes'] = $config->holes;
        }
        if ($this->delivery !== []) {
            $response['delivery'] = $this->delivery;
        }
        if ($this->matrix !== null) {
            $response['matrix'] = $this->matrix;
        }
        if ($this->alternatives !== null) {
            $response['alternatives'] = $this->alternatives;
        }

        return $response;
    }

    /**
     * Preisaufbau für den Kunden (F4, Vertrag 20.12.2026): Pauschalen je Position einzeln, der Rest ist Ware.
     * goods + Σ flats = total auf den Cent; eine Endpreis-Rundung steckt in goods. Kein EK, keine internen Anteile.
     *
     * @return array{goods: float, flats: list<array{group: string|null, value: string|null, label: string|null, amount: float}>}
     */
    private function priceComposition(float $total): array
    {
        $flats = [];
        foreach (\is_array($this->sale['orderFlats'] ?? null) ? $this->sale['orderFlats'] : [] as $flat) {
            $amount = round((float) $flat['amount'], 2);
            if (abs($amount) < 0.005) {
                continue;
            }
            $value = $flat['valueId'] !== null ? $this->catalog->value($flat['valueId']) : null;
            $group = $value !== null ? $this->catalog->group($value['optionGroupId'] ?? null) : null;
            $flats[] = [
                'group' => $group !== null ? (string) $group['technicalName'] : null,
                'value' => $value !== null ? (string) $value['technicalName'] : null,
                'label' => $value !== null && \is_string($value['name'] ?? null) && $value['name'] !== '' ? $value['name'] : null,
                'amount' => $amount,
            ];
        }
        $goods = round($total - array_sum(array_column($flats, 'amount')), 2);

        return ['goods' => $goods, 'flats' => $flats];
    }

    /**
     * Rechenweg-Schnappschuss (INTEGRATION.md Abschnitt 2) – enthält Einkaufspreise, nie in die Store-API.
     *
     * @return array<string, mixed>
     */
    public function toSnapshot(): array
    {
        $calculation = $this->catalog->calculation($this->configuration->calculationId) ?? [];
        $material = $this->catalog->material($this->configuration->materialId) ?? [];
        $sale = $this->sale['total'] ?? null;
        $purchase = $this->purchase['total'] ?? null;
        $supplierId = $material['supplierId'] ?? $calculation['supplierId'] ?? null;
        $numbers = $this->supplierProductNumbers();

        return [
            'schema' => 1,
            'calculationId' => $this->configuration->calculationId,
            'calculationTechnicalName' => $calculation['technicalName'] ?? null,
            'materialId' => $this->configuration->materialId,
            'supplierId' => $supplierId,
            // Herkunft des Vorschlags: lieferlotse (Standard-Lieferant des Materials), mensura (eigenes Feld) oder null
            'supplierSource' => isset($material['supplierId']) ? ($material['supplierSource'] ?? 'mensura') : ($supplierId !== null ? 'mensura' : null),
            'supplierProductNumber' => $supplierId !== null ? ($numbers[$supplierId] ?? null) : null,
            // je Lieferant (LieferLotse wählt beim Bestellen den passenden): supplierId => „124-29.1-57-3“
            'supplierProductNumbers' => $numbers,
            'customerGroupId' => $this->context->customerGroupId,
            // Konfiguration wie in der Store-API, dazu die ermittelten Druckangaben (M25-1) für Proba und Opus
            'configuration' => json_decode((string) json_encode($this->configuration->toArray($this->catalog)), true)
                + (($print = PrintSpec::forConfiguration($this->configuration, $this->catalog)) !== null ? ['print' => $print] : []),
            // Teilung für Produktion, Lieferant, Proba und Ordo (Plan, Prüfung bei individueller Teilung)
            'panelization' => $this->configuration->panelization,
            // Bohrungen für Produktion, Proba und Ordo (Lage, Anzahl, Durchmesser, Randabstand)
            'holes' => $this->configuration->holes,
            // Produktionszeit in AT für Ordo (Dringlichkeit), wie im Payload
            'productionDays' => $this->productionDays(),
            // Logistikanteil nicht im allgemeinen Rechenweg (KONZEPT 3d.4 Nr. 4): Zwischensumme enthält ihn bereits
            'breakdown' => ['sale' => self::withoutLogistics($this->sale), 'purchase' => self::withoutLogistics($this->purchase)],
            'saleTotal' => $sale,
            'purchaseTotal' => $purchase,
            'contributionMargin' => $sale !== null && $purchase !== null ? round($sale - $purchase, 2) : null,
        ];
    }

    /**
     * Lieferanten-Artikelnummer je Lieferant aus den Lieferantencodes (INTEGRATION.md 3):
     * Kalkulation-Material-Optionswerte (in Reihenfolge der Gruppen), z. B. „124-29.1-57-3-134“.
     * Nur für Lieferanten, für die die Kalkulation einen Code hat; fehlende Teile werden ausgelassen.
     *
     * @return array<string, string>
     */
    public function supplierProductNumbers(): array
    {
        $codes = static function (?array $entity): array {
            $map = [];
            foreach (\is_array($entity['supplierCodes'] ?? null) ? $entity['supplierCodes'] : [] as $row) {
                $supplier = \is_array($row) ? (string) ($row['supplierId'] ?? '') : '';
                $code = \is_array($row) ? trim((string) ($row['code'] ?? '')) : '';
                if ($supplier !== '' && $code !== '') {
                    $map[$supplier] = $code;
                }
            }

            return $map;
        };

        $calculationCodes = $codes($this->catalog->calculation($this->configuration->calculationId));
        $materialCodes = $codes($this->catalog->material($this->configuration->materialId));
        $valueIds = array_values(array_filter([...array_values($this->configuration->options), $this->configuration->deliveryValueId]));
        $valueCodes = array_map(fn (string $id) => $codes($this->catalog->value($id)), $valueIds);

        $numbers = [];
        foreach ($calculationCodes as $supplierId => $calculationCode) {
            $parts = [$calculationCode];
            if (isset($materialCodes[$supplierId])) {
                $parts[] = $materialCodes[$supplierId];
            }
            foreach ($valueCodes as $map) {
                if (isset($map[$supplierId])) {
                    $parts[] = $map[$supplierId];
                }
            }
            $numbers[$supplierId] = implode('-', $parts);
        }

        return $numbers;
    }
}
