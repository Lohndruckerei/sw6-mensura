<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Core\Checkout\OrderLineItem\MensuraOrderLineItemDefinition;
use Lohndruckerei\Mensura\Core\Checkout\OrderLineItem\MensuraOrderLineItemLogisticsDefinition;
use Lohndruckerei\Mensura\Extension\OrderLineItemExtension;
use Lohndruckerei\Mensura\Migration\Migration1794201200SnapshotLiveVersion;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Order\Aggregate\OrderDeliveryPosition\OrderDeliveryPositionDefinition;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemDefinition;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItemDownload\OrderLineItemDownloadDefinition;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Write\ClonePayloadBuilder;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\WriteCommandQueue;
use Shopware\Core\Framework\DataAbstractionLayer\Write\EntityExistence;
use Shopware\Core\Framework\DataAbstractionLayer\Write\EntityWriteGatewayInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Write\WriteContext;
use Shopware\Core\Framework\DataAbstractionLayer\Write\WriteParameterBag;
use Shopware\Core\Test\Stub\DataAbstractionLayer\StaticDefinitionInstanceRegistry;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Validator\Validation;

if (!class_exists(StaticDefinitionInstanceRegistry::class) && is_file('/var/www/html/vendor/autoload.php')) {
    require_once '/var/www/html/vendor/autoload.php';
}
if (!class_exists(\Shopware\Core\Framework\Migration\MigrationStep::class)) {
    require_once __DIR__ . '/Stubs/ShopwareMigrationStep.php';
}

/**
 * Bestellversionen (z. B. „document“ beim Erstellen einer Rechnung) dürfen den Rechenweg- und Logistik-Schnappschuss
 * nicht mitklonen: unsere Tabellen sind nicht versioniert, der Klon überschrieb die Live-Zeile mit derselben `id`.
 * Dazu die Reparatur-Migration, die solche Zeilen auf Live zurücklegt.
 * Eigener Prozess: andere Tests legen ohne Shopware Ersatzklassen an (Stubs/), hier gilt das echte Shopware.
 */
#[RunTestsInSeparateProcesses]
final class VersionSnapshotTest extends TestCase
{
    /**
     * `orderRepository->createVersion` lädt die zu klonenden Daten mit den Assoziationen, die
     * `ClonePayloadBuilder::addCloneAssociations` aus den klonrelevanten CascadeDelete-Flags ableitet (VersionManager).
     * Hier läuft genau dieser Shopware-Code gegen die echte Positionsdefinition samt Mensura-Erweiterung.
     */
    public function testCreateVersionDoesNotCloneSnapshots(): void
    {
        $associations = array_keys($this->cloneCriteria(new OrderLineItemExtension())->getAssociations());

        self::assertNotContains('ldMensura', $associations);
        self::assertNotContains('ldMensuraLogistics', $associations);
        // Gegenprobe: Shopwares eigene Positionsdaten werden weiter geklont, der Aufbau stimmt also
        self::assertContains('children', $associations);
    }

    public function testOldFlagWouldHaveClonedSnapshots(): void
    {
        // dieselbe Erweiterung mit dem bisherigen Flag – belegt, dass der Test den Fehler erkennt
        $old = new class extends OrderLineItemExtension {
            public function extendFields(\Shopware\Core\Framework\DataAbstractionLayer\FieldCollection $collection): void
            {
                parent::extendFields($collection);
                foreach ($collection as $field) {
                    if (\in_array($field->getPropertyName(), ['ldMensura', 'ldMensuraLogistics'], true)) {
                        $field->removeFlag(CascadeDelete::class)->addFlags(new CascadeDelete());
                    }
                }
            }
        };
        $associations = array_keys($this->cloneCriteria($old)->getAssociations());

        self::assertContains('ldMensura', $associations);
        self::assertContains('ldMensuraLogistics', $associations);
    }

    public function testSnapshotsStillDeletedWithLineItem(): void
    {
        $this->requireShopware();
        $collection = new \Shopware\Core\Framework\DataAbstractionLayer\FieldCollection();
        (new OrderLineItemExtension())->extendFields($collection);
        $byName = [];
        foreach ($collection as $field) {
            $byName[$field->getPropertyName()] = $field;
        }
        foreach (['ldMensura', 'ldMensuraLogistics'] as $name) {
            $flag = ($byName[$name] ?? null)?->getFlag(CascadeDelete::class);
            self::assertInstanceOf(CascadeDelete::class, $flag, $name);
            self::assertFalse($flag->isCloneRelevant(), $name);
        }
    }

    public function testPickOneRowPerLineItem(): void
    {
        $rows = [
            ['id' => 'neu', 'line_item_id' => 'p1'],
            ['id' => 'alt', 'line_item_id' => 'p1'],
            ['id' => 'x', 'line_item_id' => 'p2'],
        ];
        self::assertSame(['neu', 'x'], Migration1794201200SnapshotLiveVersion::pick($rows));
    }

