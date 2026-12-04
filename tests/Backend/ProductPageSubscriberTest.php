<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Tests\Backend;

use Lohndruckerei\Mensura\Service\Storefront\ProductPageSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Product\Events\ProductSliderStaticCriteriaEvent;
use Shopware\Core\Content\Product\Events\ProductSliderStreamCriteriaEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;

if (!class_exists(Criteria::class)) {
    require_once __DIR__ . '/Stubs/ShopwareProductEvents.php';
}

/**
 * Gesamttest 04.12. F1: Das Produktprofil (ldMensura) wird bei jedem abonnierten Event mitgeladen – auch an
 * Produkt-Slidern, die in 6.7 kein getCriteria() haben, nur `public readonly $criteria` (Startseite: „Konfigurieren“).
 * Läuft gegen Nachbildungen (Stubs/ShopwareProductEvents.php); im Shop: tests/Backend/Shop/slider-profil.php.
 */
final class ProductPageSubscriberTest extends TestCase
{
    /** @return iterable<string, array{class-string}> */
    public static function subscribedEvents(): iterable
    {
        if (!class_exists(Criteria::class)) {
            require_once __DIR__ . '/Stubs/ShopwareProductEvents.php';
        }
        foreach (array_keys(ProductPageSubscriber::getSubscribedEvents()) as $class) {
            yield substr($class, strrpos($class, '\\') + 1) => [$class];
        }
    }

    #[DataProvider('subscribedEvents')]
    public function testAddsProfileAssociation(string $class): void
    {
        $criteria = new Criteria();
        $event = new $class($criteria);

        (new ProductPageSubscriber())->addProfile($event);

        self::assertTrue($criteria->hasAssociation('ldMensura'), $class);
    }

    public function testSlidersWithoutGetCriteriaAreCovered(): void
    {
        $events = array_keys(ProductPageSubscriber::getSubscribedEvents());
        self::assertCount(8, $events, 'neues Event abonniert → Nachbildung und Shop-Skript ergänzen');
        foreach ([ProductSliderStaticCriteriaEvent::class, ProductSliderStreamCriteriaEvent::class] as $slider) {
            self::assertContains($slider, $events);
            self::assertFalse(method_exists($slider, 'getCriteria'), "$slider: wie in 6.7 ohne getCriteria()");
        }
    }
}
