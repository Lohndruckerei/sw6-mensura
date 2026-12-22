<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Mensura\Service\Security\SetupViewPrivileges;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Rollen, die `ld_mensura.setup_view` ohne die Leserechte bekommen haben (z. B. von Ordo vergeben), erhalten diese
 * (INTEGRATION.md 13). Wiederholbar.
 */
class Migration1794201700SetupViewReadPrivileges extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794201700;
    }

    public function update(Connection $connection): void
    {
        SetupViewPrivileges::complete($connection);
    }
}
