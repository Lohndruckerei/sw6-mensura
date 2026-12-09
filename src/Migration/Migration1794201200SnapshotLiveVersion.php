<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Schnappschüsse zurück an die Live-Bestellung (Bugfix Versionsklon).
 *
 * Bis zu diesem Stand trugen `orderLineItem.extensions.ldMensura` und `ldMensuraLogistics` ein klonrelevantes
 * `CascadeDelete`. Legte Shopware eine Bestellversion an (z. B. „document“ beim Erstellen einer Rechnung), überschrieb
 * der Klon unsere nicht versionierte Zeile mit derselben `id` und hängte sie an die Version. Diese Migration legt solche
 * Zeilen auf Live zurück:
 * - nur Zeilen, deren `order_line_item_version_id` nicht Live ist,
 * - nur wenn die Position in Live existiert (Fremdschlüssel),
 * - nur wenn für die Position noch keine Live-Zeile existiert (Unique-Key `order_line_item_id` + Version);
 *   mehrere Kandidaten für dieselbe Position: die zuletzt geänderte gewinnt, die übrigen bleiben unverändert.
 * Nur UPDATE, nichts wird gelöscht; ein zweiter Lauf ändert nichts.
 */
class Migration1794201200SnapshotLiveVersion extends MigrationStep
{
    /** Defaults::LIVE_VERSION */
    public const LIVE_VERSION = '0fa91ce3e96a4bc2be4bd9ce752c3425';

    public const TABLES = ['ld_mensura_order_line_item', 'ld_mensura_order_line_item_logistics'];

    public const SELECT_SQL = <<<'SQL'
SELECT `s`.`id` AS `id`, `s`.`order_line_item_id` AS `line_item_id`
FROM `%1$s` `s`
INNER JOIN `order_line_item` `oli` ON `oli`.`id` = `s`.`order_line_item_id` AND `oli`.`version_id` = :live
WHERE `s`.`order_line_item_version_id` <> :live
  AND NOT EXISTS (SELECT 1 FROM `%1$s` `l` WHERE `l`.`order_line_item_id` = `s`.`order_line_item_id` AND `l`.`order_line_item_version_id` = :live)
ORDER BY COALESCE(`s`.`updated_at`, `s`.`created_at`) DESC, `s`.`id`
SQL;

    public const UPDATE_SQL = 'UPDATE `%1$s` SET `order_line_item_version_id` = :live WHERE `id` = :id AND `order_line_item_version_id` <> :live';

    public function getCreationTimestamp(): int
    {
        return 1794201200;
    }

    public function update(Connection $connection): void
    {
        $live = hex2bin(self::LIVE_VERSION);
        self::repair(
            static fn (string $sql): array => $connection->fetchAllAssociative($sql, ['live' => $live]),
            static fn (string $sql, string $id): int => (int) $connection->executeStatement($sql, ['live' => $live, 'id' => $id]),
        );
    }

    /**
     * @param callable(string): list<array{id: string, line_item_id: string}> $fetch     liefert Kandidaten zu SELECT_SQL
     * @param callable(string, string): int                                   $execute   führt UPDATE_SQL für eine `id` aus
     *
     * @return array<string, int> zurückgelegte Zeilen je Tabelle
     */
    public static function repair(callable $fetch, callable $execute): array
    {
        $moved = [];
        foreach (self::TABLES as $table) {
            $moved[$table] = 0;
            foreach (self::pick($fetch(\sprintf(self::SELECT_SQL, $table))) as $id) {
                $moved[$table] += $execute(\sprintf(self::UPDATE_SQL, $table), $id);
            }
        }

        return $moved;
    }

    /**
     * Je Position höchstens eine Zeile (die erste, also die zuletzt geänderte), damit der Unique-Key hält.
     *
     * @param list<array{id: string, line_item_id: string}> $rows
     *
     * @return list<string> ids
     */
    public static function pick(array $rows): array
    {
        $seen = [];
        $ids = [];
        foreach ($rows as $row) {
            if (isset($seen[$row['line_item_id']])) {
                continue;
            }
            $seen[$row['line_item_id']] = true;
            $ids[] = $row['id'];
        }

        return $ids;
    }
}
