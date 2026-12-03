<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * VK-Staffel je Kundengruppe (KONZEPT 2c, Sortiment G12/G13, vorläufig „erstmal“): eigene Tabelle neben den
 * Basis-VK-Feldern. Die Basis-VK (Wiederverkäufer) an Material und Kalkulation und die %-Aufschläge in
 * `ld_mensura_customer_group_rule` bleiben unverändert – ein späterer Wechsel auf „%-Aufschlag je Material“ kann
 * diese Tabelle auswerten (oder stilllegen), ohne dass etwas verloren geht.
 *
 * Genau eine Ebene je Zeile: `material_id` oder `calculation_id`. `price_sale` (VK je Einheit) nur am Material.
 */
class Migration1794200300CustomerGroupTier extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794200300;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_mensura_customer_group_tier` (
    `id` BINARY(16) NOT NULL,
    `customer_group_id` BINARY(16) NOT NULL,
    `material_id` BINARY(16) NULL,
    `calculation_id` BINARY(16) NULL,
    `price_sale` DOUBLE NULL,
    `tiers` JSON NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_mensura_cg_tier.material` (`customer_group_id`, `material_id`),
    UNIQUE KEY `uniq.ld_mensura_cg_tier.calculation` (`customer_group_id`, `calculation_id`),
    CONSTRAINT `json.ld_mensura_cg_tier.tiers` CHECK (JSON_VALID(`tiers`)),
    CONSTRAINT `fk.ld_mensura_cg_tier.customer_group_id` FOREIGN KEY (`customer_group_id`)
        REFERENCES `customer_group` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk.ld_mensura_cg_tier.material_id` FOREIGN KEY (`material_id`)
        REFERENCES `ld_mensura_material` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk.ld_mensura_cg_tier.calculation_id` FOREIGN KEY (`calculation_id`)
        REFERENCES `ld_mensura_calculation` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
