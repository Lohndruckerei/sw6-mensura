<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Cart;

use Shopware\Core\Checkout\Cart\Error\Error;

/**
 * Konfigurierte Position bleibt mit Preis im Warenkorb, ist so aber nicht bestellbar – z. B. Bohrungen
 * „automatisch ermitteln“ ohne Druckdatei (hole.file_required, I8). Sperrt die Bestellung, bis der Grund behoben ist.
 * Snippet-Schlüssel im Shop: `checkout.ld-mensura-position-blocked` (Parameter `name`, `reason`, `code`).
 */
class MensuraCartBlockedError extends Error
{
    /**
     * Eigenschaften nicht `code`/`message`/`file`/`line` nennen: Error erbt von \Exception, dessen nicht-readonly
     * Eigenschaften lassen sich nicht als readonly neu deklarieren (Compile Error, Fehler 500 im Warenkorb).
     */
    public function __construct(
        private readonly string $lineItemId,
        private readonly string $name,
        private readonly string $mensuraCode,
        private readonly string $reason,
    ) {
        parent::__construct($reason);
    }

    public function getId(): string
    {
        return 'ld-mensura-position-blocked-' . $this->mensuraCode . '-' . $this->lineItemId;
    }

    public function getMessageKey(): string
    {
        return 'ld-mensura-position-blocked';
    }

    public function getLevel(): int
    {
        return self::LEVEL_ERROR;
    }

    public function blockOrder(): bool
    {
        return true;
    }

    public function getParameters(): array
    {
        return ['name' => $this->name, 'reason' => $this->reason, 'code' => $this->mensuraCode, 'lineItemId' => $this->lineItemId];
    }
}
