<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Druckangaben je Optionswert (M25-1, INTEGRATION.md 1 „Druckangaben `print`“). Nur Erweiterung:
 * - `print_sides` (1|2), `print_white` (none|partial|full), `print_white_order` (under|over|only), leer = keine Angabe
 * - Startwerte für die vorhandenen Werte über Gruppe + technischen Namen, je Feld nur, wo es noch leer ist.
 *   Unklare Fälle bleiben leer (null) und werden im Admin gepflegt.
 */
class Migration1794200700PrintSpec extends MigrationStep
{
    /**
     * Gruppe => Wert => [Seiten, Weißdruck, Weiß-Reihenfolge]; null = keine Angabe.
     *
     * @var array<string, array<string, array{0: ?int, 1: ?string, 2: ?string}>>
     */
    public const DEFAULTS = [
        // Platten
        'farbigkeit' => [
            '4-0' => [1, 'none', null],
            '4-4' => [2, 'none', null],
            '0-0' => [null, 'none', null],
            '4-0w-partiell' => [1, 'partial', 'under'],
            '4-0w-voll' => [1, 'full', 'under'],
            '5-0-dn' => [1, 'full', 'over'],
            '5-5-partiell' => [2, 'partial', 'under'],
            '5-5-voll' => [2, 'full', 'under'],
        ],
        // Folien: Seiten aus `druck`, Weiß aus `weissdruck`
        'druck' => [
            '1-motiv' => [1, null, null],
            'mehrseitig' => [null, null, null],
            'kein-druck' => [null, 'none', null],
        ],
        'weissdruck' => [
            'kein-weissdruck' => [null, 'none', null],
            'weissdruck-partiell-4c' => [null, 'partial', null],
            '4c-weissdruck-partiell' => [null, 'partial', 'over'],
            'weissdruck-partiell-kein-4c' => [null, 'partial', 'only'],
            'weissdruck-flaechig-4c' => [null, 'full', null],
            '4c-weissdruck-flaechig' => [null, 'full', null],
            'weissdruck-flaechig-kein-4c' => [null, 'full', 'only'],
        ],
    ];

    public function getCreationTimestamp(): int
    {
        return 1794200700;
    }

    public function update(Connection $connection): void
    {
        $columns = [
            'print_sides' => 'TINYINT NULL',
            'print_white' => 'VARCHAR(16) NULL',
            'print_white_order' => 'VARCHAR(16) NULL',
        ];
        foreach ($columns as $column => $definition) {
            if (!$this->columnExists($connection, 'ld_mensura_option_value', $column)) {
                $connection->executeStatement(\sprintf('ALTER TABLE `ld_mensura_option_value` ADD COLUMN `%s` %s', $column, $definition));
            }
        }

        foreach (self::DEFAULTS as $group => $values) {
            foreach ($values as $value => [$sides, $white, $order]) {
                if ($sides === null && $white === null && $order === null) {
                    continue;
                }
                $connection->executeStatement(
                    'UPDATE `ld_mensura_option_value` v
                        INNER JOIN `ld_mensura_option_group` g ON g.`id` = v.`option_group_id`
                        SET v.`print_sides` = COALESCE(v.`print_sides`, :sides),
                            v.`print_white` = COALESCE(v.`print_white`, :white),
                            v.`print_white_order` = COALESCE(v.`print_white_order`, :whiteOrder)
                        WHERE g.`technical_name` = :grp AND v.`technical_name` = :val',
                    ['sides' => $sides, 'white' => $white, 'whiteOrder' => $order, 'grp' => $group, 'val' => $value],
                );
            }
        }
    }
}
