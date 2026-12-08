<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Migration\Migration1794200900MarginCorridorReset;
use PHPUnit\Framework\TestCase;

if (!class_exists(\Shopware\Core\Framework\Migration\MigrationStep::class)) {
    require_once __DIR__ . '/Stubs/ShopwareMigrationStep.php';
}

/**
 * Altkorridor 20/30 (KONZEPT 3.5a): nur genau 20/30 wird leer, alles andere bleibt.
 * Die Anweisung der Migration läuft hier gegen SQLite im Speicher (gleiches SQL ohne MySQL-Eigenheiten).
 */
final class MarginCorridorResetTest extends TestCase
{
    public function testOnlyExactOldCorridorIsCleared(): void
    {
        if (!\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('pdo_sqlite fehlt');
        }
        $pdo = new \PDO('sqlite::memory:', null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE `ld_mensura_calculation` (`technical_name` TEXT, `margin_min` DOUBLE NULL, `margin_max` DOUBLE NULL)');
        $rows = [
            'cd-alt' => [20.0, 30.0],     // Altkorridor → leer
            'eigen' => [22.0, 35.0],      // selbst eingetragen → bleibt
            'nur-min' => [20.0, 32.0],    // nur Mindestmarge 20 → bleibt
            'nur-max' => [18.0, 30.0],    // nur Zielmarge 30 → bleibt
            'halb' => [20.0, null],       // nicht das Paar → bleibt
            'leer' => [null, null],
        ];
        $insert = $pdo->prepare('INSERT INTO `ld_mensura_calculation` VALUES (?, ?, ?)');
        foreach ($rows as $name => [$min, $max]) {
            $insert->execute([$name, $min, $max]);
        }

        $statement = $pdo->prepare(Migration1794200900MarginCorridorReset::SQL);
        $statement->execute(['oldMin' => Migration1794200900MarginCorridorReset::OLD_MIN, 'oldMax' => Migration1794200900MarginCorridorReset::OLD_MAX]);
        self::assertSame(1, $statement->rowCount());

        $after = [];
        foreach ($pdo->query('SELECT * FROM `ld_mensura_calculation`')->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $after[$row['technical_name']] = [$row['margin_min'] === null ? null : (float) $row['margin_min'], $row['margin_max'] === null ? null : (float) $row['margin_max']];
        }
        $expected = $rows;
        $expected['cd-alt'] = [null, null];
        self::assertSame($expected, $after);

        // zweiter Lauf ändert nichts
        $statement->execute(['oldMin' => 20.0, 'oldMax' => 30.0]);
        self::assertSame(0, $statement->rowCount());
    }

    public function testStatementTouchesOnlyTheExactPair(): void
    {
        // läuft auch ohne pdo_sqlite (Container): beide Spalten, beide Bedingungen mit UND, keine weiteren Tabellen
        $sql = preg_replace('/\s+/', ' ', Migration1794200900MarginCorridorReset::SQL);
        self::assertSame('UPDATE `ld_mensura_calculation` SET `margin_min` = NULL, `margin_max` = NULL WHERE `margin_min` = :oldMin AND `margin_max` = :oldMax', $sql);
        self::assertSame([20.0, 30.0], [Migration1794200900MarginCorridorReset::OLD_MIN, Migration1794200900MarginCorridorReset::OLD_MAX]);
    }

    public function testTimestampAfterPreviousMigration(): void
    {
        self::assertSame(1794200900, (new Migration1794200900MarginCorridorReset())->getCreationTimestamp());
        self::assertGreaterThan(1794200800, (new Migration1794200900MarginCorridorReset())->getCreationTimestamp());
    }
}
