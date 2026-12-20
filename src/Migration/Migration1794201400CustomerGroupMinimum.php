<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Kundengruppen-Regel `ld_mensura_customer_group_rule`: eigener VK-Mindestpreis der Gruppe (`minimum_price_sale`,
 * Vertrag 20.12.2026 „Mindestpreis je Kundengruppe“, A3). Netto, Basiswährung, schon der Preis der Gruppe; null = Mindestpreis
 * von Material bzw. Kalkulation wie bisher. Nur Erweiterung, keine Startwerte.
 */
class Migration1794201400CustomerGroupMinimum extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794201400;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'ld_mensura_customer_group_rule', 'minimum_price_sale')) {
            $connection->executeStatement('ALTER TABLE `ld_mensura_customer_group_rule` ADD COLUMN `minimum_price_sale` DOUBLE NULL AFTER `price_rounding`');
        }
    }
}
