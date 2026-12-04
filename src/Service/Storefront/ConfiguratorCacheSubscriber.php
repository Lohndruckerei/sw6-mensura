<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Storefront;

use Shopware\Core\Framework\Adapter\Cache\CacheInvalidator;
use Shopware\Core\Framework\Adapter\Cache\Event\HttpCacheCookieEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * HTTP-Cache und Konfigurator-Daten auf der Produktseite (Regeln in ConfiguratorCache, ENTWICKLUNG „Cache“):
 * (a) Kundengruppe in den Cache-Hash, wenn sie von der Standardgruppe abweicht; (b) Tag verwerfen bei Mensura-Schreiben.
 */
class ConfiguratorCacheSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly CacheInvalidator $invalidator)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            HttpCacheCookieEvent::class => 'addCustomerGroup',
            EntityWrittenContainerEvent::class => 'invalidate',
        ];
    }

    public function addCustomerGroup(HttpCacheCookieEvent $event): void
    {
        $part = ConfiguratorCache::customerGroupPart(
            $event->context->getCurrentCustomerGroup()->getId(),
            $event->context->getSalesChannel()->getCustomerGroupId(),
        );
        if ($part !== null) {
            $event->add(ConfiguratorCache::HASH_PART, $part);
        }
    }

    public function invalidate(EntityWrittenContainerEvent $event): void
    {
        // geschrieben und gelöscht (EntityDeletedEvent erbt von EntityWrittenEvent)
        $names = [];
        foreach ($event->getEvents() ?? [] as $written) {
            if ($written instanceof EntityWrittenEvent) {
                $names[] = $written->getEntityName();
            }
        }
        if (ConfiguratorCache::invalidates($names)) {
            $this->invalidator->invalidate([ConfiguratorCache::TAG]);
        }
    }
}
