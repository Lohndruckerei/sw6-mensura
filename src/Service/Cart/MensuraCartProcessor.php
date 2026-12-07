<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Cart;

use Lohndruckerei\Mensura\Service\Calculation\Catalog;
use Lohndruckerei\Mensura\Service\Calculation\CatalogLoader;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Mensura\Service\Calculation\ContextFactory;
use Lohndruckerei\Mensura\Service\Calculation\Messages;
use Lohndruckerei\Mensura\Service\Calculation\OrderMinimum;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartBehavior;
use Shopware\Core\Checkout\Cart\CartProcessorInterface;
use Shopware\Core\Checkout\Cart\LineItem\CartDataCollection;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\QuantityPriceCalculator;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\QuantityPriceDefinition;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Preis konfigurierter Positionen (INTEGRATION.md Abschnitt 1): normale Produktposition mit Konfiguration im Payload
 * `ldMensura.configuration`. Nach dem ProductCartProcessor (Priorität 5000) rechnet die Engine bei jeder
 * Warenkorbberechnung neu – Preise des Frontends werden nie übernommen. Ungültige Positionen werden entfernt.
 *
 * Der Gesamtpreis der Position ist exakt der Engine-Preis (netto; bei Brutto-Anzeige mit Steuer aufgeschlagen);
 * der Stückpreis ist nur abgeleitet (Gesamt ÷ Menge, gerundet) – „Menge × Einzelpreis“ kann um Cent abweichen
 * (Entscheidung 09.11.2026, INTEGRATION.md 1).
 */
class MensuraCartProcessor implements CartProcessorInterface
{
    public function __construct(
        private readonly CatalogLoader $loader,
        private readonly PriceEngine $engine,
        private readonly ContextFactory $contextFactory,
        private readonly QuantityPriceCalculator $calculator,
        private readonly Connection $connection,
    ) {
    }

    public function process(CartDataCollection $data, Cart $original, Cart $toCalculate, SalesChannelContext $context, CartBehavior $behavior): void
    {
        $catalogs = [];
        $calculationContext = null;
        $productLineItems = $toCalculate->getLineItems()->filterFlatByType(LineItem::PRODUCT_LINE_ITEM_TYPE);

        // Produkte mit aktivem Mensura-Profil sind nur konfiguriert käuflich – Positionen ohne Konfiguration
        // (Kauf-Button im Listing, /checkout/line-item/add, Store-API) würden sonst zum Stammpreis verkauft.
        $unconfigured = array_filter($productLineItems, static fn (LineItem $item) => !\is_array($item->getPayloadValue(LineItemFactory::PAYLOAD_KEY)['configuration'] ?? null));
        $configurable = $this->configurableProductIds(array_map(static fn (LineItem $item) => (string) $item->getReferencedId(), $unconfigured));
        foreach ($unconfigured as $lineItem) {
            if (!isset($configurable[strtolower((string) $lineItem->getReferencedId())])) {
                continue;
            }
            $calculationContext ??= $this->contextFactory->fromSalesChannelContext($context);
            $toCalculate->getLineItems()->removeElement($lineItem);
            $original->getLineItems()->remove($lineItem->getId());
            $toCalculate->addErrors(new MensuraCartError($lineItem->getId(), (string) $lineItem->getLabel(), (new Messages($calculationContext->language))->text('cart.configuration_required')));
        }

        $positions = [];
        foreach ($productLineItems as $lineItem) {
            $payload = $lineItem->getPayloadValue(LineItemFactory::PAYLOAD_KEY);
            if (!\is_array($payload) || !\is_array($payload['configuration'] ?? null)) {
                continue;
            }
            $productId = (string) $lineItem->getReferencedId();
            $catalogs[$productId] ??= $this->loader->loadForSalesChannel($productId, $context);
            $catalog = $catalogs[$productId];
            $calculationContext ??= $this->contextFactory->fromSalesChannelContext($context);

            $configuration = $payload['configuration'];
            $configuration['productId'] = $productId;
            // Fakten der Position: Bohrungen aus der Druckdatei (Proba schreibt ldProba.contours und rechnet neu, I8-5)
            $positionContext = $calculationContext->forCart(self::fileHoleCount($lineItem), self::holeFileAnalysed($lineItem), self::fileHolePages($lineItem), self::fileDistribution($lineItem));
            $result = $catalog instanceof Catalog ? $this->engine->calculate($configuration, $catalog, $positionContext) : null;
            if ($result === null || !$result->isValid()) {
                $reason = $result !== null ? implode(' · ', array_column($result->toStoreApi()['errors'], 'message')) : 'product.not_configurable';
                $toCalculate->getLineItems()->removeElement($lineItem);
                $original->getLineItems()->remove($lineItem->getId());
                $toCalculate->addErrors(new MensuraCartError($lineItem->getId(), (string) $lineItem->getLabel(), $reason));
                continue;
            }
            $positions[$lineItem->getId()] = ['lineItem' => $lineItem, 'catalog' => $catalog, 'configuration' => $configuration, 'result' => $result, 'context' => $positionContext];
        }

        // Mindestbetrag je Bestellung (KONZEPT 3d.3): auf alle Positionen mit derselben Option verteilen, dann neu rechnen
        $overrides = OrderMinimum::overrides(array_map(static fn (array $p) => $p['result'], $positions));
        foreach ($overrides as $id => $ruleAmounts) {
            $position = $positions[$id];
            $positions[$id]['result'] = $this->engine->calculate($position['configuration'], $position['catalog'], $position['context'], false, $ruleAmounts);
        }

        foreach ($positions as ['lineItem' => $lineItem, 'catalog' => $catalog, 'result' => $result]) {
            LineItemFactory::applyResult($lineItem, $result, $catalog);
            // bleibt im Warenkorb, sperrt aber die Bestellung (z. B. hole.file_required)
            foreach ($result->getConfiguration()->blockers as $blocker) {
                $toCalculate->addErrors(new MensuraCartBlockedError($lineItem->getId(), (string) $lineItem->getLabel(), (string) $blocker['code'], (string) $blocker['message']));
            }
            // Lieferinformation je Stück: Gewicht (kg) und Format (mm) der Konfiguration statt der Produkt-Stammdaten,
            // damit Versandregeln (Warenkorbgewicht) und Versand-Plugins mit den echten Werten rechnen
            $delivery = $lineItem->getDeliveryInformation();
            if ($delivery !== null) {
                $weight = $result->getWeight();
                if ($weight !== null) {
                    $delivery->setWeight($weight['piece']);
                }
                $areas = $result->getAreas();
                if ($areas !== null) {
                    $delivery->setWidth($areas['width']);
                    $delivery->setHeight($areas['height']);
                }
            }
            // Gesamt exakt (Engine); Stückpreis nur gerundete Anzeige. Die priceDefinition trägt den Gesamtpreis mit
            // Menge 1, damit ein Neuberechnen daraus (Admin-Bestellbearbeitung, Promotions) nicht „Stückpreis × Menge“
            // rechnet und um Cent bzw. bei großen Auflagen deutlich abweicht.
            $quantity = $lineItem->getQuantity();
            $taxRules = $lineItem->getPrice()?->getTaxRules() ?? new TaxRuleCollection();
            $total = (float) $result->getSaleTotal();
            if ($context->getTaxState() === CartPrice::TAX_STATE_GROSS) {
                $total = round($total * (1 + array_sum($taxRules->map(static fn ($rule) => $rule->getTaxRate())) / 100), 2);
            }
            $definition = new QuantityPriceDefinition($total, $taxRules, 1);
            $position = $this->calculator->calculate($definition, $context);
            $lineItem->setPriceDefinition($definition);
            $lineItem->setPrice(new CalculatedPrice(
                round($position->getTotalPrice() / max(1, $quantity), 2),
                $position->getTotalPrice(),
                $position->getCalculatedTaxes(),
                $taxRules,
                $quantity,
            ));
        }
    }

