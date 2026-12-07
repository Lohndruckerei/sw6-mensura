<?php
/*
 * Katalog-Cache (M26-1 a, CatalogCache) im laufenden Shop prüfen – nicht Teil von check-all. Als www-data, damit
 * Cache-Dateien dem Webserver gehören; Admin-Zugang aus docker/zugaenge.md:
 *   docker exec -i -u www-data -e ADMIN_USER=… -e ADMIN_PASS=… shopware php < tests/Backend/Shop/katalog-cache.php
 *   optional -e PRODUCT=<Produkt-ID> (Standard SW10100)
 * - Konfigurator über die Store-API füllt den Cache (Eintrag unter CatalogLoader::cacheKey vorhanden)
 * - der Eintrag enthält nur Produkt, Profil, Gruppen, Werte, Sets – nichts mit purchase, margin oder cost
 * - Änderung im Admin (Admin-API, Aufschlag % am Produktprofil): Eintrag sofort verworfen, Preis sofort neu
 * - zurückgesetzt: Preis wie vorher
 * Setzt den Aufschlag am Ende zurück.
 */
use Lohndruckerei\Mensura\Service\Calculation\CatalogCache;
use Lohndruckerei\Mensura\Service\Calculation\CatalogLoader;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;

$product = getenv('PRODUCT') ?: 'b55c72095a6ba66cd4d34abc4473ec13';
$classLoader = require '/var/www/html/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->usePutenv()->bootEnv('/var/www/html/.env');
$pluginLoader = new Shopware\Core\Framework\Plugin\KernelPluginLoader\DbalKernelPluginLoader($classLoader, null, Shopware\Core\Kernel::getConnection());
$kernel = Shopware\Core\Framework\Adapter\Kernel\KernelFactory::create(environment: 'prod', debug: false, classLoader: $classLoader, pluginLoader: $pluginLoader);
$kernel->boot();
$c = $kernel->getContainer();
$conn = $c->get(Doctrine\DBAL\Connection::class);

$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void { global $fail; echo ($ok ? 'OK   ' : 'FEHL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n"; if (!$ok) { $fail++; } }
function req(string $method, string $path, ?array $body, array $headers): array
{
    $ch = curl_init('http://localhost' . $path);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'Content-Type: application/json'], $headers),
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body)]);
    $raw = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    return [$code, json_decode($raw, true)];
}

[$key, $salesChannelId] = $conn->fetchNumeric("SELECT access_key, LOWER(HEX(id)) FROM sales_channel WHERE type_id = UNHEX('8A243080F92E4C719546314B577CF82B') AND active = 1 ORDER BY created_at LIMIT 1");
$profile = $conn->fetchAssociative('SELECT LOWER(HEX(id)) id, surcharge_percent FROM ld_mensura_product_profile WHERE product_id = UNHEX(?) AND active = 1', [$product]);
if ($profile === false) { echo "Produkt $product hat kein aktives Profil\n"; exit(1); }
$store = ['sw-access-key: ' . $key];
[$code, $token] = req('POST', '/api/oauth/token', ['grant_type' => 'password', 'client_id' => 'administration', 'scopes' => 'write', 'username' => getenv('ADMIN_USER'), 'password' => getenv('ADMIN_PASS')], []);
if ($code !== 200) { echo "Admin-Anmeldung fehlgeschlagen ($code)\n"; exit(1); }
$admin = ['Authorization: Bearer ' . $token['access_token']];

/** @var CatalogLoader $loader */
$loader = $c->get(CatalogLoader::class);
// cache.object ist nicht öffentlich: der Pool, den der Loader nutzt
$pool = (new ReflectionProperty(CatalogLoader::class, 'cache'))->getValue($loader);
$scContext = $c->get(SalesChannelContextFactory::class)->create(Uuid::randomHex(), $salesChannelId);
$cacheKey = $loader->cacheKey($product, $scContext);
check('Cache aktiv (Schlüssel)', $cacheKey !== null, (string) $cacheKey);
$hit = static fn (): bool => $pool->getItem($cacheKey)->isHit();

[$code, $cfg] = req('GET', "/store-api/ld-mensura/product/$product/configurator", null, $store);
check('Konfigurator 200', $code === 200, (string) $code);
check('Cache nach Konfigurator gefüllt', $hit());
$stored = $pool->getItem($cacheKey)->get();
check('Eintrag nur aus Produkt, Profil, Gruppen, Werten, Sets', is_array($stored) && array_keys($stored) === CatalogCache::SHAREABLE, implode(',', array_keys((array) $stored)));
$json = json_encode($stored, JSON_UNESCAPED_UNICODE);
check('kein EK, keine Marge, keine Kosten im Eintrag', preg_match('/purchase|margin|cost/i', (string) $json) !== 1, strlen((string) $json) . ' Byte');

$price = static function () use ($cfg, $store): ?float {
    [$code, $res] = req('POST', '/store-api/ld-mensura/calculate', ['configuration' => $cfg['defaults']], $store);

    return $code === 200 && ($res['valid'] ?? false) ? (float) $res['price']['total'] : null;
};
$before = $price();
check('Preis vorher', $before !== null && $before > 0, (string) $before);
check('Cache bleibt bei Berechnung', $hit());

$old = $profile['surcharge_percent'] === null ? null : (float) $profile['surcharge_percent'];
$new = ($old ?? 0.0) + 10.0;
[$code] = req('PATCH', '/api/ld-mensura-product-profile/' . $profile['id'], ['surchargePercent' => $new], $admin);
check('Admin: Aufschlag % geändert', $code === 204, (string) $code);
check('Cache sofort verworfen', !$hit());
$after = $price();
check('Preis hält sofort Schritt', $after !== null && $after > $before, "$before → $after");
check('Cache wieder gefüllt', $hit());

[$code] = req('PATCH', '/api/ld-mensura-product-profile/' . $profile['id'], ['surchargePercent' => $old], $admin);
check('Admin: Aufschlag zurückgesetzt', $code === 204, (string) $code);
check('Cache sofort verworfen', !$hit());
$reset = $price();
check('Preis wie vorher', $reset !== null && abs($reset - $before) < 0.005, "$reset");

echo $fail === 0 ? "✓ Katalog-Cache in Ordnung\n" : "✗ $fail Fehler\n";
exit($fail === 0 ? 0 : 1);
