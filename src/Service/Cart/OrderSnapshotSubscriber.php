<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Cart;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Mensura\Service\Calculation\CatalogLoader;
use Lohndruckerei\Mensura\Service\Calculation\ContextFactory;
use Lohndruckerei\Mensura\Service\Calculation\OrderMinimum;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Order\CartConvertedEvent;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Rechenweg-Schnappschuss bei der Bestellung (INTEGRATION.md Abschnitt 2).
 *
 * Wenn der Warenkorb in eine Bestellung umgewandelt wird, hängt Mensura an jede konfigurierte Position einen
 * Datensatz `ld_mensura_order_line_item` (`orderLineItem.extensions.ldMensura`) – er wird zusammen mit der Bestellung
 * gespeichert: Konfiguration, kompletter Rechenweg EK und VK, EK gesamt, VK gesamt, Kundengruppe, Lieferantenvorschlag.
 * Shopware selbst friert Preis, Menge, Bezeichnung und Payload der Bestellposition ein; spätere Änderungen an
 * Kalkulationen, Materialien oder Optionen ändern bestehende Bestellungen also nicht.
 *
 * Nur Admin-API (nicht ApiAware), nie im Kundenkonto.
 */
class OrderSnapshotSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly CatalogLoader $loader,
        private readonly PriceEngine $engine,
        private readonly ContextFactory $contextFactory,
        private readonly Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [CartConvertedEvent::class => 'onCartConverted'];
    }

    public function onCartConverted(CartConvertedEvent $event): void
    {
        $converted = $event->getConvertedCart();
        $cart = $event->getCart();
        $context = $event->getSalesChannelContext();
        $calculationContext = null;
        $catalogs = [];
        $changed = false;
        $positions = [];

        foreach ($converted['lineItems'] ?? [] as $index => $orderLineItem) {
            $payload = $orderLineItem['payload'][LineItemFactory::PAYLOAD_KEY] ?? null;
            if (($orderLineItem['type'] ?? null) !== LineItem::PRODUCT_LINE_ITEM_TYPE || !\is_array($payload['configuration'] ?? null)) {
                continue;
            }
            $orderLineItemId = (string) ($orderLineItem['id'] ?? '');
            // Neuberechnen einer bestehenden Bestellung (Admin) wandelt erneut um: den Schnappschuss vom Bestellzeitpunkt
            // behalten (nicht mit heutigen Stammdaten überschreiben, keine zweite Zeile → UNIQUE-Fehler)
            if ($orderLineItemId !== '' && $this->hasSnapshot($orderLineItemId)) {
                continue;
            }
            $productId = (string) ($orderLineItem['referencedId'] ?? $orderLineItem['productId'] ?? '');
            $catalogs[$productId] ??= $this->loader->load($productId, $context->getContext());
            $catalog = $catalogs[$productId];
            if ($catalog === null) {
                continue;
            }
            $calculationContext ??= $this->contextFactory->fromSalesChannelContext($context);
            $configuration = $payload['configuration'];
            $configuration['productId'] = $productId;
            $result = $this->engine->calculate($configuration, $catalog, $calculationContext);
            if (!$result->isValid()) {
                continue;
            }
            $positions[$index] = ['catalog' => $catalog, 'configuration' => $configuration, 'result' => $result];
        }

        // gleiche Verteilung des Mindestbetrags je Bestellung wie im Warenkorb (MensuraCartProcessor)
        foreach (OrderMinimum::overrides(array_map(static fn (array $p) => $p['result'], $positions)) as $index => $ruleAmounts) {
            $position = $positions[$index];
            $positions[$index]['result'] = $this->engine->calculate($position['configuration'], $position['catalog'], $calculationContext, false, $ruleAmounts);
        }

        foreach ($positions as $index => ['configuration' => $configuration, 'result' => $result]) {
            $orderLineItem = $converted['lineItems'][$index];
            // je Position neu bestimmen (nicht den Wert aus der ersten Schleife übernehmen, sonst teilen sich alle
            // Positionen eine Schnappschuss-ID und überschreiben einander)
            $orderLineItemId = (string) ($orderLineItem['id'] ?? '');
            $snapshot = $result->toSnapshot();

            // Abgleich mit dem Preis, den der Kunde bestätigt hat (Bestellposition), netto
            $cartLineItem = $cart->getLineItems()->get((string) ($orderLineItem['identifier'] ?? ''));
            $orderedTotal = $cartLineItem?->getPrice()?->getTotalPrice();
            if ($orderedTotal !== null && $context->getTaxState() === CartPrice::TAX_STATE_GROSS) {
                $orderedTotal -= $cartLineItem->getPrice()->getCalculatedTaxes()->getAmount();
            }

            $converted['lineItems'][$index]['ldMensura'] = [
                // fest aus der Positions-ID abgeleitet: dieselbe Position ergibt nie einen zweiten Schnappschuss
                'id' => $orderLineItemId !== '' ? Uuid::fromStringToHex('ld-mensura-snapshot.' . $orderLineItemId) : Uuid::randomHex(),
                'schemaVersion' => 1,
                'calculationId' => $snapshot['calculationId'],
                'calculationTechnicalName' => $snapshot['calculationTechnicalName'],
                'materialId' => $snapshot['materialId'],
                'supplierId' => $snapshot['supplierId'],
                'supplierProductNumber' => $snapshot['supplierProductNumber'],
                'customerGroupId' => $snapshot['customerGroupId'],
                'configuration' => $snapshot['configuration'],
                'breakdown' => $snapshot['breakdown'] + [
                    'contributionMargin' => $snapshot['contributionMargin'],
                    'supplierProductNumbers' => $snapshot['supplierProductNumbers'],
                    'supplierSource' => $snapshot['supplierSource'],
                    'orderedNetTotal' => $orderedTotal !== null ? round($orderedTotal, 2) : null,
                    'calculatedAt' => $calculationContext->now->format(\DATE_ATOM),
                ],
                'purchaseTotal' => $snapshot['purchaseTotal'],
                'saleTotal' => $snapshot['saleTotal'],
                'artwork' => $configuration['artwork'] ?? null,
                'productionDays' => $snapshot['productionDays'],
            ];
            // Logistik-Schnappschuss (KONZEPT 3d.5): eigene Tabelle mit eigenem Recht, für Vectura
            $logistics = $result->toLogisticsSnapshot();
            if ($logistics !== null) {
                $converted['lineItems'][$index]['ldMensuraLogistics'] = ['id' => Uuid::randomHex()] + $logistics;
            }
            $changed = true;
        }

        if ($changed) {
            $event->setConvertedCart($converted);
        }
    }

    private function hasSnapshot(string $orderLineItemId): bool
    {
        if (!Uuid::isValid($orderLineItemId)) {
            return false;
        }

        return $this->connection->fetchOne(
            'SELECT 1 FROM `ld_mensura_order_line_item` WHERE `order_line_item_id` = :id LIMIT 1',
            ['id' => Uuid::fromHexToBytes($orderLineItemId)],
        ) !== false;
    }
}
