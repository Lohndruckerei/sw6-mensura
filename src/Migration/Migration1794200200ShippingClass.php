<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Versandklasse und Abholung (INTEGRATION.md Abschnitt 1, Vertrag 03.12.2026 mit Vectura) – nur Erweiterungen:
 * - Kalkulation, Material, Optionswert: `shipping_class` (plate/flat/roll/parcel, leer = nicht gepflegt)
 * - Material: `pickup_allowed` (darf abgeholt werden, leer = nicht gepflegt)
 */
class Migration1794200200ShippingClass extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794200200;
    }

    public function update(Connection $connection): void
    {
        $columns = [
            'ld_mensura_calculation' => ['shipping_class' => 'VARCHAR(16) NULL'],
            'ld_mensura_material' => ['shipping_class' => 'VARCHAR(16) NULL', 'pickup_allowed' => 'TINYINT(1) NULL'],
            'ld_mensura_option_value' => ['shipping_class' => 'VARCHAR(16) NULL'],
        ];
        foreach ($columns as $table => $definitions) {
            foreach ($definitions as $column => $definition) {
                if (!$this->columnExists($connection, $table, $column)) {
                    $connection->executeStatement(\sprintf('ALTER TABLE `%s` ADD COLUMN `%s` %s', $table, $column, $definition));
                }
            }
        }
    }
}
