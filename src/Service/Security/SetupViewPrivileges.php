<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Security;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Leserechte hinter dem Schlüssel „Einrichtung ansehen“ `ld_mensura.setup_view` (INTEGRATION.md 13). Die Administration
 * trägt sie beim Speichern einer Rolle selbst ein; vergibt ein anderes Plugin (Ordo) oder ein Skript nur den Schlüssel,
 * ergänzt Mensura sie hier, damit die Einrichtung nicht mit 403 lädt. Liste wie `SETUP_VIEW` in
 * `app/administration/src/module/ld-mensura/acl/index.js`; nur lesen, keine Einkaufspreise, kein Logistikanteil.
 */
final class SetupViewPrivileges
{
    public const KEY = 'ld_mensura.setup_view';

    private const ENTITIES = [
        'ld_mensura_calculation', 'ld_mensura_calculation_material', 'ld_mensura_calculation_option_value',
        'ld_mensura_material', 'ld_mensura_material_translation',
        'ld_mensura_option_group', 'ld_mensura_option_group_translation',
        'ld_mensura_option_value', 'ld_mensura_option_value_translation',
        'ld_mensura_option_set', 'ld_mensura_option_set_group',
        'ld_mensura_price_table', 'ld_mensura_price_table_row',
        'ld_mensura_feature', 'ld_mensura_feature_translation',
        'ld_mensura_use_case', 'ld_mensura_use_case_translation',
        'ld_mensura_accessory_rule', 'ld_mensura_accessory_rule_translation',
        'ld_mensura_product_profile', 'ld_mensura_product_profile_material', 'ld_mensura_product_profile_option',
        'ld_mensura_feature_value', 'ld_mensura_use_case_assignment',
        'ld_mensura_customer_group_rule', 'ld_mensura_customer_group_tier',
        'customer_group', 'product', 'sales_channel', 'sales_channel_domain', 'media', 'system_config',
    ];

    /** @return list<string> */
    public static function privileges(): array
    {
        $list = array_map(static fn (string $entity): string => $entity . ':read', self::ENTITIES);

        return [...$list, 'user_config:read', 'user_config:create', 'user_config:update'];
    }

    /**
     * Ergänzt in allen (bzw. den genannten) Rollen mit dem Schlüssel fehlende Leserechte. Gibt die Zahl geänderter Rollen
     * zurück. Schreibt direkt per SQL, damit kein neues `acl_role.written` ausgelöst wird.
     *
     * @param list<string>|null $roleIds Hex-IDs; null = alle Rollen
     */
    public static function complete(Connection $connection, ?array $roleIds = null): int
    {
        $sql = 'SELECT LOWER(HEX(`id`)), `privileges` FROM `acl_role` WHERE JSON_CONTAINS(`privileges`, :key)';
        $params = ['key' => json_encode(self::KEY, \JSON_THROW_ON_ERROR)];
        $types = [];
        if ($roleIds !== null) {
            if ($roleIds === []) {
                return 0;
            }
            $sql .= ' AND `id` IN (:ids)';
            $params['ids'] = array_map(static fn (string $id) => hex2bin($id), $roleIds);
            $types['ids'] = ArrayParameterType::BINARY;
        }

        $changed = 0;
        foreach ($connection->fetchAllKeyValue($sql, $params, $types) as $id => $json) {
            $current = json_decode((string) $json, true, 512, \JSON_THROW_ON_ERROR);
            $missing = array_values(array_diff(self::privileges(), $current));
            if ($missing === []) {
                continue;
            }
            $connection->executeStatement(
                'UPDATE `acl_role` SET `privileges` = :privileges, `updated_at` = NOW(3) WHERE `id` = :id',
                ['privileges' => json_encode([...$current, ...$missing], \JSON_THROW_ON_ERROR), 'id' => hex2bin((string) $id)],
            );
            ++$changed;
        }

        return $changed;
    }
}
