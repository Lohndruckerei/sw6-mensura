<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\ListPrice;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Mensura\Service\Calculation\CatalogLoader;
use Lohndruckerei\Mensura\Service\Calculation\ContextFactory;
use Lohndruckerei\Mensura\Service\Calculation\PriceEngine;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\AbstractSalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Listenpreis „ab“ (F2): je aktivem Produktprofil die Startkonfiguration (Vorgaben des Profils, Startformat-Regel I9)
 * mit der Standard-Kundengruppe des Verkaufskanals rechnen und als Shopware-Preis ans Produkt schreiben (netto; brutto
 * mit dem Steuersatz des Produkts). Nur Anzeige für Listen, Sortieren und Preisfilter – verkauft wird zum Engine-Preis.
 * Auslöser: ListPriceSyncTrigger (verzögert, gebündelt) und `mensura:prices:sync [--dry-run]`.
 */
class ListPriceSync
{
    private const STOREFRONT = '8a243080f92e4c719546314b577cf82b';

    /** @var array<string, SalesChannelContext> */
    private array $contexts = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly DefinitionInstanceRegistry $registry,
        private readonly CatalogLoader $loader,
        private readonly PriceEngine $engine,
        private readonly ContextFactory $contextFactory,
        private readonly AbstractSalesChannelContextFactory $salesChannelContextFactory,
    ) {
    }

    /**
     * @return list<array{productId: string, productNumber: string, oldNet: ?float, net: ?float, gross: ?float, status: string}>
     *   status: written | unchanged | dry-run | skipped: <Grund>
     */
    public function sync(bool $dryRun = false): array
    {
        $this->contexts = [];
        $report = [];
        $writes = [];
        foreach ($this->profiles() as $row) {
            $entry = ['productId' => $row['productId'], 'productNumber' => (string) $row['productNumber'], 'oldNet' => null, 'net' => null, 'gross' => null, 'status' => ''];
            $old = json_decode((string) ($row['price'] ?? ''), true);
            $oldPrice = \is_array($old) ? ($old['c' . Defaults::CURRENCY] ?? null) : null;
            $entry['oldNet'] = isset($oldPrice['net']) ? (float) $oldPrice['net'] : null;
            if ($row['salesChannelId'] === null) {
                $report[] = ['status' => 'skipped: in keinem Storefront-Verkaufskanal sichtbar'] + $entry;
                continue;
            }
            try {
                $price = $this->startPrice((string) $row['productId'], (string) $row['salesChannelId']);
            } catch (\Throwable $e) {
                $report[] = ['status' => 'skipped: ' . mb_substr($e->getMessage(), 0, 120)] + $entry;
                continue;
            }
            if ($price === null) {
                $report[] = ['status' => 'skipped: Startkonfiguration ohne gültigen Preis'] + $entry;
                continue;
            }
            $entry['net'] = $price['net'];
            $entry['gross'] = $price['gross'];
            if (!ListPrice::changed($entry['oldNet'], isset($oldPrice['gross']) ? (float) $oldPrice['gross'] : null, $price)) {
                $report[] = ['status' => 'unchanged'] + $entry;
                continue;
            }
            $report[] = ['status' => $dryRun ? 'dry-run' : 'written'] + $entry;
            $writes[] = ['id' => $row['productId'], 'price' => [['currencyId' => Defaults::CURRENCY, 'net' => $price['net'], 'gross' => $price['gross'], 'linked' => true]]];
        }
        if (!$dryRun && $writes !== []) {
            foreach (array_chunk($writes, 100) as $chunk) {
                $this->registry->getRepository('product')->update($chunk, Context::createCLIContext());
            }
        }

        return $report;
    }

    /** @return array{net: float, gross: float}|null */
    private function startPrice(string $productId, string $salesChannelId): ?array
    {
        $salesChannelContext = $this->contexts[$salesChannelId] ??= $this->salesChannelContextFactory->create(Uuid::randomHex(), $salesChannelId);
        $catalog = $this->loader->load($productId, $salesChannelContext->getContext());
        if ($catalog === null) {
            return null;
        }
        $context = $this->contextFactory->fromSalesChannelContext($salesChannelContext, $catalog->productTaxId());
        $defaults = \is_array($catalog->profile()['defaults'] ?? null) ? $catalog->profile()['defaults'] : [];
        // wie der Konfigurator beim Start: Format über die Startformat-Regel (Profil, Kalkulation, 500 × 500)
        unset($defaults['format']);
        $defaults['productId'] = $productId;
        $result = $this->engine->calculate($defaults, $catalog, $context);

        return ListPrice::fromResult($result->toStoreApi(), (float) ($context->taxRate ?? 0.0));
    }

    /**
     * Aktive Profile mit Produkt, aktuellem Preis und einem Storefront-Verkaufskanal, in dem es sichtbar ist.
     *
     * @return list<array<string, mixed>>
     */
    private function profiles(): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(pr.id)) AS productId, pr.product_number AS productNumber, pr.price AS price,
                (SELECT LOWER(HEX(v.sales_channel_id)) FROM product_visibility v JOIN sales_channel sc ON sc.id = v.sales_channel_id
                  WHERE v.product_id = pr.id AND v.product_version_id = pr.version_id AND sc.type_id = UNHEX(:storefront) AND sc.active = 1
                  ORDER BY sc.created_at LIMIT 1) AS salesChannelId
             FROM ld_mensura_product_profile p
             JOIN product pr ON pr.id = p.product_id AND pr.version_id = UNHEX(:live)
             WHERE p.active = 1
             ORDER BY pr.product_number',
            ['storefront' => self::STOREFRONT, 'live' => Defaults::LIVE_VERSION],
        );
    }
}
