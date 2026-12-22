<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Security;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Rolle gespeichert (Administration, Ordo, API): Hat sie `ld_mensura.setup_view`, bekommt sie die Leserechte dazu
 * (SetupViewPrivileges, INTEGRATION.md 13).
 */
class SetupViewPrivilegeSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    )
    {
    }

    public static function getSubscribedEvents(): array
    {
        return ['acl_role.written' => 'onRoleWritten'];
    }

    public function onRoleWritten(EntityWrittenEvent $event): void
    {
        $ids = array_values(array_filter($event->getIds(), 'is_string'));
        SetupViewPrivileges::complete($this->connection, $ids, $this->logger);
    }
}
