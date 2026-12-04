<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Startformat je Kalkulation (Entscheidung I9, 04.12.2026): `start_width`/`start_height` in mm, leer = 500 × 500.
 * Gilt, wenn das Produktprofil kein Startformat vorgibt; immer auf die Grenzen des Startmaterials beschränkt. Nur Erweiterung.
 */
class Migration1794200500CalculationStartFormat extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794200500;
    }

    public function update(Connection $connection): void
    {
        foreach (['start_width', 'start_height'] as $column) {
            if (!$this->columnExists($connection, 'ld_mensura_calculation', $column)) {
                $connection->executeStatement(\sprintf('ALTER TABLE `ld_mensura_calculation` ADD COLUMN `%s` INT NULL', $column));
            }
        }
    }
}