    public function testStatementsOnlyUpdate(): void
    {
        foreach ([Migration1794201200SnapshotLiveVersion::SELECT_SQL, Migration1794201200SnapshotLiveVersion::UPDATE_SQL] as $sql) {
            self::assertDoesNotMatchRegularExpression('/\b(DELETE|DROP|TRUNCATE|INSERT)\b/i', $sql);
        }
        self::assertStringStartsWith('UPDATE ', Migration1794201200SnapshotLiveVersion::UPDATE_SQL);
        self::assertSame(['ld_mensura_order_line_item', 'ld_mensura_order_line_item_logistics'], Migration1794201200SnapshotLiveVersion::TABLES);
        self::assertSame(1794201200, (new Migration1794201200SnapshotLiveVersion())->getCreationTimestamp());
        if (class_exists(Defaults::class)) {
            self::assertSame(Defaults::LIVE_VERSION, Migration1794201200SnapshotLiveVersion::LIVE_VERSION);
        }
    }

    /**
     * Reparatur gegen MySQL (wie im Shop: Unique-Key, Fremdschlüssel mit ON UPDATE CASCADE) in einer eigenen,
     * danach gelöschten Datenbank – die Shop-Datenbank bleibt unberührt. Ohne erreichbares MySQL übersprungen.
     */
    public function testRepairAgainstMysql(): void
    {
        $pdo = $this->scratchDatabase();
        $live = hex2bin(Migration1794201200SnapshotLiveVersion::LIVE_VERSION);
        $doc = random_bytes(16);
        $edit = random_bytes(16);
        $id = static fn (): string => random_bytes(16);
        [$p1, $p2, $p3, $p4, $p5] = [$id(), $id(), $id(), $id(), $id()];

        $oli = $pdo->prepare('INSERT INTO `order_line_item` (`id`, `version_id`) VALUES (?, ?)');
        foreach ([[$p1, $live], [$p1, $doc], [$p2, $live], [$p3, $live], [$p3, $doc], [$p4, $doc], [$p5, $live], [$p5, $doc], [$p5, $edit]] as $row) {
            $oli->execute($row);
        }
        $snap = $pdo->prepare('INSERT INTO `ld_mensura_order_line_item` (`id`, `order_line_item_id`, `order_line_item_version_id`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, ?)');
        $rows = [
            'p1-doc' => [$p1, $doc, '2026-12-01 10:00:00.000', null],   // vom Klon verschoben → zurück auf Live
            'p2-live' => [$p2, $live, '2026-12-01 10:00:00.000', null],  // in Ordnung → bleibt
            'p3-live' => [$p3, $live, '2026-12-01 10:00:00.000', null],  // Live-Zeile vorhanden …
            'p3-doc' => [$p3, $doc, '2026-12-01 10:00:00.000', null],    // … daher bleibt diese an der Version
            'p4-doc' => [$p4, $doc, '2026-12-01 10:00:00.000', null],    // Position gibt es nur in der Version → bleibt
            'p5-alt' => [$p5, $doc, '2026-12-01 10:00:00.000', null],    // zwei Kandidaten: ältere bleibt …
            'p5-neu' => [$p5, $edit, '2026-12-01 10:00:00.000', '2026-12-02 09:00:00.000'], // … neuere zurück
        ];
        $ids = [];
        foreach ($rows as $name => [$lineItem, $version, $created, $updated]) {
            $ids[$name] = $id();
            $snap->execute([$ids[$name], $lineItem, $version, $created, $updated]);
        }
        $logistics = $id();
        $pdo->prepare('INSERT INTO `ld_mensura_order_line_item_logistics` (`id`, `order_line_item_id`, `order_line_item_version_id`, `created_at`) VALUES (?, ?, ?, ?)')
            ->execute([$logistics, $p1, $doc, '2026-12-01 10:00:00.000']);

        $moved = $this->runRepair($pdo);
        self::assertSame(['ld_mensura_order_line_item' => 2, 'ld_mensura_order_line_item_logistics' => 1], $moved);

        $version = static function (string $table, string $rowId) use ($pdo): string {
            $statement = $pdo->prepare(\sprintf('SELECT `order_line_item_version_id` FROM `%s` WHERE `id` = ?', $table));
            $statement->execute([$rowId]);

            return (string) $statement->fetchColumn();
        };
        $expected = ['p1-doc' => $live, 'p2-live' => $live, 'p3-live' => $live, 'p3-doc' => $doc, 'p4-doc' => $doc, 'p5-alt' => $doc, 'p5-neu' => $live];
        foreach ($expected as $name => $want) {
            self::assertSame(bin2hex($want), bin2hex($version('ld_mensura_order_line_item', $ids[$name])), $name);
        }
        self::assertSame(bin2hex($live), bin2hex($version('ld_mensura_order_line_item_logistics', $logistics)));
        self::assertSame(7, (int) $pdo->query('SELECT COUNT(*) FROM `ld_mensura_order_line_item`')->fetchColumn(), 'nichts gelöscht');

        // zweiter Lauf ändert nichts
        self::assertSame(['ld_mensura_order_line_item' => 0, 'ld_mensura_order_line_item_logistics' => 0], $this->runRepair($pdo));
    }

