<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

use Lohndruckerei\Mensura\Service\Storefront\ConfiguratorCache;

/**
 * Katalog-Cache für Store-API, Konfigurator und Warenkorb (M26-1 a) – reine Regeln, ohne Shopware; angewendet von
 * CatalogLoader::loadForSalesChannel() mit Shopwares `cache.object` (Tags), verworfen von ConfiguratorCacheSubscriber.
 *
 * Gespeichert wird nur der Teil des Katalogs ohne Einkaufspreise (SHAREABLE): Produktprofil, Steuer-ID des Produkts,
 * Optionsgruppen, -werte und -sets. Kalkulationen, Materialien, Zuordnungen, Preistabellen, Staffeln je Kundengruppe,
 * Kundengruppen-Aufschläge und Logistikregeln tragen EK, Kosten oder Aufschläge und werden bei jedem Aufruf frisch
 * geladen; der Preis rechnet weiter die Engine auf dem Server.
 *
 * Schlüssel je Produkt, Verkaufskanal, Sprache(n), Kundengruppe, Version und Stand der Mensura-Migrationen (eine
 * Migration schreibt per SQL, ohne DAL-Ereignis: ihr Lauf ändert den Schlüssel).
 */
final class CatalogCache
{
    public const TAG = 'ld-mensura-catalog';

    /** Höchstens so lange alt, falls eine Invalidierung verloren geht (Sekunden). */
    public const LIFETIME = 3600;

    /** Teile des Katalogs, die in den Cache dürfen (ohne EK, Kosten, Margen). */
    public const SHAREABLE = ['product', 'profile', 'groups', 'values', 'sets'];

    /** Fremde Entities, deren Schreiben den Cache verwirft: Steuer-ID des Produkts (auch geerbt), Bild-URLs der Werte. */
    private const FOREIGN = ['product', 'media'];

    /** Schlüssel, die nie gespeichert werden dürfen (EK und alles, was ihn verrät). */
    private const FORBIDDEN_KEY = '/purchase|margin|cost/i';

    /**
     * @param list<string> $languageIdChain
     */
    public static function key(
        string $productId,
        string $salesChannelId,
        array $languageIdChain,
        string $customerGroupId,
        string $versionId,
        string $schema,
    ): string {
        return 'ld-mensura-catalog-' . hash('xxh128', implode('|', [$productId, $salesChannelId, implode(',', $languageIdChain), $customerGroupId, $versionId, $schema]));
    }

    /** @return list<string> */
    public static function tags(): array
    {
        return [self::TAG];
    }

    /**
     * Verwirft ein Schreiben den Katalog-Cache? Alle Mensura-Stammdaten (wie ConfiguratorCache, ohne Bestellungs-
     * Schnappschüsse), dazu Produkte und Medien.
     *
     * @param iterable<string> $entityNames
     */
    public static function invalidates(iterable $entityNames): bool
    {
        $names = [];
        foreach ($entityNames as $name) {
            $names[] = $name;
        }

        return ConfiguratorCache::invalidates($names) || array_intersect($names, self::FOREIGN) !== [];
    }

    /**
     * Den speicherbaren Teil eines Katalogs (CatalogLoader::shared) prüfen und bereinigen:
     * - nur Teile aus SHAREABLE
     * - Schlüssel mit EK, Kosten oder Marge werden entfernt (z. B. `purchase` in `priceComponents` des Profils –
     *   die zählen ohnehin nur für den VK)
     * - nur Skalare und Arrays; ein Objekt wirft, damit nichts Unerwartetes im Cache landet
     *
     * @param array<string, mixed> $shared
     *
     * @return array<string, mixed>
     */
    public static function shareable(array $shared): array
    {
        $unknown = array_diff(array_keys($shared), self::SHAREABLE);
        if ($unknown !== []) {
            throw new \LogicException('Katalog-Cache: nicht speicherbarer Teil ' . implode(', ', $unknown));
        }

        return self::clean($shared, '');
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private static function clean(array $data, string $path): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            if (\is_string($key) && preg_match(self::FORBIDDEN_KEY, $key) === 1) {
                continue;
            }
            if (\is_array($value)) {
                $value = self::clean($value, $path . '/' . $key);
            } elseif ($value !== null && !\is_scalar($value)) {
                throw new \LogicException(\sprintf('Katalog-Cache: %s/%s ist %s, erlaubt sind nur Skalare und Arrays', $path, $key, get_debug_type($value)));
            }
            $clean[$key] = $value;
        }

        return $clean;
    }
}
