<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * EK-Abgleich mit dem Lieferanten (umg-30-5 Punkt 5, INTEGRATION.md Abschnitt 10):
 * - `ld_mensura_purchase_price`: je Material und Lieferant der zuletzt gelesene Lieferantenpreis (`price` JSON
 *   `{"minimumPosition": 8.5, "tiers": {"1": 17.5, "5": 17.5, "20": 17.5, "50": 17.5}}`), Lieferant ohne Fremdschlüssel
 * - `ld_mensura_purchase_price_run`: je Lauf Zeit, Quelle, Zahlen und Bericht (JSON)
 * Nur EK, nie Store-API. Die EK-Felder des Materials ändert der Abgleich nicht von selbst.
 */
class Migration1794201200PurchasePrice extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794201200;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_mensura_purchase_price` (
                `id` BINARY(16) NOT NULL,
                `material_id` BINARY(16) NOT NULL,
                `supplier_id` BINARY(16) NOT NULL,
                `code` VARCHAR(64) NOT NULL,
                `price` JSON NOT NULL,
                `source` VARCHAR(64) NOT NULL,
                `checked_at` DATETIME(3) NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.ld_mensura_purchase_price.material_supplier` (`material_id`, `supplier_id`),
                CONSTRAINT `fk.ld_mensura_purchase_price.material_id` FOREIGN KEY (`material_id`)
                    REFERENCES `ld_mensura_material` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_mensura_purchase_price_run` (
                `id` BINARY(16) NOT NULL,
                `supplier_id` BINARY(16) NOT NULL,
                `source` VARCHAR(64) NOT NULL,
                `checked` INT NOT NULL DEFAULT 0,
                `changed` INT NOT NULL DEFAULT 0,
                `report` JSON NOT NULL,
                `created_at` DATETIME(3) NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx.ld_mensura_purchase_price_run.created_at` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }
}
