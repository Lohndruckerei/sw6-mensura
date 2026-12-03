<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Core\Content\CustomerGroupTier;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<CustomerGroupTierEntity>
 */
class CustomerGroupTierCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return CustomerGroupTierEntity::class;
    }
}
