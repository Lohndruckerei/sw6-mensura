<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\ListPrice;

use Shopware\Core\Framework\MessageQueue\AsyncMessageInterface;

/** Listenpreise neu rechnen (ListPriceSync), asynchron über die Message-Queue; eine Nachricht je Request bzw. Befehl. */
final class ListPriceSyncMessage implements AsyncMessageInterface
{
}
