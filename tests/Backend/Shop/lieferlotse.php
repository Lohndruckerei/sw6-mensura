<?php
/*
 * Andockung an den LieferLotse (INTEGRATION.md 3) im laufenden Shop prüfen – nicht Teil von check-all:
 *   bin/console mensura:demo:seed && docker exec -i shopware php < tests/Backend/Shop/lieferlotse.php
 * Braucht LdLieferLotse (sonst Abbruch mit Hinweis) und dessen Test-Lieferanten D-100/D-200 (sonst ein beliebiger
 * aktiver, nicht interner Lieferant). Eine Testbestellung des Demo-Produkts mit zwei Positionen:
 * - Alu 3 mm: Zuordnung im LieferLotse (Standard, Code „LL-29“) → supplierSource „lieferlotse“, Nummer „124-LL-29…“
 * - Acryl 5 mm: keine Zuordnung, eigenes Feld des Materials (Code „EIG-7“) → supplierSource „mensura“, Nummer „122-EIG-7…“
 * Zuordnung, eigene Felder und Kalkulationscodes werden danach zurückgesetzt; Gast und Bestellung bleiben (Testdaten).
 */
$pdo = new PDO('mysql:host=127.0.0.1;dbname=shopware', 'root', 'root', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void { global $fail; echo ($ok ? 'OK   ' : 'FEHL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n"; if (!$ok) { $fail++; } }
function req(string $method, string $url, ?array $body, array $headers = []): array {
    $ch = curl_init($url);
    $headers = array_merge(['Accept: application/json', 'Content-Type: application/json'], $headers);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_HEADER => true]);
    if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); }
    $raw = (string) curl_exec($ch);
    $size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    preg_match('/sw-context-token: (\S+)/i', substr($raw, 0, $size), $m);
    return [$status, json_decode(substr($raw, $size), true), substr($raw, $size), $m[1] ?? null];
}

$active = $pdo->query("SELECT active FROM plugin WHERE name = 'LdLieferLotse'")->fetchColumn();
if ((int) $active !== 1) {
    echo "LdLieferLotse nicht aktiv – Test übersprungen (Mensura nutzt dann nur die eigenen Felder).\n";
    exit(0);
}

