<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Event;

use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * „Position ändern“ (INTEGRATION.md 8): Eine Mensura-Position wurde per cart/add mit `replaceLineItemId` ersetzt und der
 * Warenkorb gespeichert. Ausgelöst unter dem Namen {@see self::NAME}; andere Plugins (Proba: Datei gegen das neue Format
 * prüfen) hören nur auf den Namen und nutzen die Getter. `getLineItemId()` = Position nach dem Ersetzen (gleich der
 * ersetzten, solange die ID erhalten bleibt), `getReplacedLineItemId()` = ersetzte Position.
 */
final class LineItemReplacedEvent extends Event
{
    public const NAME = 'ld_mensura.line_item.replaced';

    public function __construct(
        private readonly string $lineItemId,
        private readonly string $replacedLineItemId,
        private readonly SalesChannelContext $salesChannelContext,
    ) {
    }

    public function getLineItemId(): string
    {
        return $this->lineItemId;
    }

    public function getReplacedLineItemId(): string
    {
        return $this->replacedLineItemId;
    }

    public function getSalesChannelContext(): SalesChannelContext
    {
        return $this->salesChannelContext;
    }
}
