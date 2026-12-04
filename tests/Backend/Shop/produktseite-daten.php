<?php
/*
 * Konfigurator-Daten serverseitig auf der Produktseite (README „Serverseitig auf der Produktseite“) im laufenden Shop
 * prüfen – nicht Teil von check-all. Lädt die echte Produktseite (ProductPageLoader) mit dem Subscriber aus MENSURA_SRC:
 *   docker exec -i shopware php < tests/Backend/Shop/produktseite-daten.php
 *   docker exec -i -e MENSURA_SRC=<Plugin-Pfad im Container> shopware php < …   (z. B. ein Worktree)
 * - a01 (aktives Profil): page.extensions.ldMensuraConfigurator vorhanden, gleich GET /ld-mensura/configurator/{id}, ohne EK
 * - Produkt ohne Profil und a01 mit abgeschaltetem Profil (Transaktion, Rollback): Erweiterung fehlt
 * - Fehler im Aufbau: Erweiterung fehlt, Fehler im Log, Seite lädt trotzdem
 * - HTTP-Cache (ENTWICKLUNG „Cache“): Seite trägt das Tag ld-mensura-configurator; Kundengruppe nur bei Abweichung im
 *   Cache-Hash; Schreiben in Mensura-Daten merkt das Tag zum Verwerfen vor (Transaktion, Rollback;
 *   Ausnahme Bestellungs-Schnappschüsse: ConfiguratorCacheTest)
 * Schreibt nichts dauerhaft.
 */
use Lohndruckerei\Mensura\Service\Storefront\ConfiguratorData;
use Lohndruckerei\Mensura\Service\Storefront\ProductPageConfiguratorSubscriber;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\PlatformRequest;
use Shopware\Core\SalesChannelRequest;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\Product\ProductPageLoader;
use Symfony\Component\HttpFoundation\Request;

$classLoader = require '/var/www/html/vendor/autoload.php';
$src = getenv('MENSURA_SRC') ?: '/var/www/html/custom/plugins/LdMensura';
require $src . '/src/Service/Storefront/ConfiguratorData.php';
require $src . '/src/Service/Storefront/ConfiguratorCache.php';
require $src . '/src/Service/Storefront/ConfiguratorCacheSubscriber.php';
require $src . '/src/Service/Storefront/ProductPageConfiguratorSubscriber.php';
(new Symfony\Component\Dotenv\Dotenv())->usePutenv()->bootEnv('/var/www/html/.env');
$pluginLoader = new Shopware\Core\Framework\Plugin\KernelPluginLoader\DbalKernelPluginLoader($classLoader, null, Shopware\Core\Kernel::getConnection());
$kernel = Shopware\Core\Framework\Adapter\Kernel\KernelFactory::create(environment: 'prod', debug: false, classLoader: $classLoader, pluginLoader: $pluginLoader);
$kernel->boot();
$c = $kernel->getContainer();
$conn = $c->get(Doctrine\DBAL\Connection::class);

