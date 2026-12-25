<?php
/*
 * „Position ändern“ (cart/add mit replaceLineItemId, Vertrag 25.12.2026) im laufenden Shop prüfen – nicht Teil von check-all.
 *   docker exec -i -u www-data shopware php < tests/Backend/Shop/position-aendern.php   (optional -e PRODUCT=<id>)
 * Nur Store-API, eigener frischer Warenkorb; nichts bleibt zurück außer diesem Gast-Warenkorb.
 */
$product = getenv('PRODUCT') ?: 'b55c72095a6ba66cd4d34abc4473ec13';
require '/var/www/html/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->usePutenv()->bootEnv('/var/www/html/.env');
$conn = Shopware\Core\Kernel::getConnection();

$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void { global $fail; echo ($ok ? 'OK   ' : 'FEHL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n"; if (!$ok) { $fail++; } }
function req(string $method, string $path, ?array $body, array $headers): array
{
    $out = [];
    $ch = curl_init('http://localhost' . $path);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'Content-Type: application/json'], $headers),
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body),
        CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$out): int {
            if (str_contains($line, ':')) { [$k, $v] = explode(':', $line, 2); $out[strtolower(trim($k))] = trim($v); }
            return strlen($line);
        }]);
    $raw = (string) curl_exec($ch);

    return [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), json_decode($raw, true), $out];
}

$key = $conn->fetchOne("SELECT access_key FROM sales_channel WHERE type_id = UNHEX('8A243080F92E4C719546314B577CF82B') AND active = 1 ORDER BY created_at LIMIT 1");
$store = ['sw-access-key: ' . $key, 'sw-context-token: ' . bin2hex(random_bytes(16))];
[, $cfg] = req('GET', "/store-api/ld-mensura/product/$product/configurator", null, $store);
$conf = static fn (int $w, int $h) => ['configuration' => ['schema' => 1, 'productId' => $product, 'format' => ['width' => $w, 'height' => $h], 'motifs' => 1, 'perMotif' => 10, 'options' => (array) ($cfg['defaults']['options'] ?? [])]];
$mensura = static fn (?array $cart) => array_values(array_filter($cart['lineItems'] ?? [], static fn (array $i) => isset($i['payload']['ldMensura'])));

[$code, $cart, $h] = req('POST', '/store-api/ld-mensura/cart/add', $conf(1000, 500), $store);
$id = $h['ld-mensura-line-item-id'] ?? '';
check('Hinzufügen: mode add, lineItemId', $code === 200 && ($h['ld-mensura-cart-mode'] ?? '') === 'add' && preg_match('/^[0-9a-f]{32}$/', $id) === 1, "$code " . json_encode($h['ld-mensura-cart-mode'] ?? null));
$before = $mensura($cart)[0]['price']['totalPrice'] ?? null;

[$code, $cart, $h] = req('POST', '/store-api/ld-mensura/cart/add', $conf(1200, 600) + ['replaceLineItemId' => $id], $store);
$items = $mensura($cart);
check('Ersetzen: mode update, gleiche ID, replaced = ID', $code === 200 && ($h['ld-mensura-cart-mode'] ?? '') === 'update' && ($h['ld-mensura-line-item-id'] ?? '') === $id && ($h['ld-mensura-replaced-line-item-id'] ?? '') === $id, json_encode([$code, $h['ld-mensura-cart-mode'] ?? null]));
check('Ersetzen: genau eine Position, neues Format, neuer Preis', count($items) === 1 && $items[0]['id'] === $id
    && ($items[0]['payload']['ldMensura']['format']['width'] ?? null) === 1200 && ($items[0]['price']['totalPrice'] ?? null) !== $before,
    count($items) . ' Pos., ' . json_encode($items[0]['payload']['ldMensura']['format'] ?? null) . ", $before → " . ($items[0]['price']['totalPrice'] ?? '?'));

[$code, $cart, $h] = req('POST', '/store-api/ld-mensura/cart/add', $conf(800, 400) + ['replaceLineItemId' => str_repeat('a', 32)], $store);
check('Position fehlt: normal hinzugefügt (mode add, zwei Positionen)', $code === 200 && ($h['ld-mensura-cart-mode'] ?? '') === 'add' && count($mensura($cart)) === 2, json_encode([$code, $h['ld-mensura-cart-mode'] ?? null, count($mensura($cart))]));

[$code, $cart, $h] = req('POST', '/store-api/ld-mensura/cart/add', $conf(800, 400) + ['replaceLineItemId' => 'kaputt'], $store);
check('Ungültige ID: wie ohne Feld (add)', $code === 200 && ($h['ld-mensura-cart-mode'] ?? '') === 'add', (string) $code);

exit($fail > 0 ? 1 : 0);
