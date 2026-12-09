<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\PurchasePrice;

/**
 * Preisliste des Lieferanten als Datei (EK-Abgleich ohne LieferLotse, INTEGRATION.md Abschnitt 10): TSV mit
 * Kopfzeile, Spalten `code`, `min_pos`, `m2_1`, `m2_5`, `m2_20`, `m2_50` (weitere Spalten werden ignoriert),
 * Kommentarzeilen mit `#`. Dezimalkomma oder -punkt. Reines PHP.
 */
final class PriceListFile
{
    /**
     * @return array{prices: array<string, array{minimumPosition: ?float, tiers: array<string, float>}>, errors: list<string>}
     */
    public static function parse(string $content): array
    {
        $header = null;
        $prices = [];
        $errors = [];
        foreach (preg_split('/\r\n|\r|\n/', $content) ?: [] as $number => $line) {
            if (trim($line) === '' || str_starts_with(ltrim($line), '#')) {
                continue;
            }
            $cells = array_map('trim', explode("\t", $line));
            if ($header === null) {
                $header = array_map('strtolower', $cells);
                if (!\in_array('code', $header, true)) {
                    $errors[] = 'Kopfzeile ohne Spalte „code“';

                    return ['prices' => [], 'errors' => $errors];
                }
                continue;
            }
            $row = [];
            foreach ($header as $index => $name) {
                $row[$name] = $cells[$index] ?? '';
            }
            $code = PurchasePriceRun::codeKey($row['code'] ?? '');
            if ($code === '') {
                continue;
            }
            $state = PurchasePriceCheck::fromListRow($row);
            if ($state === null) {
                $errors[] = \sprintf('Zeile %d (%s): kein Preis', $number + 1, $code);
                continue;
            }
            $prices[$code] = $state;
        }

        return ['prices' => $prices, 'errors' => $errors];
    }
}
