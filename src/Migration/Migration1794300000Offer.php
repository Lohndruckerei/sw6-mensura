<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Migration\Traits\ImportTranslationsTrait;
use Shopware\Core\Migration\Traits\Translations;

/**
 * Angebot als PDF (docs/contract/README.md „Angebot als PDF“): gespeicherte Angebote `ld_mensura_offer` (nie EK) und
 * Nummernkreis `ld_mensura_offer` (AN-{n}, fortlaufend ab 10000). IDs von Kunde, Verkaufskanal usw. ohne
 * Fremdschlüssel, damit ein Angebot das Löschen eines Kunden übersteht.
 */
class Migration1794300000Offer extends MigrationStep
{
    use ImportTranslationsTrait;

    public const NUMBER_RANGE = 'ld_mensura_offer';

    public function getCreationTimestamp(): int
    {
        return 1794300000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_mensura_offer` (
    `id` BINARY(16) NOT NULL,
    `offer_number` VARCHAR(64) NOT NULL,
    `sales_channel_id` BINARY(16) NOT NULL,
    `language_id` BINARY(16) NOT NULL,
    `currency_id` BINARY(16) NOT NULL,
    `customer_id` BINARY(16) NULL,
    `customer_group_id` BINARY(16) NULL,
    `product_id` BINARY(16) NOT NULL,
    `offer_date` DATE NOT NULL,
    `valid_until` DATE NOT NULL,
    `net_total` DOUBLE NOT NULL,
    `gross_total` DOUBLE NOT NULL,
    `configuration` JSON NOT NULL,
    `content` JSON NOT NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_mensura_offer.offer_number` (`offer_number`),
    KEY `idx.ld_mensura_offer.customer` (`customer_id`),
    CONSTRAINT `json.ld_mensura_offer.configuration` CHECK (JSON_VALID(`configuration`)),
    CONSTRAINT `json.ld_mensura_offer.content` CHECK (JSON_VALID(`content`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $now = (new \DateTime())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $typeId = $connection->fetchOne('SELECT `id` FROM `number_range_type` WHERE `technical_name` = :name', ['name' => self::NUMBER_RANGE]);
        if ($typeId !== false) {
            return;
        }
        $typeId = Uuid::randomBytes();
        $connection->insert('number_range_type', ['id' => $typeId, 'technical_name' => self::NUMBER_RANGE, 'global' => 0, 'created_at' => $now]);
        $this->importTranslation('number_range_type_translation', new Translations(
            ['number_range_type_id' => $typeId, 'type_name' => 'Angebot (Mensura)'],
            ['number_range_type_id' => $typeId, 'type_name' => 'Quotation (Mensura)'],
        ), $connection);
        $rangeId = Uuid::randomBytes();
        $connection->insert('number_range', ['id' => $rangeId, 'type_id' => $typeId, 'global' => 1, 'pattern' => 'AN-{n}', 'start' => 10000, 'created_at' => $now]);
        $this->importTranslation('number_range_translation', new Translations(
            ['number_range_id' => $rangeId, 'name' => 'Angebote aus dem Konfigurator'],
            ['number_range_id' => $rangeId, 'name' => 'Quotations from the configurator'],
        ), $connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
