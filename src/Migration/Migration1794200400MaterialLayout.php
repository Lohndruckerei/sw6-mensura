<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Darstellung je Material (KONZEPT 3c, Wunsch des Benutzers 04.12.2026): `ld_mensura_material.layout`
 * (compact/guided/simple, leer = Produktprofil bzw. Plugin-Einstellung). Nur Erweiterung.
 */
class Migration1794200400MaterialLayout extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794200400;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'ld_mensura_material', 'layout')) {
            $connection->executeStatement('ALTER TABLE `ld_mensura_material` ADD COLUMN `layout` VARCHAR(16) NULL');
        }
    }
}
