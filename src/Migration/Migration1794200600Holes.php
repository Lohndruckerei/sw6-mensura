<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Bohrungen (I8, docs/contract/README.md „Bohrungen“). Nur Erweiterung:
 * - Optionswert: `hole_pattern` (none|corners|even|top|bottom|contour) und `hole_count` (feste Anzahl je Stück)
 * - Einstellungen der Gruppe vom Typ `holes` (Durchmesser, Randabstand …) als JSON `hole_settings`:
 *   an der Optionsgruppe (Grundwerte), überschreibbar je Kalkulation und je Material (KONZEPT 3.4 „Bohrungen“)
 */
class Migration1794200600Holes extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794200600;
    }

    public function update(Connection $connection): void
    {
        $columns = [
            ['ld_mensura_option_value', 'hole_pattern', 'VARCHAR(16) NULL'],
            ['ld_mensura_option_value', 'hole_count', 'INT NULL'],
            ['ld_mensura_option_group', 'hole_settings', 'JSON NULL'],
            ['ld_mensura_calculation', 'hole_settings', 'JSON NULL'],
            ['ld_mensura_material', 'hole_settings', 'JSON NULL'],
        ];
        foreach ($columns as [$table, $column, $type]) {
            if (!$this->columnExists($connection, $table, $column)) {
                $connection->executeStatement(\sprintf('ALTER TABLE `%s` ADD COLUMN `%s` %s', $table, $column, $type));
            }
        }
    }
}
