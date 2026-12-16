<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Schnappschuss `ld_mensura_order_line_item`: gebuchte Produktionszeit in Arbeitstagen (`production_days`,
 * INTEGRATION.md 2, Vertrag 16.12.2026 für Ordo A7). DOUBLE, damit später halbe Tage gehen; null ohne Lieferzeit-Gruppe
 * und bei älteren Bestellungen. Nur Erweiterung, keine Startwerte.
 */
class Migration1794201300SnapshotProductionDays extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794201300;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'ld_mensura_order_line_item', 'production_days')) {
            $connection->executeStatement('ALTER TABLE `ld_mensura_order_line_item` ADD COLUMN `production_days` DOUBLE NULL AFTER `artwork`');
        }
    }
}
