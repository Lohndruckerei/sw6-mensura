<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\Offer;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<OfferEntity>
 */
class OfferCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return OfferEntity::class;
    }
}
