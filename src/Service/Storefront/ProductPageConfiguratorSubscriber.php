<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Storefront;

use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Adapter\Cache\CacheTagCollector;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Storefront\Page\Product\ProductPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Konfigurator-Daten serverseitig auf der Produktseite (docs/contract/README.md „Serverseitig auf der Produktseite“):
 * `page.extensions.ldMensuraConfigurator` = ArrayStruct mit genau dem Body von GET /ld-mensura/configurator/{productId}.
 * Nur bei aktivem Produktprofil; schlägt der Aufbau fehl, fehlt die Erweiterung (Fehler im Log), die Seite lädt trotzdem.
 * Seiten mit Erweiterung tragen das Cache-Tag ConfiguratorCache::TAG (ENTWICKLUNG „Cache“).
 * Für JSON in Twig `….all()|json_encode` nehmen – `json_encode` der Struct selbst ergänzt `extensions`/`apiAlias`.
 */
class ProductPageConfiguratorSubscriber implements EventSubscriberInterface
{
    public const EXTENSION = 'ldMensuraConfigurator';

    public function __construct(
        private readonly ConfiguratorData $data,
        private readonly LoggerInterface $logger,
        private readonly ?CacheTagCollector $cacheTags = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [ProductPageLoadedEvent::class => 'addConfigurator'];
    }

    public function addConfigurator(ProductPageLoadedEvent $event): void
    {
        $page = $event->getPage();
        $productId = $page->getProduct()->getId();
        try {
            $data = $this->data->forProduct($productId, $event->getSalesChannelContext());
        } catch (\Throwable $e) {
            $this->logger->error('LdMensura: Konfigurator-Daten für die Produktseite nicht aufgebaut', [
                'productId' => $productId,
                'exception' => $e,
            ]);

            return;
        }
        if ($data !== null) {
            $page->addExtension(self::EXTENSION, new ArrayStruct($data));
            // HTTP-Cache: Mensura-Schreiben verwirft diese Seiten (ConfiguratorCacheSubscriber)
            $this->cacheTags?->addTag(ConfiguratorCache::TAG);
        }
    }
}
