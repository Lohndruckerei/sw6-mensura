<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\ListPrice;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: ListPriceSyncMessage::class)]
final class ListPriceSyncHandler
{
    public function __construct(private readonly ListPriceSync $sync)
    {
    }

    public function __invoke(ListPriceSyncMessage $message): void
    {
        $this->sync->sync();
    }
}
