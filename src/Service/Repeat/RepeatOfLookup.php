<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Repeat;

/**
 * Datenbankzugriff für `repeatOf` (Live-Version, nur Positionen auf oberster Ebene). Eigene Schnittstelle, damit die
 * Regeln (`RepeatOf`, `RepeatOfResolver`) ohne Shopware im Unit-Test laufen.
 */
interface RepeatOfLookup
{
    /**
     * Position zur ID (0 oder 1 Zeile).
     *
     * @return list<array{customerId: string|null, lineItemId: string|null, orderNumber: string, position: int|null, mensura: bool}>
     */
    public function byLineItemId(string $lineItemId): array;

    /**
     * Je Bestellung mit dieser Nummer eine Zeile; `lineItemId`/`position` null, wenn die Bestellung die Position nicht hat.
     *
     * @return list<array{customerId: string|null, lineItemId: string|null, orderNumber: string, position: int|null, mensura: bool}>
     */
    public function byOrderPosition(string $orderNumber, int $position): array;

    /**
     * Frühere Mensura-Positionen eines Kunden, neueste Bestellung zuerst, darin nach Position; mit `$lineItemId` nur diese.
     *
     * @return array{total: int, rows: list<array{lineItemId: string, orderNumber: string, position: int|string, orderDateTime: string|null, label: string|null, ldMensura: string|array|null}>}
     */
    public function positionsOfCustomer(string $customerId, int $limit, int $offset, ?string $lineItemId = null): array;
}
