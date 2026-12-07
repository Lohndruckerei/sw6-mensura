<?php
/*
 * Kacheln (P1 c, P2 a) und option.replaced (M27-1 a) im laufenden Shop prüfen – nicht Teil von check-all.
 * Admin-Zugang aus docker/zugaenge.md:
 *   docker exec -i -u www-data -e ADMIN_USER=… -e ADMIN_PASS=… shopware php < tests/Backend/Shop/kacheln.php
 *   optional -e PRODUCT=<Produkt-ID> (Standard SW10100)
 * - Darstellung tiles am Produktprofil speicherbar (Admin-API), Konfigurator meldet layout tiles; unbekannter Wert abgelehnt
 * - SW10100 mit farbigkeit 5-5-partiell: Hinweis option.replaced (requested/taken), cart/add rechnet mit dem genommenen Wert
 * - calculate mit alternatives: Materialpreise und Aufpreise je Wert = einzelne calculate-Aufrufe, nie EK; Antwortzeiten
 *   mit und ohne alternatives (Aufpreise dafür kurz eingeschaltet: display.showPriceHints am Produktprofil)
 * Setzt Darstellung und Anzeige des Profils am Ende zurück.
 */
$product = getenv('PRODUCT') ?: 'b55c72095a6ba66cd4d34abc4473ec13';
$classLoader = require '/var/www/html/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->usePutenv()->bootEnv('/var/www/html/.env');
$conn = Shopware\Core\Kernel::getConnection();

$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void { global $fail; echo ($ok ? 'OK   ' : 'FEHL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n"; if (!$ok) { $fail++; } }
function req(string $method, string $path, ?array $body, array $headers): array
{
    $ch = curl_init('http://localhost' . $path);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'Content-Type: application/json'], $headers),
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body)]);
    $raw = (string) curl_exec($ch);

    return [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), json_decode($raw, true), curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000];
}

$key = $conn->fetchOne("SELECT access_key FROM sales_channel WHERE type_id = UNHEX('8A243080F92E4C719546314B577CF82B') AND active = 1 ORDER BY created_at LIMIT 1");
$profile = $conn->fetchAssociative('SELECT LOWER(HEX(id)) id, layout, display FROM ld_mensura_product_profile WHERE product_id = UNHEX(?) AND active = 1', [$product]);
if ($profile === false) { echo "Produkt $product hat kein aktives Profil\n"; exit(1); }
$store = ['sw-access-key: ' . $key];
[$code, $token] = req('POST', '/api/oauth/token', ['grant_type' => 'password', 'client_id' => 'administration', 'scopes' => 'write', 'username' => getenv('ADMIN_USER'), 'password' => getenv('ADMIN_PASS')], []);
if ($code !== 200) { echo "Admin-Anmeldung fehlgeschlagen ($code)\n"; exit(1); }
$admin = ['Authorization: Bearer ' . $token['access_token']];
$display = $profile['display'] !== null ? json_decode($profile['display'], true) : null;
$restore = static function () use ($profile, $display, $admin): void {
    [$code] = req('PATCH', '/api/ld-mensura-product-profile/' . $profile['id'], ['layout' => $profile['layout'], 'display' => $display], $admin);
    check('Profil zurückgesetzt (Darstellung, Anzeige)', $code === 204, (string) $code);
};

