<?php
/*
 * Produktprofil an allen Produkt-Events mit den echten Shopware-Klassen prüfen (Gesamttest 04.12. F1) – nicht Teil von check-all:
 *   docker exec -i shopware php < tests/Backend/Shop/slider-profil.php            (Subscriber des Hauptordners)
 *   docker exec -i -e MENSURA_SRC=<Plugin-Pfad im Container> shopware php < …      (z. B. ein Worktree)
 * Baut jedes abonnierte Event ohne Konstruktor, setzt nur die Criteria (im Gültigkeitsbereich der deklarierenden Klasse)
 * und prüft, dass addProfile die Association ldMensura setzt. Schreibt nichts.
 */
require '/var/www/html/vendor/autoload.php';
$src = getenv('MENSURA_SRC') ?: '/var/www/html/custom/plugins/LdMensura';
require $src . '/src/Service/Storefront/ProductPageSubscriber.php';

use Lohndruckerei\Mensura\Service\Storefront\ProductPageSubscriber;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;

$fail = 0;
foreach (array_keys(ProductPageSubscriber::getSubscribedEvents()) as $class) {
    $criteria = new Criteria();
    $event = (new ReflectionClass($class))->newInstanceWithoutConstructor();
    // private Properties der Elternklasse (Cross-Selling) sieht nur die Elternklasse selbst
    for ($declaring = new ReflectionClass($class); !$declaring->hasProperty('criteria') || $declaring->getProperty('criteria')->getDeclaringClass()->getName() !== $declaring->getName(); $declaring = $declaring->getParentClass()) {
    }
    $declaring = $declaring->getName();
    (function (Criteria $c): void { $this->criteria = $c; })->bindTo($event, $declaring)($criteria);
    (new ProductPageSubscriber())->addProfile($event);
    $ok = $criteria->hasAssociation('ldMensura');
    $fail += $ok ? 0 : 1;
    printf("%s %-45s %s\n", $ok ? 'OK  ' : 'FEHL', substr($class, strrpos($class, '\\') + 1), method_exists($class, 'getCriteria') ? 'getCriteria()' : 'nur $criteria');
}
echo $fail === 0 ? "✓ Profil an allen Produkt-Events\n" : "✗ $fail Fehler\n";
exit($fail === 0 ? 0 : 1);
