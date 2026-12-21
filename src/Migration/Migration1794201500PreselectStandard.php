<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Optionsgruppe `preselect_standard` (G-2, Benutzer 21.12.2026): Vorbelegung je Material ist der Standardwert (Profilregel →
 * Standard der Kalkulation → Reihenfolge) statt des günstigsten Werts. Startwert: an für die Gruppe `datencheck`
 * („Daten-Check“ vorgewählt, der Kunde wählt bei Bedarf ab). Alle anderen Gruppen bleiben beim „günstigsten Fall“ (08.11.).
 */
class Migration1794201500PreselectStandard extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794201500;
    }

    public function update(Connection $connection): void
    {
        if (!$this->columnExists($connection, 'ld_mensura_option_group', 'preselect_standard')) {
            $connection->executeStatement('ALTER TABLE `ld_mensura_option_group` ADD COLUMN `preselect_standard` TINYINT(1) NOT NULL DEFAULT 0 AFTER `show_price_hint`');
            $connection->executeStatement("UPDATE `ld_mensura_option_group` SET `preselect_standard` = 1 WHERE `technical_name` = 'datencheck'");
        }
    }
}