    /** Proba hat Bohrungen in der Datei ausgewertet (`ldProba.contours.hole` vorhanden, count darf null sein). */
    public static function holeFileAnalysed(LineItem $lineItem): bool
    {
        $proba = $lineItem->getPayloadValue('ldProba');

        return \is_array($proba) && \is_array($proba['contours']['hole'] ?? null);
    }

    /**
     * Bohrungen je Stück aus der Druckdatei (Payload `ldProba.contours.hole.count`, je Motiv bzw. bei verschiedenen
     * Motiven die höchste Zahl, Proba-Vertrag), null = nicht (sicher) gezählt.
     */
    public static function fileHoleCount(LineItem $lineItem): ?int
    {
        $proba = $lineItem->getPayloadValue('ldProba');
        $count = \is_array($proba) ? ($proba['contours']['hole']['count'] ?? null) : null;

        return \is_int($count) || (\is_string($count) && ctype_digit($count)) ? max(0, (int) $count) : null;
    }

    /**
     * Zählung je Motiv (`ldProba.contours.hole.pages`, {page, motif, count}, Proba 0.8.2; motif null = Rückseite, ohne motif gilt die Reihenfolge)
     * für Bohrungen je Motiv (I8-10 a).
     *
     * @return list<array{page: int, count: int|null, motif?: int|null}>
     */
    public static function fileHolePages(LineItem $lineItem): array
    {
        $proba = $lineItem->getPayloadValue('ldProba');
        $pages = \is_array($proba) ? ($proba['contours']['hole']['pages'] ?? null) : null;
        $result = [];
        foreach (\is_array($pages) ? \array_slice($pages, 0, 500) : [] as $entry) {
            if (\is_array($entry) && \is_int($entry['page'] ?? null)) {
                $result[] = ['page' => $entry['page'], 'count' => \is_int($entry['count'] ?? null) ? $entry['count'] : null]
                    + (\array_key_exists('motif', $entry) ? ['motif' => \is_int($entry['motif']) ? $entry['motif'] : null] : []);
            }
        }

        return $result;
    }

    /**
     * Stück je Motiv (`ldProba.distribution`, bei 4/4 nur Vorderseiten, Proba-Vertrag 0.4.1).
     *
     * @return list<array{page: int, quantity: int}>
     */
    public static function fileDistribution(LineItem $lineItem): array
    {
        $proba = $lineItem->getPayloadValue('ldProba');
        $distribution = \is_array($proba) ? ($proba['distribution'] ?? null) : null;
        $result = [];
        foreach (\is_array($distribution) ? \array_slice($distribution, 0, 500) : [] as $entry) {
            if (\is_array($entry) && \is_int($entry['page'] ?? null) && \is_int($entry['quantity'] ?? null)) {
                $result[] = ['page' => $entry['page'], 'quantity' => $entry['quantity']];
            }
        }

        return $result;
    }

    /**
     * Produkt-IDs (klein, hex) mit aktivem Mensura-Profil – eine Abfrage für alle unkonfigurierten Positionen.
     *
     * @param list<string> $productIds
     *
     * @return array<string, true>
     */
    private function configurableProductIds(array $productIds): array
    {
        $productIds = array_values(array_unique(array_filter($productIds, static fn (string $id) => Uuid::isValid($id))));
        if ($productIds === []) {
            return [];
        }
        $rows = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(product_id)) FROM ld_mensura_product_profile WHERE active = 1 AND product_id IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($productIds)],
            ['ids' => ArrayParameterType::BINARY],
        );

        return array_fill_keys(array_map('strval', $rows), true);
    }
}
