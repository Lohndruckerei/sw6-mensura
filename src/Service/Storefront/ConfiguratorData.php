<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Storefront;

use Lohndruckerei\Mensura\Service\Calculation\CatalogLoader;
use Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder;
use Lohndruckerei\Mensura\Service\Calculation\ContextFactory;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Konfigurator-Daten eines Produkts (configurator.schema.json) im Sitzungskontext – eine Quelle für die Route
 * GET /ld-mensura/configurator/{productId} und die Produktseite (page.extensions.ldMensuraConfigurator), damit beide
 * genau gleich sind. Nie EK (ConfiguratorBuilder gibt keine aus).
 */
class ConfiguratorData
{
    public function __construct(
        private readonly CatalogLoader $loader,
        private readonly ConfiguratorBuilder $builder,
        private readonly ContextFactory $contextFactory,
    ) {
    }

    /**
     * @return array<string, mixed>|null null = kein aktives Produktprofil
     */
    public function forProduct(string $productId, SalesChannelContext $context): ?array
    {
        $catalog = $this->loader->loadForSalesChannel($productId, $context);
        if ($catalog === null) {
            return null;
        }

        return $this->builder->build($catalog, $this->contextFactory->fromSalesChannelContext($context, $catalog->productTaxId()));
    }
}
