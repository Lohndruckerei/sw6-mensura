<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\PurchasePrice;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Mensura\Service\Integration\MaterialSuppliers;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Ein Lauf des EK-Abgleichs (umg-30-5 Punkt 5, INTEGRATION.md Abschnitt 10): Materialien mit Code des Lieferanten
 * laden, Lieferantenpreise je Code vergleichen, Stand und Bericht speichern. Die EK-Felder des Materials ändert nur
 * `takeOver = true` (Befehl `--uebernehmen`), den VK nie.
 *
 * Codes: eigene `supplierCodes` des Materials, ergänzt um die Materialzuordnung im LieferLotse (MaterialSuppliers).
 */
class PurchasePriceRun
{
    public function __construct(
        private readonly Connection $connection,
        private readonly MaterialSuppliers $materialSuppliers,
        private readonly EntityRepository $materialRepository,
    ) {
    }

    /**
     * Materialien mit Code bei diesem Lieferanten.
     *
     * @return array<string, list<array<string, mixed>>> Code → Materialien (ein Code kann an mehreren Materialien stehen)
     */
    public function materialsByCode(string $supplierId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(m.`id`)) AS id, m.`technical_name`, m.`price_purchase`, m.`minimum_price_purchase`, m.`tiers`,
                    m.`tier_basis`, m.`supplier_id`, m.`supplier_codes`, t.`name`
             FROM `ld_mensura_material` m
             LEFT JOIN `ld_mensura_material_translation` t ON t.`ld_mensura_material_id` = m.`id` AND t.`language_id` = :language',
            ['language' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)],
        );
        $materials = [];
        foreach ($rows as $row) {
            $materials[(string) $row['id']] = [
                'id' => (string) $row['id'],
                'technicalName' => (string) $row['technical_name'],
                'name' => $row['name'] !== null ? (string) $row['name'] : (string) $row['technical_name'],
                'pricePurchase' => $row['price_purchase'] !== null ? (float) $row['price_purchase'] : null,
                'minimumPricePurchase' => $row['minimum_price_purchase'] !== null ? (float) $row['minimum_price_purchase'] : null,
                'tiers' => $row['tiers'] !== null ? json_decode((string) $row['tiers'], true) : null,
                'tierBasis' => $row['tier_basis'],
                'supplierId' => $row['supplier_id'] !== null ? Uuid::fromBytesToHex((string) $row['supplier_id']) : null,
                'supplierCodes' => $row['supplier_codes'] !== null ? json_decode((string) $row['supplier_codes'], true) : null,
            ];
        }
        $byCode = [];
        $supplierId = strtolower($supplierId);
        foreach ($this->materialSuppliers->apply($materials) as $material) {
            foreach (\is_array($material['supplierCodes'] ?? null) ? $material['supplierCodes'] : [] as $entry) {
                if (\is_array($entry) && strtolower((string) ($entry['supplierId'] ?? '')) === $supplierId && trim((string) ($entry['code'] ?? '')) !== '') {
                    $byCode[self::codeKey((string) $entry['code'])][] = $material;
                }
            }
        }
        ksort($byCode);

        return $byCode;
    }

    /**
     * @param array<string, array{minimumPosition: ?float, tiers: array<string, float>}|null> $prices Code → Stand des Lieferanten
     * @param array<string, string>                                                            $errors Code → Meldung der Quelle
     *
     * @return array<string, mixed> Bericht (wie gespeichert)
     */
    public function run(string $supplierId, string $source, array $prices, array $errors = [], bool $dryRun = false, bool $takeOver = false): array
    {
        $supplierId = strtolower($supplierId);
        $byCode = $this->materialsByCode($supplierId);
        $normalizedPrices = [];
        foreach ($prices as $code => $state) {
            $normalizedPrices[self::codeKey((string) $code)] = $state;
        }
        $previous = $this->previous($supplierId);
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        $items = [];
        $count = ['checked' => 0, 'changed' => 0, 'new' => 0, 'unchanged' => 0, 'differsFromMensura' => 0, 'missing' => 0, 'takenOver' => 0];
        $writes = [];
        $updates = [];
        foreach ($byCode as $code => $materials) {
            $current = $normalizedPrices[$code] ?? null;
            foreach ($materials as $material) {
                $item = ['code' => $code, 'materialId' => $material['id'], 'technicalName' => $material['technicalName'], 'name' => $material['name']];
                if ($current === null) {
                    $item['status'] = 'missing';
                    $item['error'] = $errors[$code] ?? 'Lieferant nennt keinen Preis';
                    ++$count['missing'];
                    $items[] = $item;
                    continue;
                }
                $result = PurchasePriceCheck::compare($material, $previous[$material['id']] ?? null, $current);
                $item += $result + ['price' => $current];
                ++$count['checked'];
                ++$count[$result['status']];
                if ($result['againstMensura'] !== []) {
                    ++$count['differsFromMensura'];
                }
                if ($takeOver) {
                    $update = PurchasePriceCheck::takeOver($material, $current);
                    if ($update !== []) {
                        $updates[] = ['id' => $material['id']] + $update;
                        $item['takenOver'] = $update;
                        ++$count['takenOver'];
                    }
                }
                $writes[] = [$material['id'], $code, $current];
                $items[] = $item;
            }
        }
        // Codes aus der Quelle, die kein Material trägt (zur Pflege der Codes)
        $unknown = array_values(array_diff(array_keys(array_filter($normalizedPrices)), array_keys($byCode)));

        $report = [
            'supplierId' => $supplierId,
            'source' => $source,
            'createdAt' => $now,
            'dryRun' => $dryRun,
            'count' => $count,
            'items' => $items,
            'unknownCodes' => $unknown,
        ];
        if ($dryRun) {
            return $report;
        }

        $this->connection->transactional(function (Connection $connection) use ($writes, $supplierId, $source, $now, $report, $count): void {
            foreach ($writes as [$materialId, $code, $state]) {
                $connection->executeStatement(
                    'INSERT INTO `ld_mensura_purchase_price` (`id`, `material_id`, `supplier_id`, `code`, `price`, `source`, `checked_at`, `created_at`)
                     VALUES (:id, :material, :supplier, :code, :price, :source, :now, :now)
                     ON DUPLICATE KEY UPDATE `code` = VALUES(`code`), `price` = VALUES(`price`), `source` = VALUES(`source`),
                        `checked_at` = VALUES(`checked_at`), `updated_at` = VALUES(`checked_at`)',
                    [
                        'id' => Uuid::randomBytes(),
                        'material' => Uuid::fromHexToBytes($materialId),
                        'supplier' => Uuid::fromHexToBytes($supplierId),
                        'code' => $code,
                        'price' => json_encode($state, \JSON_THROW_ON_ERROR),
                        'source' => mb_substr($source, 0, 64),
                        'now' => $now,
                    ],
                );
            }
            $connection->executeStatement(
                'INSERT INTO `ld_mensura_purchase_price_run` (`id`, `supplier_id`, `source`, `checked`, `changed`, `report`, `created_at`)
                 VALUES (:id, :supplier, :source, :checked, :changed, :report, :now)',
                [
                    'id' => Uuid::randomBytes(),
                    'supplier' => Uuid::fromHexToBytes($supplierId),
                    'source' => mb_substr($source, 0, 64),
                    'checked' => $count['checked'],
                    'changed' => $count['changed'],
                    'report' => json_encode($report, \JSON_THROW_ON_ERROR),
                    'now' => $now,
                ],
            );
        });
        if ($updates !== []) {
            // über die DAL, damit Katalog-Zwischenspeicher und Listenpreise wie bei einer Pflege im Admin nachziehen
            $this->materialRepository->update($updates, Context::createDefaultContext());
        }

        return $report;
    }

    /**
     * Letzte Läufe (neueste zuerst), ohne die Einzelzeilen.
     *
     * @return list<array<string, mixed>>
     */
    public function runs(int $limit = 12): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS id, LOWER(HEX(`supplier_id`)) AS supplierId, `source`, `checked`, `changed`, `created_at` AS createdAt
             FROM `ld_mensura_purchase_price_run` ORDER BY `created_at` DESC LIMIT ' . max(1, min(100, $limit)),
        );

        return array_map(static fn (array $row): array => ['checked' => (int) $row['checked'], 'changed' => (int) $row['changed']] + $row, $rows);
    }

    /** @return array<string, mixed>|null Bericht eines Laufs */
    public function report(string $runId): ?array
    {
        if (!Uuid::isValid($runId)) {
            return null;
        }
        $report = $this->connection->fetchOne('SELECT `report` FROM `ld_mensura_purchase_price_run` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($runId)]);

        return \is_string($report) ? json_decode($report, true) : null;
    }

    /** Codes vergleichbar machen: ohne Leerzeichen, groß („p124 / m29“ = „P124/M29“) */
    public static function codeKey(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $code));
    }

    /** @return array<string, array{minimumPosition: ?float, tiers: array<string, float>}> Material-ID → letzter Stand */
    private function previous(string $supplierId): array
    {
        $rows = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(`material_id`)), `price` FROM `ld_mensura_purchase_price` WHERE `supplier_id` = :supplier',
            ['supplier' => Uuid::fromHexToBytes($supplierId)],
        );
        $previous = [];
        foreach ($rows as $materialId => $price) {
            $state = json_decode((string) $price, true);
            if (\is_array($state)) {
                $previous[(string) $materialId] = ['minimumPosition' => $state['minimumPosition'] ?? null, 'tiers' => \is_array($state['tiers'] ?? null) ? $state['tiers'] : []];
            }
        }

        return $previous;
    }
}
