<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Storefront;

/**
 * HTTP-Cache der Produktseite mit serverseitigen Konfigurator-Daten (ENTWICKLUNG „Cache“) – reine Regeln, ohne Shopware:
 * - (a) Kundengruppe im Cache-Hash, nur wenn sie von der Standardgruppe des Verkaufskanals abweicht
 *   (Mensura-Aufschläge und -Staffeln hängen an der Gruppe, nicht an Regeln; Shopwares Hash kennt die Gruppe nicht)
 * - (b) Cache-Tag an Produktseiten mit Erweiterung; Schreiben in Mensura-Stammdaten verwirft es
 */
final class ConfiguratorCache
{
    public const TAG = 'ld-mensura-configurator';
    public const HASH_PART = 'ld-mensura-customer-group';

    /** Bestellungs-Schnappschüsse ändern keine Konfigurator-Daten – sonst verwürfe jede Bestellung den Cache. */
    private const IGNORED = ['ld_mensura_order_line_item', 'ld_mensura_order_line_item_logistics'];

    /** Teil für den Cache-Hash oder null (Standardgruppe: Hash bleibt wie bei Shopware). */
    public static function customerGroupPart(?string $customerGroupId, ?string $defaultCustomerGroupId): ?string
    {
        if ($customerGroupId === null || $customerGroupId === '' || $customerGroupId === $defaultCustomerGroupId) {
            return null;
        }

        return $customerGroupId;
    }

    /**
     * Betrifft das Schreiben die Konfigurator-Daten? Jede Mensura-Entity außer den Bestellungs-Schnappschüssen.
     *
     * @param iterable<string> $entityNames
     */
    public static function invalidates(iterable $entityNames): bool
    {
        foreach ($entityNames as $name) {
            if (str_starts_with($name, 'ld_mensura_') && !\in_array($name, self::IGNORED, true)) {
                return true;
            }
        }

        return false;
    }
}
