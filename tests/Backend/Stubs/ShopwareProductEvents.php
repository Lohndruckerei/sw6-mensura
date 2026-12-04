<?php

declare(strict_types=1);

/*
 * Schlanke Nachbildungen der Shopware-6.7-Klassen, die ProductPageSubscriber nutzt – die Backend-Tests laufen ohne
 * Shopware. Form wie im Original: Slider-Events nur mit `public readonly Criteria $criteria` (kein getCriteria()),
 * alle anderen mit geschütztem $criteria und getCriteria(). Nur laden, wenn die echten Klassen fehlen.
 */

namespace Symfony\Component\EventDispatcher {
    interface EventSubscriberInterface
    {
        public static function getSubscribedEvents(): array;
    }
}

namespace Shopware\Core\Framework\DataAbstractionLayer\Search {
    class Criteria
    {
        /** @var array<string, true> */
        private array $associations = [];

        public function addAssociation(string $path): self
        {
            $this->associations[$path] = true;

            return $this;
        }

        public function hasAssociation(string $field): bool
        {
            return isset($this->associations[$field]);
        }
    }
}

namespace Lohndruckerei\Mensura\Tests\Backend\Stubs {
    use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;

    abstract class WithGetCriteria
    {
        public function __construct(protected Criteria $criteria)
        {
        }

        public function getCriteria(): Criteria
        {
            return $this->criteria;
        }
    }

    abstract class WithPublicCriteria
    {
        public function __construct(public readonly Criteria $criteria)
        {
        }
    }
}

namespace Shopware\Core\Content\Product\Events {
    use Lohndruckerei\Mensura\Tests\Backend\Stubs\WithGetCriteria;
    use Lohndruckerei\Mensura\Tests\Backend\Stubs\WithPublicCriteria;

    class ProductListingCriteriaEvent extends WithGetCriteria
    {
    }

    class ProductSearchCriteriaEvent extends ProductListingCriteriaEvent
    {
    }

    class ProductSuggestCriteriaEvent extends ProductListingCriteriaEvent
    {
    }

    class ProductCrossSellingIdsCriteriaEvent extends WithGetCriteria
    {
    }

    class ProductCrossSellingStreamCriteriaEvent extends WithGetCriteria
    {
    }

    class ProductSliderStaticCriteriaEvent extends WithPublicCriteria
    {
    }

    class ProductSliderStreamCriteriaEvent extends WithPublicCriteria
    {
    }
}

namespace Shopware\Storefront\Page\Product {
    use Lohndruckerei\Mensura\Tests\Backend\Stubs\WithGetCriteria;

    class ProductPageCriteriaEvent extends WithGetCriteria
    {
    }
}
