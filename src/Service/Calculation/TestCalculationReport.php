<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Calculation;

/**
 * Antwort des Admin-Testrechners (KONZEPT 3a Punkt 4, 3.5, 3.5a, 3b, 3d.3): VK mit Rechenweg für alle, EK gesamt,
 * Deckungsbeitrag und Marge, Margenprüfung je Staffelstufe (`margins`) und Untergrenze des Gruppensatzes
 * (`tierSource.floor` im VK-Rechenweg) nur mit dem EK-Recht, Logistikanteil samt Warnung nur mit dem Logistik-Recht.
 * Die Rechte prüft der Aufrufer (Controller); fehlt ein Recht, fehlen die Werte in der Antwort ganz.
 */
final class TestCalculationReport
{
    /** @return array<string, mixed> */
    /**
     * @param array<string, mixed>|null $marginCheck PriceEngine::marginCheck(), wird nur mit EK-Recht ausgegeben
     */
    public static function build(CalculationResult $result, bool $canSeePurchase, bool $canSeeLogistics, float $warnPercent, ?array $marginCheck = null): array
    {
        $snapshot = $result->toSnapshot();
        $response = [
            'result' => $result->toStoreApi(),
            'areas' => $result->getAreas(),
            'weight' => $result->getWeight(),
            'sale' => $snapshot['breakdown']['sale'],
            'purchase' => null,
            'purchaseTotal' => null,
            'contributionMargin' => null,
            'marginPercent' => null,
            'margins' => null,
        ];
        if ($canSeePurchase) {
            $sale = $snapshot['saleTotal'];
            $purchase = $snapshot['purchaseTotal'];
            $response['purchase'] = $snapshot['breakdown']['purchase'];
            $response['purchaseTotal'] = $purchase;
            $response['contributionMargin'] = $snapshot['contributionMargin'];
            // Marge auf den VK (KONZEPT 3.5), wie der Margenrechner der Administration
            $response['marginPercent'] = $sale !== null && $purchase !== null && $sale > 0
                ? round(((float) $sale - (float) $purchase) / (float) $sale * 100, 1)
                : null;
            $response['margins'] = $marginCheck;
            $floor = $result->getMarginFloor();
            foreach ($response['sale']['lines'] ?? [] as $index => $line) {
                if (($line['key'] ?? null) === 'tierSource') {
                    $response['sale']['lines'][$index]['floor'] = $floor;
                }
            }
        }
        $logistics = $result->getLogistics();
        if ($canSeeLogistics && $logistics !== null) {
            $share = (float) $logistics['sharePercent'];
            $response['logistics'] = [
                'sale' => $logistics['sale'],
                'sharePercent' => $share,
                'warnPercent' => $warnPercent,
                // ab hier wäre ein Angebot oder ein sichtbarer Zuschlag ehrlicher (KONZEPT 3d.3); der Kunde sieht das nie
                'warn' => $share > $warnPercent,
                'lines' => array_map(static fn (array $line) => [
                    'costType' => $line['costType'],
                    'amount' => round((float) $line['amount'], 2),
                ], $logistics['lines']),
            ];
        }

        return $response;
    }
}
