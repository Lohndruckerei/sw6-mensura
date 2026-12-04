<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\ListPrice;

use Lohndruckerei\Mensura\Service\Storefront\ConfiguratorCache;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Listenpreise verzögert und gebündelt neu rechnen (F2): Schreiben in Mensura-Stammdaten (Kalkulation, Material,
 * Optionspreise, Profil … – dieselbe Auswahl wie das Cache-Verwerfen, ConfiguratorCache::invalidates) merkt einen Lauf vor;
 * am Ende des Requests bzw. Befehls geht genau eine Nachricht in die Queue (ListPriceSyncHandler).
 */
class ListPriceSyncTrigger implements EventSubscriberInterface
{
    private bool $pending = false;

    public function __construct(private readonly MessageBusInterface $bus)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            EntityWrittenContainerEvent::class => 'remember',
            KernelEvents::TERMINATE => 'dispatch',
            ConsoleEvents::TERMINATE => 'dispatch',
        ];
    }

    public function remember(EntityWrittenContainerEvent $event): void
    {
        $names = [];
        foreach ($event->getEvents() ?? [] as $written) {
            if ($written instanceof EntityWrittenEvent) {
                $names[] = $written->getEntityName();
            }
        }
        if (ConfiguratorCache::invalidates($names)) {
            $this->pending = true;
        }
    }

    public function dispatch(): void
    {
        if (!$this->pending) {
            return;
        }
        $this->pending = false;
        $this->bus->dispatch(new ListPriceSyncMessage());
    }

    public function isPending(): bool
    {
        return $this->pending;
    }
}
