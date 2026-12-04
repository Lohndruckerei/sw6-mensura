<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\ListPrice;

/**
 * Listenpreis „ab“ (Entscheidung F2, 04.12.2026) – reine Regeln, ohne Shopware. Der Shopware-Preis am Produkt ist nur die
 * Anzeige „ab“ (Sortieren, Preisfilter); verkauft wird immer zum Preis der Engine (KONZEPT 3g).
 */
final class ListPrice
{
    /**
     * Netto/Brutto für den Shopware-Preis aus dem Ergebnis der Startkonfiguration (calculate-Antwort), sonst null.
     *
     * @param array<string, mixed> $storeApi
     *
     * @return array{net: float, gross: float}|null
     */
    public static function fromResult(array $storeApi, float $taxRate): ?array
    {
        $total = $storeApi['price']['total'] ?? null;
        if (($storeApi['valid'] ?? false) !== true || !is_numeric($total) || (float) $total <= 0) {
            return null;
        }
        $net = round((float) $total, 2);

        return ['net' => $net, 'gross' => round($net * (1 + $taxRate / 100), 2)];
    }

    /**
     * Muss geschrieben werden? Nur bei Änderung auf den Cent (kein unnötiges Schreiben, kein Cache-Verwerfen).
     *
     * @param array{net: float, gross: float} $new
     */
    public static function changed(?float $oldNet, ?float $oldGross, array $new): bool
    {
        return $oldNet === null || $oldGross === null
            || abs($oldNet - $new['net']) >= 0.005 || abs($oldGross - $new['gross']) >= 0.005;
    }
}