$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void { global $fail; echo ($ok ? 'OK   ' : 'FEHL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n"; if (!$ok) { $fail++; } }

// Subscriber aus MENSURA_SRC: der aus dem Container (falls schon vorhanden) wird ersetzt, damit genau dieser Stand läuft
$dispatcher = $c->get('event_dispatcher');
foreach ($dispatcher->getListeners(Shopware\Storefront\Page\Product\ProductPageLoadedEvent::class) as $listener) {
    if (is_array($listener) && $listener[0] instanceof ProductPageConfiguratorSubscriber) {
        $dispatcher->removeListener(Shopware\Storefront\Page\Product\ProductPageLoadedEvent::class, $listener);
    }
}
// Dienste sind privat: aus dem öffentlichen Admin-Controller holen (CatalogLoader, Builder, ContextFactory)
$admin = $c->get(Lohndruckerei\Mensura\Controller\Admin\MensuraAdminApiController::class);
$services = (function () { $found = []; foreach (get_object_vars($this) as $value) { if (is_object($value)) { $found[$value::class] = $value; } } return $found; })->call($admin);
$data = new ConfiguratorData(
    $services[Lohndruckerei\Mensura\Service\Calculation\CatalogLoader::class],
    $services[Lohndruckerei\Mensura\Service\Calculation\ConfiguratorBuilder::class],
    $services[Lohndruckerei\Mensura\Service\Calculation\ContextFactory::class],
);
$log = new class extends Psr\Log\AbstractLogger { public array $errors = []; public function log($level, string|Stringable $message, array $context = []): void { if ($level === 'error') { $this->errors[] = (string) $message; } } };
$tags = [];
$dispatcher->addListener(Shopware\Core\Framework\Adapter\Cache\Event\AddCacheTagEvent::class, function ($event) use (&$tags): void { foreach ($event->tags as $tag) { $tags[$tag] = true; } });
$tagCollector = new Shopware\Core\Framework\Adapter\Cache\CacheTagCollector($c->get('request_stack'), $dispatcher);
$subscriber = new ProductPageConfiguratorSubscriber($data, $log, $tagCollector);
$dispatcher->addSubscriber($subscriber);

$salesChannelId = $conn->fetchOne("SELECT LOWER(HEX(id)) FROM sales_channel WHERE type_id = UNHEX('8A243080F92E4C719546314B577CF82B') LIMIT 1");
$context = $c->get(Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory::class)->create(Uuid::randomHex(), $salesChannelId);
// ProductPageLoader ist privat: aus dem öffentlichen ProductController der Storefront holen
$loader = (function () { foreach (get_object_vars($this) as $value) { if ($value instanceof ProductPageLoader) { return $value; } } return null; })->call($c->get(Shopware\Storefront\Controller\ProductController::class));
$page = function (string $productId) use ($loader, $context) {
    $request = new Request([], [], ['productId' => $productId, PlatformRequest::ATTRIBUTE_SALES_CHANNEL_CONTEXT_OBJECT => $context, SalesChannelRequest::ATTRIBUTE_IS_SALES_CHANNEL_REQUEST => true]);

    return $loader->load($request, $context);
};
$normalize = fn ($x) => json_decode((string) json_encode($x, JSON_PRESERVE_ZERO_FRACTION), true);

$a01 = '0194e1a0000070008000000000000a01';
$extension = $page($a01)->getExtension(ProductPageConfiguratorSubscriber::EXTENSION);
check('a01: Erweiterung ldMensuraConfigurator vorhanden', $extension instanceof Shopware\Core\Framework\Struct\ArrayStruct);
$inline = $extension?->all() ?? [];
// Route im laufenden Shop (Gast, Sitzungskontext); Sendezeitpunkt kann um Minuten abweichen → gleiche Uhrzeit ist nicht Teil des Vergleichs
$ch = curl_init("http://127.0.0.1/ld-mensura/configurator/$a01");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: ld-dev.lan', 'Accept: application/json']]);
$route = json_decode((string) curl_exec($ch), true);
check('a01: gleich der Route GET /ld-mensura/configurator/{id}', $normalize($inline) === $route, 'Schlüssel ' . implode(',', array_keys(array_diff_key($route ?? [], $normalize($inline))) ?: ['–']));
check('a01: gleich ConfiguratorData (dieselbe Quelle)', $normalize($inline) === $normalize($data->forProduct($a01, $context)));
check('a01: ohne EK-Felder', !preg_match('/"[^"]*(purchase|marg|contribution)[^"]*"\s*:/i', (string) json_encode($inline)));

check('a01: Cache-Tag ld-mensura-configurator', isset($tags[Lohndruckerei\Mensura\Service\Storefront\ConfiguratorCache::TAG]));

$plain = $conn->fetchOne("SELECT LOWER(HEX(p.id)) FROM product p LEFT JOIN ld_mensura_product_profile m ON m.product_id = p.id WHERE m.id IS NULL AND p.parent_id IS NULL AND p.active = 1 AND p.version_id = UNHEX('0FA91CE3E96A4BC2BE4BD9CE752C3425') LIMIT 1");
check('Produkt ohne Profil: Erweiterung fehlt', !$page($plain)->hasExtension(ProductPageConfiguratorSubscriber::EXTENSION), $plain);

$conn->beginTransaction();
try {
    $conn->executeStatement('UPDATE ld_mensura_product_profile SET active = 0 WHERE product_id = UNHEX(?)', [$a01]);
    check('a01 mit abgeschaltetem Profil: Erweiterung fehlt', !$page($a01)->hasExtension(ProductPageConfiguratorSubscriber::EXTENSION));
} finally {
    $conn->rollBack();
}

// Fehler im Aufbau: Seite lädt, Erweiterung fehlt, Fehler im Log
$dispatcher->removeSubscriber($subscriber);
$broken = new class extends ConfiguratorData { public function __construct() {} public function forProduct(string $productId, SalesChannelContext $context): ?array { throw new RuntimeException('Katalog kaputt'); } };
$dispatcher->addSubscriber(new ProductPageConfiguratorSubscriber($broken, $log));
try {
    $loaded = $page($a01);
    check('Fehler im Aufbau: Seite lädt, Erweiterung fehlt', !$loaded->hasExtension(ProductPageConfiguratorSubscriber::EXTENSION));
} catch (Throwable $e) {
    check('Fehler im Aufbau: Seite lädt, Erweiterung fehlt', false, $e->getMessage());
}
check('Fehler im Aufbau: im Log', count($log->errors) === 1, implode(' | ', $log->errors));

// (a) Kundengruppe im Cache-Hash – echtes HttpCacheCookieEvent mit dem Subscriber aus MENSURA_SRC
use Lohndruckerei\Mensura\Service\Storefront\ConfiguratorCache;
use Shopware\Core\Framework\Adapter\Cache\Event\HttpCacheCookieEvent;
$invalidator = $c->get(Shopware\Core\Framework\Adapter\Cache\CacheInvalidator::class);
$cacheSubscriber = new Lohndruckerei\Mensura\Service\Storefront\ConfiguratorCacheSubscriber($invalidator);
$cookie = new HttpCacheCookieEvent(new Request(), $context, []);
$cacheSubscriber->addCustomerGroup($cookie);
check('Hash: Standardgruppe des Kanals → kein Mensura-Teil', $cookie->get(ConfiguratorCache::HASH_PART) === null, $context->getCurrentCustomerGroup()->getId());
$other = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM customer_group WHERE id <> UNHEX(?) LIMIT 1', [$context->getSalesChannel()->getCustomerGroupId()]);
$otherContext = clone $context;
$group = clone $context->getCurrentCustomerGroup();
$group->setId($other);
$otherContext->assign(['currentCustomerGroup' => $group]);
$cookie = new HttpCacheCookieEvent(new Request(), $otherContext, []);
$cacheSubscriber->addCustomerGroup($cookie);
$hashDefault = (new HttpCacheCookieEvent(new Request(), $context, []))->getHash();
check('Hash: andere Kundengruppe → eigener Teil, anderer Hash', $cookie->get(ConfiguratorCache::HASH_PART) === $other && $cookie->getHash() !== $hashDefault, (string) $other);

// (b) Invalidierung: Schreiben in Mensura-Daten merkt das Tag vor (verzögert, Tabelle invalidation_tags)
$dispatcher->addSubscriber($cacheSubscriber);
$repo = $services[Lohndruckerei\Mensura\Service\Calculation\CatalogLoader::class];
$registry = (function () { return $this->registry; })->call($repo);
$pending = fn () => (int) $conn->fetchOne('SELECT COUNT(*) FROM invalidation_tags WHERE tag = ?', [ConfiguratorCache::TAG]);
$conn->beginTransaction();
try {
    $conn->executeStatement('DELETE FROM invalidation_tags WHERE tag = ?', [ConfiguratorCache::TAG]);
    $calc = $conn->fetchOne('SELECT LOWER(HEX(id)) FROM ld_mensura_calculation LIMIT 1');
    $active = (bool) $conn->fetchOne('SELECT active FROM ld_mensura_calculation WHERE id = UNHEX(?)', [$calc]);
    $registry->getRepository('ld_mensura_calculation')->update([['id' => $calc, 'active' => !$active]], $context->getContext());
    check('Invalidierung: Kalkulation geschrieben → Tag vorgemerkt', $pending() === 1, (string) $pending());
} finally {
    $conn->rollBack();
}

echo $fail === 0 ? "✓ Konfigurator-Daten auf der Produktseite bestanden\n" : "✗ $fail Fehler\n";
exit($fail === 0 ? 0 : 1);
