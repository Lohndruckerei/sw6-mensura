<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Repeat;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * `repeatOf` gegen `order_line_item` (Live-Version, `parent_id IS NULL`), Kunde über `order_customer`.
 * „Mensura-Position“ = Payload `ldMensura` vorhanden (eingefroren bei der Bestellung).
 */
class DbalRepeatOfLookup implements RepeatOfLookup
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function byLineItemId(string $lineItemId): array
    {
        if (!Uuid::isValid($lineItemId)) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(oli.id)) AS lineItemId, o.order_number AS orderNumber, oli.position AS position,
                    LOWER(HEX(oc.customer_id)) AS customerId,
                    JSON_CONTAINS_PATH(oli.payload, \'one\', \'$.ldMensura\') AS mensura
             FROM order_line_item oli
             INNER JOIN `order` o ON o.id = oli.order_id AND o.version_id = oli.order_version_id
             LEFT JOIN order_customer oc ON oc.order_id = o.id AND oc.order_version_id = o.version_id
             WHERE oli.id = :id AND oli.version_id = :live AND oli.parent_id IS NULL',
            ['id' => Uuid::fromHexToBytes($lineItemId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );

        return array_map(self::row(...), $rows);
    }

    public function byOrderPosition(string $orderNumber, int $position): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(oli.id)) AS lineItemId, o.order_number AS orderNumber, oli.position AS position,
                    LOWER(HEX(oc.customer_id)) AS customerId,
                    JSON_CONTAINS_PATH(oli.payload, \'one\', \'$.ldMensura\') AS mensura
             FROM `order` o
             LEFT JOIN order_customer oc ON oc.order_id = o.id AND oc.order_version_id = o.version_id
             LEFT JOIN order_line_item oli ON oli.order_id = o.id AND oli.order_version_id = o.version_id
                  AND oli.version_id = :live AND oli.parent_id IS NULL AND oli.position = :position
             WHERE o.order_number = :number AND o.version_id = :live',
            ['number' => $orderNumber, 'position' => $position, 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );

        return array_map(self::row(...), $rows);
    }

    public function positionsOfCustomer(string $customerId, int $limit, int $offset, ?string $lineItemId = null): array
    {
        if (!Uuid::isValid($customerId) || ($lineItemId !== null && !Uuid::isValid($lineItemId))) {
            return ['total' => 0, 'rows' => []];
        }
        $from = 'FROM order_line_item oli
             INNER JOIN `order` o ON o.id = oli.order_id AND o.version_id = oli.order_version_id
             INNER JOIN order_customer oc ON oc.order_id = o.id AND oc.order_version_id = o.version_id
             WHERE oc.customer_id = :customer AND o.version_id = :live AND oli.version_id = :live
               AND oli.parent_id IS NULL AND JSON_CONTAINS_PATH(oli.payload, \'one\', \'$.ldMensura\')';
        $params = ['customer' => Uuid::fromHexToBytes($customerId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)];
        if ($lineItemId !== null) {
            $from .= ' AND oli.id = :lineItem';
            $params['lineItem'] = Uuid::fromHexToBytes($lineItemId);
        }
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) ' . $from, $params);
        if ($total === 0) {
            return ['total' => 0, 'rows' => []];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(oli.id)) AS lineItemId, o.order_number AS orderNumber, oli.position AS position,
                    o.order_date_time AS orderDateTime, oli.label AS label,
                    JSON_EXTRACT(oli.payload, \'$.ldMensura\') AS ldMensura '
            . $from . ' ORDER BY o.order_date_time DESC, o.order_number DESC, oli.position ASC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            $params,
        );

        return ['total' => $total, 'rows' => array_map(static fn (array $row) => [
            'lineItemId' => (string) $row['lineItemId'],
            'orderNumber' => (string) $row['orderNumber'],
            'position' => (int) $row['position'],
            'orderDateTime' => $row['orderDateTime'] !== null ? (string) $row['orderDateTime'] : null,
            'label' => $row['label'] !== null ? (string) $row['label'] : null,
            'ldMensura' => $row['ldMensura'],
        ], $rows)];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{customerId: string|null, lineItemId: string|null, orderNumber: string, position: int|null, mensura: bool}
     */
    private static function row(array $row): array
    {
        return [
            'customerId' => $row['customerId'] !== null && $row['customerId'] !== '' ? (string) $row['customerId'] : null,
            'lineItemId' => $row['lineItemId'] !== null && $row['lineItemId'] !== '' ? (string) $row['lineItemId'] : null,
            'orderNumber' => (string) $row['orderNumber'],
            'position' => $row['position'] !== null ? (int) $row['position'] : null,
            'mensura' => (bool) $row['mensura'],
        ];
    }
}