    /** @return array<string, int> */
    private function runRepair(\PDO $pdo): array
    {
        $live = hex2bin(Migration1794201200SnapshotLiveVersion::LIVE_VERSION);

        return Migration1794201200SnapshotLiveVersion::repair(
            static function (string $sql) use ($pdo, $live): array {
                $statement = $pdo->prepare($sql);
                $statement->execute(['live' => $live]);

                return $statement->fetchAll(\PDO::FETCH_ASSOC);
            },
            static function (string $sql, string $rowId) use ($pdo, $live): int {
                $statement = $pdo->prepare($sql);
                $statement->execute(['live' => $live, 'id' => $rowId]);

                return $statement->rowCount();
            },
        );
    }

    private function scratchDatabase(): \PDO
    {
        if (!\in_array('mysql', \PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('pdo_mysql fehlt');
        }
        try {
            $pdo = new \PDO('mysql:host=127.0.0.1', 'root', 'root', [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_EMULATE_PREPARES => true]);
        } catch (\PDOException) {
            self::markTestSkipped('kein MySQL erreichbar');
        }
        $name = 'ld_mensura_test_' . bin2hex(random_bytes(4));
        $pdo->exec(\sprintf('CREATE DATABASE `%s`', $name));
        $this->dropDatabase = static fn () => $pdo->exec(\sprintf('DROP DATABASE IF EXISTS `%s`', $name));
        $pdo->exec(\sprintf('USE `%s`', $name));
        $pdo->exec('CREATE TABLE `order_line_item` (`id` BINARY(16) NOT NULL, `version_id` BINARY(16) NOT NULL, PRIMARY KEY (`id`, `version_id`)) ENGINE=InnoDB');
        foreach (['ld_mensura_order_line_item' => 'uniq.snap', 'ld_mensura_order_line_item_logistics' => 'uniq.logistics'] as $table => $unique) {
            $pdo->exec(\sprintf(<<<'SQL'
CREATE TABLE `%1$s` (
    `id` BINARY(16) NOT NULL,
    `order_line_item_id` BINARY(16) NOT NULL,
    `order_line_item_version_id` BINARY(16) NOT NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `%2$s` (`order_line_item_id`, `order_line_item_version_id`),
    CONSTRAINT `fk.%1$s` FOREIGN KEY (`order_line_item_id`, `order_line_item_version_id`)
        REFERENCES `order_line_item` (`id`, `version_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB
SQL, $table, $unique));
        }

        return $pdo;
    }

    /** @var (\Closure(): mixed)|null */
    private ?\Closure $dropDatabase = null;

    protected function tearDown(): void
    {
        if ($this->dropDatabase !== null) {
            ($this->dropDatabase)();
            $this->dropDatabase = null;
        }
    }

    private function cloneCriteria(OrderLineItemExtension $extension): Criteria
    {
        $this->requireShopware();
        $definition = new OrderLineItemDefinition();
        $definition->addExtension($extension);
        new StaticDefinitionInstanceRegistry(
            [
                $definition,
                OrderDeliveryPositionDefinition::class,
                OrderLineItemDownloadDefinition::class,
                MensuraOrderLineItemDefinition::class,
                MensuraOrderLineItemLogisticsDefinition::class,
            ],
            Validation::createValidator(),
            new class implements EntityWriteGatewayInterface {
                public function prefetchExistences(WriteParameterBag $parameterBag): void
                {
                }

                public function getExistence(EntityDefinition $definition, array $primaryKey, array $data, WriteCommandQueue $commandQueue): EntityExistence
                {
                    throw new \LogicException('nicht benötigt');
                }

                public function execute(array $commands, ?WriteContext $context = null): void
                {
                }
            },
        );
        $criteria = new Criteria();
        (new ClonePayloadBuilder(new NativeClock()))->addCloneAssociations($definition, $criteria, true, Context::createDefaultContext());

        return $criteria;
    }

    private function requireShopware(): void
    {
        if (!class_exists(StaticDefinitionInstanceRegistry::class)) {
            self::markTestSkipped('Shopware nicht verfügbar (nur im Container)');
        }
    }
}
