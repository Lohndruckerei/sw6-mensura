<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Altkorridor 20/30 leeren (KONZEPT 3.5a, Entscheidung 08.12.2026): `margin_min` = Mindestmarge und
 * `margin_max` = Zielmarge überschreiben die Plugin-Einstellungen (25/30). Die Demo-/Importdaten tragen noch den
 * alten Korridor 20/30; nur genau dieses Paar wird geleert (= global). Selbst eingetragene Werte bleiben.
 */
class Migration1794200900MarginCorridorReset extends MigrationStep
{
    public const OLD_MIN = 20.0;
    public const OLD_MAX = 30.0;

    public const SQL = 'UPDATE `ld_mensura_calculation` SET `margin_min` = NULL, `margin_max` = NULL
        WHERE `margin_min` = :oldMin AND `margin_max` = :oldMax';

    public function getCreationTimestamp(): int
    {
        return 1794200900;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(self::SQL, ['oldMin' => self::OLD_MIN, 'oldMax' => self::OLD_MAX]);
    }
}
