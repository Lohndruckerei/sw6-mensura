<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Security;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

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
     * Wirft nie (Ordo-Vertrag 5.29.2 Punkt 7): Fehler werden je Rolle abgefangen und geloggt, eine Rolle hält die anderen
     * nicht auf; scheitert schon das Lesen der Rollen, wird das geloggt und 0 zurückgegeben. So hält Mensura weder die
     * Kette der `acl_role.written`-Subscriber noch den eigenen Plugin-Vorgang auf.
     *
     * @param list<string>|null $roleIds Hex-IDs; null = alle Rollen
     */
    public static function complete(Connection $connection, ?array $roleIds = null, ?LoggerInterface $logger = null): int
    {
        try {
            $roles = self::rolesWithKey($connection, $roleIds);
        } catch (\Throwable $e) {
            $logger?->error('LdMensura: Rollen mit ld_mensura.setup_view nicht lesbar', ['exception' => $e]);

            return 0;
        }

        $changed = 0;
        foreach ($roles as $id => $json) {
            try {
                $current = json_decode((string) $json, true, 512, \JSON_THROW_ON_ERROR);
                $missing = array_values(array_diff(self::privileges(), \is_array($current) ? $current : []));
                if ($missing === []) {
                    continue;
                }
                $connection->executeStatement(
                    'UPDATE `acl_role` SET `privileges` = :privileges, `updated_at` = NOW(3) WHERE `id` = :id',
                    ['privileges' => json_encode([...$current, ...$missing], \JSON_THROW_ON_ERROR), 'id' => hex2bin((string) $id)],
                );
                ++$changed;
            } catch (\Throwable $e) {
                $logger?->error('LdMensura: Leserechte zu ld_mensura.setup_view nicht ergänzt', ['roleId' => (string) $id, 'exception' => $e]);
            }
        }

        return $changed;
    }

    /**
     * @param list<string>|null $roleIds
     *
     * @return array<string, string>
     */
    private static function rolesWithKey(Connection $connection, ?array $roleIds): array
    {
        $sql = 'SELECT LOWER(HEX(`id`)), `privileges` FROM `acl_role` WHERE JSON_CONTAINS(`privileges`, :key)';
        $params = ['key' => json_encode(self::KEY, \JSON_THROW_ON_ERROR)];
        $types = [];
        if ($roleIds !== null) {
            if ($roleIds === []) {
                return [];
            }
            $sql .= ' AND `id` IN (:ids)';
            $params['ids'] = array_map(static fn (string $id) => hex2bin($id), $roleIds);
            $types['ids'] = ArrayParameterType::BINARY;
        }

        return $connection->fetchAllKeyValue($sql, $params, $types);
    }
}