$product = '0194e1a0000070008000000000000a01';
$alu = '0194e1a0000070008000000000000b01';
$acryl = '0194e1a0000070008000000000000b02';
$calc = fn (string $material) => (string) $pdo->query("SELECT LOWER(HEX(pm.calculation_id)) FROM ld_mensura_product_profile_material pm
    JOIN ld_mensura_product_profile p ON p.id = pm.product_profile_id WHERE LOWER(HEX(p.product_id)) = '$product' AND LOWER(HEX(pm.material_id)) = '$material' LIMIT 1")->fetchColumn();
$aluCalc = $calc($alu);
$acrylCalc = $calc($acryl);
$supplier = fn (string $number) => $pdo->query("SELECT LOWER(HEX(id)) FROM ld_supplier WHERE supplier_number = '$number' AND active = 1 AND internal = 0")->fetchColumn()
    ?: $pdo->query("SELECT LOWER(HEX(id)) FROM ld_supplier WHERE active = 1 AND internal = 0 ORDER BY supplier_number LIMIT 1")->fetchColumn();
$llSupplier = (string) $supplier('D-100');
$ownSupplier = (string) $supplier('D-200');
check('Demo-Produkt und Lieferanten vorhanden', $aluCalc !== '' && $acrylCalc !== '' && $llSupplier !== '' && $ownSupplier !== '', "alu $aluCalc, acryl $acrylCalc, LieferLotse $llSupplier, eigen $ownSupplier");

// Ausgangslage merken (zum Zurücksetzen)
$original = [
    'calc' => $pdo->query("SELECT LOWER(HEX(id)) id, supplier_codes FROM ld_mensura_calculation WHERE LOWER(HEX(id)) IN ('$aluCalc', '$acrylCalc')")->fetchAll(PDO::FETCH_KEY_PAIR),
    'acryl' => $pdo->query("SELECT LOWER(HEX(supplier_id)) s, supplier_codes c FROM ld_mensura_material WHERE LOWER(HEX(id)) = '$acryl'")->fetch(PDO::FETCH_ASSOC),
];
$assignment = random_bytes(16);
$now = (new DateTime())->format('Y-m-d H:i:s.v');
$existing = (int) $pdo->query("SELECT COUNT(*) FROM ld_supplier_material WHERE LOWER(HEX(material_id)) IN ('$alu', '$acryl')")->fetchColumn();

try {
    check('Ausgangslage: Alu und Acryl ohne Zuordnung im LieferLotse', $existing === 0, "$existing Zuordnung(en)");

    // Alu: Zuordnung im LieferLotse (Standard + Code); Acryl: nur eigenes Feld
    $pdo->prepare('INSERT INTO ld_supplier_material (id, supplier_id, material_id, supplier_material_code, is_default, priority, active, created_at) VALUES (?, UNHEX(?), UNHEX(?), ?, 1, 1, 1, ?)')
        ->execute([$assignment, $llSupplier, $alu, 'LL-29', $now]);
    $pdo->prepare('UPDATE ld_mensura_material SET supplier_id = UNHEX(?), supplier_codes = ? WHERE id = UNHEX(?)')
        ->execute([$ownSupplier, json_encode([['supplierId' => $ownSupplier, 'code' => 'EIG-7']]), $acryl]);
    // Kalkulationscodes, damit eine Lieferanten-Artikelnummer entsteht (Kalkulation-Material-Optionen)
    $setCalc = $pdo->prepare('UPDATE ld_mensura_calculation SET supplier_codes = ? WHERE id = UNHEX(?)');
    $setCalc->execute([json_encode([['supplierId' => $llSupplier, 'code' => '124']]), $aluCalc]);
    $setCalc->execute([json_encode([['supplierId' => $ownSupplier, 'code' => '122']]), $acrylCalc]);

    // Gast, Warenkorb, Bestellung
    $key = $pdo->query("SELECT access_key FROM sales_channel WHERE type_id = UNHEX('8A243080F92E4C719546314B577CF82B') LIMIT 1")->fetchColumn();
    $country = $pdo->query("SELECT LOWER(HEX(id)) FROM country WHERE iso = 'DE'")->fetchColumn();
    $salutation = $pdo->query("SELECT LOWER(HEX(id)) FROM salutation LIMIT 1")->fetchColumn();
    $store = fn (string $m, string $p, ?array $b, ?string $t) => req($m, 'http://localhost/store-api' . $p, $b, array_filter(['sw-access-key: ' . $key, $t ? 'sw-context-token: ' . $t : null]));
    [$s, , , $token] = $store('POST', '/account/register', [
        'guest' => true, 'salutationId' => $salutation, 'firstName' => 'Test', 'lastName' => 'Kunde',
        'email' => 'mensura-test-' . bin2hex(random_bytes(3)) . '@example.test', 'storefrontUrl' => 'http://localhost', 'acceptedDataProtection' => true,
        'billingAddress' => ['street' => 'Teststraße 1', 'zipcode' => '12345', 'city' => 'Teststadt', 'countryId' => $country],
    ], null);
    check('Gast angelegt', $s === 200 && $token !== null, "status $s");

    // Sortiment-Stand: Standard-Lieferzeit Alu at-5, Acryl at-6
    $position = fn (string $material, array $options, string $delivery) => ['configuration' => ['schema' => 1, 'productId' => $product, 'materialId' => $material,
        'format' => ['width' => 1000, 'height' => 500], 'motifs' => 1, 'perMotif' => 1, 'options' => $options, 'deliveryValue' => $delivery]];
    [$s] = $store('POST', '/ld-mensura/cart/add', $position($alu, ['farbigkeit' => '4-0', 'veredelung' => 'keine', 'bohrung' => 'nein', 'schnitt' => 'recht', 'datencheck' => 'kein'], 'at-5'), $token);
    [$s2, $cart] = $store('POST', '/ld-mensura/cart/add', $position($acryl, ['farbigkeit' => '4-0', 'bohrung' => 'nein', 'schnitt' => 'recht', 'datencheck' => 'kein'], 'at-6'), $token);
    $items = array_values(array_filter($cart['lineItems'] ?? [], fn ($i) => $i['referencedId'] === $product));
    check('Warenkorb: Alu und Acryl', $s === 200 && $s2 === 200 && count($items) === 2, "status $s/$s2, " . count($items));
    // LdProba (falls aktiv): „Druckdaten folgen später“, sonst lehnt der Checkout ab; 404 = ohne Proba weiter
    foreach ($items as $item) {
        [$s] = $store('PATCH', '/ld-proba/cart/line-item/' . $item['id'] . '/artwork', ['delivery' => 'later'], $token);
        if ($s !== 404) {
            check('Proba: Druckdaten folgen später', $s === 200, "status $s");
        }
    }
    [$s, $order] = $store('POST', '/checkout/order', [], $token);
    check('Bestellung angelegt', $s === 200 && isset($order['id']), "status $s " . ($order['errors'][0]['detail'] ?? ''));
    $orderId = (string) ($order['id'] ?? '');
    echo "     Bestellung " . ($order['orderNumber'] ?? '–') . " ($orderId)\n";

    $rows = $pdo->query("SELECT LOWER(HEX(m.material_id)) material, LOWER(HEX(m.supplier_id)) supplier, m.supplier_product_number number,
            JSON_UNQUOTE(JSON_EXTRACT(m.breakdown, '$.supplierSource')) source, m.breakdown
        FROM ld_mensura_order_line_item m
        JOIN order_line_item oli ON oli.id = m.order_line_item_id AND oli.version_id = m.order_line_item_version_id
        WHERE LOWER(HEX(oli.order_id)) = '$orderId' AND oli.version_id = UNHEX('0FA91CE3E96A4BC2BE4BD9CE752C3425')")->fetchAll(PDO::FETCH_ASSOC);
    $byMaterial = array_column($rows, null, 'material');
    check('Schnappschuss je Position', count($rows) === 2, (string) count($rows));

    $a = $byMaterial[$alu] ?? [];
    check('Alu: Lieferant = Standard im LieferLotse', ($a['supplier'] ?? null) === $llSupplier, (string) ($a['supplier'] ?? '–'));
    check('Alu: supplierSource „lieferlotse“', ($a['source'] ?? null) === 'lieferlotse', (string) ($a['source'] ?? '–'));
    check('Alu: Artikelnummer mit Code aus dem LieferLotse', str_starts_with((string) ($a['number'] ?? ''), '124-LL-29'), (string) ($a['number'] ?? '–'));

    $c = $byMaterial[$acryl] ?? [];
    check('Acryl: Lieferant = eigenes Feld (Rückfall)', ($c['supplier'] ?? null) === $ownSupplier, (string) ($c['supplier'] ?? '–'));
    check('Acryl: supplierSource „mensura“', ($c['source'] ?? null) === 'mensura', (string) ($c['source'] ?? '–'));
    check('Acryl: Artikelnummer mit eigenem Code', str_starts_with((string) ($c['number'] ?? ''), '122-EIG-7'), (string) ($c['number'] ?? '–'));
    $numbers = json_decode((string) ($a['breakdown'] ?? '{}'), true)['supplierProductNumbers'] ?? [];
    check('Alu: Nummern je Lieferant nur mit Kalkulationscode', array_keys($numbers) === [$llSupplier], json_encode($numbers));
} finally {
    $pdo->prepare('DELETE FROM ld_supplier_material WHERE id = ?')->execute([$assignment]);
    $pdo->prepare('UPDATE ld_mensura_material SET supplier_id = IF(? IS NULL, NULL, UNHEX(?)), supplier_codes = ? WHERE id = UNHEX(?)')
        ->execute([$original['acryl']['s'], $original['acryl']['s'], $original['acryl']['c'], $acryl]);
    foreach ($original['calc'] as $id => $codes) {
        $pdo->prepare('UPDATE ld_mensura_calculation SET supplier_codes = ? WHERE id = UNHEX(?)')->execute([$codes, $id]);
    }
    echo 'Aufgeräumt: Zuordnungen Alu/Acryl ' . $pdo->query("SELECT COUNT(*) FROM ld_supplier_material WHERE LOWER(HEX(material_id)) IN ('$alu', '$acryl')")->fetchColumn()
        . ', Acryl eigener Lieferant ' . ($pdo->query("SELECT COALESCE(LOWER(HEX(supplier_id)), 'leer') FROM ld_mensura_material WHERE LOWER(HEX(id)) = '$acryl'")->fetchColumn())
        . ', Kalkulationscodes ' . implode('/', array_map(fn ($v) => $v ?? 'leer', $pdo->query("SELECT supplier_codes FROM ld_mensura_calculation WHERE LOWER(HEX(id)) IN ('$aluCalc', '$acrylCalc')")->fetchAll(PDO::FETCH_COLUMN))) . "\n";
}
echo $fail === 0 ? "✓ LieferLotse-Andockung im Shop bestanden\n" : "✗ $fail Fehler\n";
exit($fail === 0 ? 0 : 1);
