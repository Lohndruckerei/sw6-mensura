<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Mindestformat je Option (Vertrag `minFormat`, M31-1 Punkt 1, docs/contract/README.md): `min_format` JSON
 * `{"width": 100, "height": 100}` (mm, Endformat je Stück ohne Zugaben, ein Maß null = nur das andere zählt) am
 * Optionswert und je Zuordnung (`ld_mensura_calculation_option_value`, Zeile mit Material gewinnt). Leer = keine Grenze.
 * Nur Erweiterung, keine Startwerte.
 */
class Migration1794201000MinFormat extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794201000;
    }

    public function update(Connection $connection): void
    {
        foreach (['ld_mensura_option_value', 'ld_mensura_calculation_option_value'] as $table) {
            if (!$this->columnExists($connection, $table, 'min_format')) {
                $connection->executeStatement(\sprintf('ALTER TABLE `%s` ADD COLUMN `min_format` JSON NULL', $table));
            }
        }
    }
}
