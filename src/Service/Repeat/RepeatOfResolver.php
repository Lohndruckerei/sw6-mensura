<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Repeat;

/**
 * Prüft `configuration.repeatOf` für genau einen Kunden (null = Gast oder nicht angemeldet). Hängt am
 * CalculationContext der Store-API und des Warenkorbs; die Engine ruft es bei jeder Berechnung (INTEGRATION.md 1:
 * Prüfung bei jeder Warenkorbberechnung). Ergebnisse je Eingabe gemerkt (Warenkorb rechnet eine Position ggf. zweimal).
 */
final class RepeatOfResolver
{
    /** @var array<string, array{repeatOf: array<string, mixed>|null, reason: string|null}> */
    private array $memo = [];

    public function __construct(
        private readonly RepeatOfLookup $lookup,
        private readonly ?string $customerId,
    ) {
    }

    public function customerId(): ?string
    {
        return $this->customerId;
    }

    /**
     * @param array{lineItemId: string|null, orderNumber: string|null, position: int|null, source: string, filesReused: bool} $parsed aus RepeatOf::parse
     *
     * @return array{repeatOf: array{lineItemId: string, orderNumber: string, position: int, source: string, filesReused: bool}|null, reason: string|null}
     */
    public function resolve(array $parsed): array
    {
        $key = json_encode($parsed);
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }
        if ($this->customerId === null) {
            // Gast: nichts nachschlagen, nichts über fremde Bestellungen verraten
            return $this->memo[$key] = RepeatOf::decide($parsed, [], null);
        }
        $rows = match (true) {
            $parsed['lineItemId'] !== null => $this->lookup->byLineItemId($parsed['lineItemId']),
            $parsed['orderNumber'] !== null && $parsed['position'] !== null => $this->lookup->byOrderPosition($parsed['orderNumber'], $parsed['position']),
            default => [],
        };

        return $this->memo[$key] = RepeatOf::decide($parsed, $rows, $this->customerId);
    }
}
