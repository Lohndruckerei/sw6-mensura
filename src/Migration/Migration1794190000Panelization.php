<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Modul Teilung und Rohformate (docs/FOLIEN.md, Entscheidungen 29.11.2026) – nur Erweiterungen bestehender Tabellen:
 * - Material: `raw_formats` (JSON [{width, length|null}], Rolle = Länge leer), `panelization` (Teilung erlaubt),
 *   `panel_overlap` (Standard-Überlappung in mm, Platte meist 0)
 * - Optionswert: `print_margin` (nicht bedruckbarer Rand in mm, z. B. Durchschneiden 100), `panel_mode`
 *   (auto/custom/individual für Werte der Teilungsgruppe), `min_delivery_days` (empfohlene Mindest-Produktionszeit)
 * - Kalkulation × Optionswert: `print_margin` (abweichender Rand je Kalkulation/Material)
 * - Optionsgruppe: `visible_when` (z. B. `oversize` = nur, wenn das Format in kein Rohformat passt)
 */
class Migration1794190000Panelization extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1794190000;
    }

    public function update(Connection $connection): void
    {
        $columns = [
            'ld_mensura_material' => [
                'raw_formats' => 'JSON NULL, ADD CONSTRAINT `json.ld_mensura_material.raw_formats` CHECK (JSON_VALID(`raw_formats`))',
                'panelization' => 'TINYINT(1) NOT NULL DEFAULT 0',
                'panel_overlap' => 'INT NULL',
            ],
            'ld_mensura_option_value' => [
                'print_margin' => 'INT NULL',
                'panel_mode' => 'VARCHAR(16) NULL',
                'min_delivery_days' => 'INT NULL',
            ],
            'ld_mensura_calculation_option_value' => [
                'print_margin' => 'INT NULL',
            ],
            'ld_mensura_option_group' => [
                'visible_when' => 'VARCHAR(16) NULL',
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
