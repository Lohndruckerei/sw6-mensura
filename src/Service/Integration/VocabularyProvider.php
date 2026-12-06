<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Integration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Lesender Dienst für andere Plugins (Opus u. a.): Mensuras Vokabular – Kalkulationen, Materialien,
 * Optionsgruppen und ihre Optionswerte – mit technischem Namen als Schlüssel und Namen in einer Sprache.
 * Vertrag: docs/INTEGRATION.md 5.1.
 *
 * Liefert einfache Arrays, damit Aufrufer keine Mensura-Klassen brauchen. Einbinden lose, z. B.
 * `<argument type="service" id="Lohndruckerei\Mensura\Service\Integration\VocabularyProvider" on-invalid="null"/>`.
 *
 * Regeln: ohne Preise, IDs und Fremdschlüssel; nur aktive Kalkulationen und Materialien (Optionsgruppen und
 * -werte kennen kein „aktiv“ und kommen immer). Name in der gewünschten Sprache, sonst Systemsprache, sonst
 * technischer Name. Bei doppeltem technischem Namen gewinnt der erste in der Sortierung.
 *
 * @phpstan-type Vocabulary array{
 *     schema: int,
 *     calculations: array<string, string>,
 *     materials: array<string, string>,
 *     optionGroups: array<string, array{label: string, values: array<string, string>}>
 * }
 */
class VocabularyProvider
{
    public const SCHEMA = 1;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param string $locale Locale-Code wie `de-DE` oder `en-GB`; unbekannt → Systemsprache
     *
     * @return Vocabulary
     */
    public function forLocale(string $locale): array
    {
        $languageId = $this->connection->fetchOne(
            'SELECT LOWER(HEX(l.`id`)) FROM `language` l INNER JOIN `locale` lo ON lo.`id` = l.`locale_id` WHERE lo.`code` = :code LIMIT 1',
            ['code' => $locale],
        );

        return $this->forLanguage(\is_string($languageId) ? $languageId : Defaults::LANGUAGE_SYSTEM);
    }

    /**
     * @param string $languageId Sprach-ID als Hex (z. B. aus dem Context); ungültig → Systemsprache
     *
     * @return Vocabulary
     */
    public function forLanguage(string $languageId): array
    {
        $languageId = strtolower($languageId);
        $params = [
            'lang' => Uuid::fromHexToBytes(Uuid::isValid($languageId) ? $languageId : Defaults::LANGUAGE_SYSTEM),
            'sys' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
        ];

        $calculations = $this->connection->fetchAllAssociative(
            'SELECT `technical_name` AS k, `name` AS label FROM `ld_mensura_calculation`
             WHERE `active` = 1 ORDER BY `technical_name`, `created_at`',
        );
        $materials = $this->connection->fetchAllAssociative(
            'SELECT m.`technical_name` AS k, ' . self::label('m') . ' AS label FROM `ld_mensura_material` m'
            . self::translations('ld_mensura_material', 'm')
            . ' WHERE m.`active` = 1 ORDER BY m.`position`, m.`technical_name`, m.`created_at`',
            $params,
        );
        $groups = $this->connection->fetchAllAssociative(
            'SELECT g.`technical_name` AS k, ' . self::label('g') . ' AS label FROM `ld_mensura_option_group` g'
            . self::translations('ld_mensura_option_group', 'g')
            . ' ORDER BY g.`position`, g.`technical_name`, g.`created_at`',
            $params,
        );
        $values = $this->connection->fetchAllAssociative(
            'SELECT g.`technical_name` AS g, v.`technical_name` AS k, ' . self::label('v') . ' AS label
             FROM `ld_mensura_option_value` v INNER JOIN `ld_mensura_option_group` g ON g.`id` = v.`option_group_id`'
            . self::translations('ld_mensura_option_value', 'v')
            . ' ORDER BY g.`position`, g.`technical_name`, v.`position`, v.`technical_name`, v.`created_at`',
            $params,
        );

        return self::assemble($calculations, $materials, $groups, $values);
    }

    /**
     * Baut das Vokabular aus Datenbankzeilen (ohne Datenbank testbar).
     *
     * @param list<array<string, mixed>> $calculations Zeilen mit `k`, `label`
     * @param list<array<string, mixed>> $materials    Zeilen mit `k`, `label`
     * @param list<array<string, mixed>> $groups       Zeilen mit `k`, `label`
     * @param list<array<string, mixed>> $values       Zeilen mit `g` (Gruppe), `k`, `label`
     *
     * @return Vocabulary
     */
    public static function assemble(array $calculations, array $materials, array $groups, array $values): array
    {
        $optionGroups = [];
        foreach ($groups as $row) {
            $key = self::key($row['k'] ?? null);
            if ($key !== null && !isset($optionGroups[$key])) {
                $optionGroups[$key] = ['label' => self::text($row['label'] ?? null, $key), 'values' => []];
            }
        }
        foreach ($values as $row) {
            $group = self::key($row['g'] ?? null);
            $key = self::key($row['k'] ?? null);
            if ($group === null || $key === null || !isset($optionGroups[$group])) {
                continue;
            }
            $optionGroups[$group]['values'][$key] ??= self::text($row['label'] ?? null, $key);
        }

        return [
            'schema' => self::SCHEMA,
            'calculations' => self::map($calculations),
            'materials' => self::map($materials),
            'optionGroups' => $optionGroups,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array<string, string>
     */
    private static function map(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) {
            $key = self::key($row['k'] ?? null);
            if ($key !== null) {
                $result[$key] ??= self::text($row['label'] ?? null, $key);
            }
        }

        return $result;
    }

    private static function key(mixed $value): ?string
    {
        $key = trim((string) $value);

        return $key === '' ? null : $key;
    }

    private static function text(mixed $value, string $fallback): string
    {
        $text = trim((string) $value);

        return $text === '' ? $fallback : $text;
    }

    /** Name in der gewünschten Sprache, sonst Systemsprache (leer → technischer Name in assemble) */
    private static function label(string $alias): string
    {
        return "COALESCE(NULLIF(TRIM({$alias}u.`name`), ''), {$alias}s.`name`)";
    }

    private static function translations(string $table, string $alias): string
    {
        return " LEFT JOIN `{$table}_translation` {$alias}u ON {$alias}u.`{$table}_id` = {$alias}.`id` AND {$alias}u.`language_id` = :lang"
            . " LEFT JOIN `{$table}_translation` {$alias}s ON {$alias}s.`{$table}_id` = {$alias}.`id` AND {$alias}s.`language_id` = :sys";
    }
}