try {
    // 1. tiles
    [$code] = req('PATCH', '/api/ld-mensura-product-profile/' . $profile['id'], ['layout' => 'tiles'], $admin);
    check('Admin: Darstellung „Kacheln“ am Produktprofil gespeichert', $code === 204, (string) $code);
    [$code, $cfg] = req('GET', "/store-api/ld-mensura/product/$product/configurator", null, $store);
    check('Konfigurator: profileLayout tiles', ($cfg['profileLayout'] ?? null) === 'tiles', ($cfg['layout'] ?? '?') . '/' . ($cfg['profileLayout'] ?? '?'));
    [$code] = req('PATCH', '/api/ld-mensura-product-profile/' . $profile['id'], ['layout' => 'kachel'], $admin);
    check('Admin: unbekannte Darstellung abgelehnt', $code >= 400, (string) $code);

    // 2. option.replaced
    $wish = ['configuration' => ['schema' => 1, 'productId' => $product, 'options' => ['farbigkeit' => '5-5-partiell']]];
    [$code, $res] = req('POST', '/store-api/ld-mensura/calculate', $wish, $store);
    $replaced = array_values(array_filter($res['hints'] ?? [], static fn (array $h) => $h['code'] === 'option.replaced'));
    check('calculate: option.replaced für 5-5-partiell', count($replaced) === 1 && $replaced[0]['field'] === 'options.farbigkeit'
        && $replaced[0]['requested'] === '5-5-partiell' && $replaced[0]['taken'] === ($res['configuration']['options']['farbigkeit'] ?? '?'), json_encode($replaced, JSON_UNESCAPED_UNICODE));
    check('calculate: kein option.reset dazu', !in_array('option.reset', array_column($res['hints'] ?? [], 'code'), true));
    [$code, $cart] = req('POST', '/store-api/ld-mensura/cart/add', $wish, $store);
    $item = array_values(array_filter($cart['lineItems'] ?? [], static fn (array $i) => ($i['referencedId'] ?? null) === $product))[0] ?? null;
    check('cart/add rechnet mit dem genommenen Wert', $code === 200 && ($item['payload']['ldMensura']['configuration']['options']['farbigkeit'] ?? null) === $replaced[0]['taken'], (string) $code);

    // 3. alternatives (Aufpreise kurz einschalten, sonst gibt der Server sie nicht heraus)
    [$code] = req('PATCH', '/api/ld-mensura-product-profile/' . $profile['id'], ['layout' => $profile['layout'], 'display' => ['showPriceHints' => true] + (array) $display], $admin);
    check('Admin: Aufpreise am Profil eingeschaltet', $code === 204, (string) $code);
    [, $cfg] = req('GET', "/store-api/ld-mensura/product/$product/configurator", null, $store);
    $base = ['schema' => 1, 'productId' => $product, 'format' => ['width' => 1000, 'height' => 500], 'motifs' => 1, 'perMotif' => 10, 'options' => (array) $cfg['defaults']['options']];
    [$code, $res] = req('POST', '/store-api/ld-mensura/calculate', ['configuration' => $base, 'alternatives' => true], $store);
    $alt = $res['alternatives'] ?? null;
    $total = $res['price']['total'] ?? null;
    check('alternatives vorhanden', $code === 200 && is_array($alt), "price.total $total");
    check('nie EK, Kosten, Marge', preg_match('/purchase|margin|cost|logisti/i', (string) json_encode($alt)) !== 1);
    check('Materialien = Konfigurator', array_column($alt['materials'] ?? [], 'id') === array_column($cfg['materials'], 'id'), count($alt['materials'] ?? []) . ' Materialien');
    $options = (array) $base['options'];
    $n = 0;
    foreach ($alt['materials'] ?? [] as $row) {
        $material = array_values(array_filter($cfg['materials'], static fn (array $m) => $m['id'] === $row['id']))[0];
        $switched = $material['defaults'] ?? [];
        foreach ($options as $group => $value) {
            foreach ($cfg['groups'] as $g) {
                foreach ($g['technicalName'] === $group ? $g['values'] : [] as $v) {
                    if ($v['technicalName'] === $value && (!isset($v['availableForMaterials']) || in_array($row['id'], $v['availableForMaterials'], true))) {
                        $switched[$group] = $value;
                    }
                }
            }
        }
        [, $single] = req('POST', '/store-api/ld-mensura/calculate', ['configuration' => ['materialId' => $row['id'], 'options' => $switched] + $base], $store);
        $ok = ($single['valid'] ?? false) ? abs($single['price']['total'] - (float) $row['total']) < 0.005 : $row['total'] === null;
        check('Material ' . $material['technicalName'], $ok, json_encode($row['total']) . ' / einzeln ' . json_encode($single['price']['total'] ?? null));
        ++$n;
    }
    foreach ((array) ($alt['options'] ?? []) as $group => $rows) {
        foreach ($rows as $row) {
            [, $single] = req('POST', '/store-api/ld-mensura/calculate', ['configuration' => ['options' => [$group => $row['value']] + $options] + $base], $store);
            $taken = $single['configuration']['options'][$group] ?? null;
            $ok = $row['delta'] === null
                ? (!($single['valid'] ?? false) || $taken !== $row['value'])
                : ($taken === $row['value'] && abs(($single['price']['total'] - $total) - $row['delta']) < 0.005);
            check("$group = {$row['value']}", $ok, 'delta ' . json_encode($row['delta']) . ($row['reason'] ?? '' ? ' ' . $row['reason'] : ''));
            ++$n;
        }
    }
    check('Möglichkeiten geprüft', $n > 5, (string) $n);

    // Zeiten (Store-API, warm: Katalog-Cache gefüllt)
    $time = static function (bool $alternatives) use ($base, $store): array {
        $times = [];
        for ($i = 0; $i < 7; ++$i) {
            [, , $ms] = req('POST', '/store-api/ld-mensura/calculate', ['configuration' => $base, 'alternatives' => $alternatives], $store);
            $times[] = $ms;
        }
        sort($times);

        return [$times[3], $times[0], $times[6]];
    };
    [$without, $wMin, $wMax] = $time(false);
    [$with, $aMin, $aMax] = $time(true);
    printf("Zeit calculate ohne alternatives: Median %.0f ms (%.0f–%.0f)\n", $without, $wMin, $wMax);
    printf("Zeit calculate mit  alternatives: Median %.0f ms (%.0f–%.0f)\n", $with, $aMin, $aMax);
    check('mit alternatives warm unter 1 s', $with < 1000, sprintf('%.0f ms', $with));
} finally {
    $restore();
}

echo $fail === 0 ? "✓ Kacheln und option.replaced in Ordnung\n" : "✗ $fail Fehler\n";
exit($fail === 0 ? 0 : 1);
