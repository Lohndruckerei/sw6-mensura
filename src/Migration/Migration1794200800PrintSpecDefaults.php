<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Weitere Startwerte der Druckangaben (M26-2, Benutzerentscheidung Runde 26 a/a/a; INTEGRATION.md 1 „Druckangaben `print`“).
 * Ergänzt Migration1794200700PrintSpec für Werte, die dort bewusst leer blieben. Je Feld nur, wo es noch NULL ist –
 * ein im Admin gepflegter Wert wird nie überschrieben. `farbigkeit/5-0-dn` (1/full/over) bleibt unverändert.
 */
class Migration1794200800PrintSpecDefaults extends MigrationStep
{
    /**
     * Gruppe => Wert => Spalte => Startwert.
     *
     * @var array<string, array<string, array<string, int|string>>>
     */
    public const DEFAULTS = [
        // a: mehrseitig = ein Motiv je Seite → einseitig bedruckt
        'druck' => [
            'mehrseitig' => ['print_sides' => 1],
        ],
        // a: „Weißdruck … + 4C“ = Weiß unter den Farben, „4C + Weißdruck flächig“ = Weiß darüber (Konterdruck)
        'weissdruck' => [
            'weissdruck-partiell-4c' => ['print_white_order' => 'under'],
            'weissdruck-flaechig-4c' => ['print_white_order' => 'under'],
            '4c-weissdruck-flaechig' => ['print_white_order' => 'over'],
        ],
    ];

    public function getCreationTimestamp(): int
    {
        return 1794200800;
    }

    public function update(Connection $connection): void
    {
        foreach (self::DEFAULTS as $group => $values) {
            foreach ($values as $value => $columns) {
                foreach ($columns as $column => $default) {
                    $connection->executeStatement(
                        \sprintf(
                            'UPDATE `ld_mensura_option_value` v
                                INNER JOIN `ld_mensura_option_group` g ON g.`id` = v.`option_group_id`
                                SET v.`%1$s` = :val
                                WHERE v.`%1$s` IS NULL AND g.`technical_name` = :grp AND v.`technical_name` = :name',
                            $column,
                        ),
                        ['val' => $default, 'grp' => $group, 'name' => $value],
                    );
                }
            }
        }
    }
}
