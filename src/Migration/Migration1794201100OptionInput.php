<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Farbfelder und freie Eingabe am Optionswert (Vertrag `swatches`/`input`, M31-1 Punkt 3, docs/contract/README.md):
 * - `color` (#rrggbb, Farbfeld) und `color_code` (Hersteller-Farbnummer, z. B. Oracal 751-031; im configurator `code`).
 *   Bewusst nicht die vorhandene Spalte `code` (Kürzel für die Artikelnummer).
 * - `input` JSON `{"required": true, "maxLength": 60, "pattern": null}`: gesetzt = der Wert hat eine freie Eingabe.
 * - übersetzbar in `ld_mensura_option_value_translation`: `input_label`, `input_placeholder`, `input_help_text`.
 * Die Darstellung `swatches` der Gruppe braucht keine Spalte (`display_type` VARCHAR). Nur Erweiterung, keine Startwerte.
 */
class Migration1794201100OptionInput extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794201100;
    }

    public function update(Connection $connection): void
    {
        $columns = [
            'ld_mensura_option_value' => [
                'color' => 'VARCHAR(7) NULL',
                'color_code' => 'VARCHAR(64) NULL',
                'input' => 'JSON NULL',
            ],
            'ld_mensura_option_value_translation' => [
                'input_label' => 'VARCHAR(255) NULL',
                'input_placeholder' => 'VARCHAR(255) NULL',
                'input_help_text' => 'LONGTEXT NULL',
            ],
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
