<?php
/*
 * Angebot als PDF (docs/contract/README.md „Angebot als PDF“) im laufenden Shop prüfen – nicht Teil von check-all:
 *   bin/console mensura:demo:seed && docker exec -i shopware php < tests/Backend/Shop/offer.php
 * Legt vorübergehend an: Regel +20 % für die Standard-Kundengruppe des Kanals (falls keine da ist), Kundengruppe
 * „Mensura Test Wiederverkäufer“ (ohne Regel = Basis-VK), zwei Geschäftskunden (einer mit offener Anfrage auf die
 * Wiederverkäufer-Gruppe, einer freigeschaltet). Alles wird danach entfernt, die erzeugten Angebote ebenfalls.
 */
$pdo = new PDO('mysql:host=127.0.0.1;dbname=shopware', 'root', 'root', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void { global $fail; echo ($ok ? 'OK   ' : 'FEHL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n"; if (!$ok) { $fail++; } }
function req(string $method, string $url, ?array $body, array $headers = [], string $accept = 'application/json'): array {
    $ch = curl_init($url);
    $headers = array_merge(['Accept: ' . $accept, 'Content-Type: application/json'], $headers);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_HEADER => true]);
    if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); }
    $raw = (string) curl_exec($ch);
    $size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $head = substr($raw, 0, $size);
    preg_match('/sw-context-token: (\S+)/i', $head, $m);
    return [$status, json_decode(substr($raw, $size), true), substr($raw, $size), $m[1] ?? null, $head];
}

$product = '0194e1a0000070008000000000000a01';
$configuration = ['schema' => 1, 'productId' => $product, 'materialId' => '0194e1a0000070008000000000000b01', 'format' => ['width' => 1000, 'height' => 500],
    'motifs' => 1, 'perMotif' => 10, 'options' => ['farbigkeit' => '4-4', 'veredelung' => 'ag-2', 'bohrung' => 'ja', 'schnitt' => 'kontur'],
    'deliveryValue' => 'standard', 'reference' => 'Kostenstelle 4711'];

$channel = $pdo->query("SELECT access_key, LOWER(HEX(customer_group_id)) g, LOWER(HEX(language_id)) l FROM sales_channel WHERE type_id = UNHEX('8A243080F92E4C719546314B577CF82B') LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$key = $channel['access_key'];
$defaultGroup = $channel['g'];
$country = $pdo->query("SELECT LOWER(HEX(id)) FROM country WHERE iso = 'DE'")->fetchColumn();
$salutation = $pdo->query('SELECT LOWER(HEX(id)) FROM salutation LIMIT 1')->fetchColumn();
$store = fn (string $m, string $p, ?array $b, ?string $t, string $accept = 'application/json') => req($m, 'http://localhost/store-api' . $p, $b, array_filter(['sw-access-key: ' . $key, $t ? 'sw-context-token: ' . $t : null]), $accept);
$now = (new DateTime())->format('Y-m-d H:i:s.v');

$tempRule = null;
$resellerGroup = bin2hex(random_bytes(16));
$customers = [];
$numbers = [];
try {
    // Standard-Kundengruppe mit Aufschlag (sonst gäbe es keinen Unterschied zum Basis-VK)
    $hasRule = (int) $pdo->query("SELECT COUNT(*) FROM ld_mensura_customer_group_rule WHERE LOWER(HEX(customer_group_id)) = '$defaultGroup' AND calculation_id IS NULL")->fetchColumn();
    if ($hasRule === 0) {
        $tempRule = bin2hex(random_bytes(16));
        $pdo->prepare('INSERT INTO ld_mensura_customer_group_rule (id, customer_group_id, surcharge_percent, created_at) VALUES (UNHEX(?), UNHEX(?), 20, ?)')->execute([$tempRule, $defaultGroup, $now]);
    }
    $pdo->prepare('INSERT INTO customer_group (id, display_gross, registration_active, created_at) VALUES (UNHEX(?), 0, 0, ?)')->execute([$resellerGroup, $now]);
    $pdo->prepare('INSERT INTO customer_group_translation (customer_group_id, language_id, name, created_at) VALUES (UNHEX(?), UNHEX(?), ?, ?)')
        ->execute([$resellerGroup, $channel['l'], 'Mensura Test Wiederverkäufer', $now]);
    $pdo->prepare("INSERT INTO customer_group_translation (customer_group_id, language_id, name, created_at) SELECT UNHEX(?), UNHEX('2FBB5FE2E29A4D70AA5854CE7CE3E20B'), ?, ? FROM DUAL WHERE ? <> '2fbb5fe2e29a4d70aa5854ce7ce3e20b'")
        ->execute([$resellerGroup, 'Mensura test reseller', $now, $channel['l']]);

    $register = function () use ($store, $salutation, $country): array {
        [$s, $d, , $token] = $store('POST', '/account/register', [
            'accountType' => 'business', 'company' => 'Testfirma GmbH', 'salutationId' => $salutation, 'firstName' => 'Test', 'lastName' => 'Kunde',
            'email' => 'mensura-angebot-' . bin2hex(random_bytes(3)) . '@example.test', 'password' => 'Test1234!Test', 'storefrontUrl' => 'http://localhost',
            'acceptedDataProtection' => true,
            'billingAddress' => ['street' => 'Teststraße 1', 'zipcode' => '12345', 'city' => 'Teststadt', 'countryId' => $country, 'company' => 'Testfirma GmbH'],
        ], null);
        return [$s, $d['id'] ?? null, $token];
    };

    // 1. Gast (ohne Login)
    [$s, , , $guestToken] = $store('GET', '/context', null, null);
    [, $calc] = $store('POST', '/ld-mensura/calculate', ['configuration' => $configuration], $guestToken);
    [$s, $offer, , , $head] = $store('POST', '/ld-mensura/offer', ['configuration' => $configuration], $guestToken);
    $numbers[] = $offer['number'] ?? null;
    check('Gast: JSON-Angebot 200', $s === 200 && ($offer['apiVersion'] ?? null) === 1, "status $s");
    check('Gast: Preis = calculate derselben Sitzung', ($offer['totals']['net'] ?? null) === ($calc['price']['total'] ?? false), json_encode([$offer['totals']['net'] ?? null, $calc['price']['total'] ?? null]));
    check('Gast: ohne Adresse', array_key_exists('customer', $offer ?? []) && $offer['customer'] === null);
    check('Gast: Aufschlag der Standard-Gruppe (> Basis 353,00)', ($offer['totals']['net'] ?? 0) > 353.0, (string) ($offer['totals']['net'] ?? ''));
    check('Nummer im Header = Nummer im Inhalt', stripos($head, 'ld-mensura-offer-number: ' . ($offer['number'] ?? 'x')) !== false, (string) ($offer['number'] ?? ''));
    check('Kein EK/Marge/Logistik im Angebot', !preg_match('/purchase|margin|logisti/i', json_encode($offer)));
    check('Brutto = netto + MwSt.', abs(($offer['totals']['gross'] ?? 0) - ($offer['totals']['net'] ?? 0) - array_sum(array_column($offer['totals']['taxes'] ?? [], 'amount'))) < 0.006);
    check('Hinweise und Referenz', count($offer['notices'] ?? []) === 3 && ($offer['positions'][0]['notes'][0]['text'] ?? '') === 'Kostenstelle 4711');

    [$s, , $pdf, , $head] = $store('POST', '/ld-mensura/offer', ['configuration' => $configuration], $guestToken, 'application/pdf');
    preg_match('/ld-mensura-offer-number: (\S+)/i', $head, $m);
    $numbers[] = $m[1] ?? null;
    check('PDF: 200, application/pdf, beginnt mit %PDF', $s === 200 && stripos($head, 'content-type: application/pdf') !== false && str_starts_with($pdf, '%PDF'), "status $s, " . strlen($pdf) . ' Bytes');
    check('PDF: Dateiname Angebot-….pdf', (bool) preg_match('/content-disposition: attachment; filename="?(Angebot|Quotation)-[^"]+\.pdf/i', $head));
    check('Nummern fortlaufend', $numbers[0] !== $numbers[1] && (int) preg_replace('/\D/', '', (string) $numbers[1]) === (int) preg_replace('/\D/', '', (string) $numbers[0]) + 1, json_encode($numbers));

    $row = $pdo->query('SELECT net_total, gross_total, content, customer_id FROM ld_mensura_offer WHERE offer_number = ' . $pdo->quote((string) $numbers[0]))->fetch(PDO::FETCH_ASSOC);
    check('Angebot gespeichert (ohne EK)', $row !== false && (float) $row['net_total'] === (float) $offer['totals']['net'] && !preg_match('/purchase|margin|logisti/i', (string) $row['content']) && $row['customer_id'] === null);

    // 2. Ungültig: nichts gespeichert
    $before = (int) $pdo->query('SELECT COUNT(*) FROM ld_mensura_offer')->fetchColumn();
    [$s, $d] = $store('POST', '/ld-mensura/offer', ['configuration' => ['format' => ['width' => 1000, 'height' => 99999]] + $configuration], $guestToken);
    check('Ungültig → 400 mit valid=false, nichts gespeichert', $s === 400 && ($d['valid'] ?? true) === false && (int) $pdo->query('SELECT COUNT(*) FROM ld_mensura_offer')->fetchColumn() === $before, "status $s");
    [$s] = $store('POST', '/ld-mensura/offer', ['configuration' => ['productId' => 'kaputt']], $guestToken);
    check('Ohne productId → 400', $s === 400, "status $s");

    // 3. Gewerbekunde ohne Freischaltung (offene Anfrage auf die Wiederverkäufer-Gruppe)
    [$s, $id, $token] = $register();
    $customers[] = $id;
    check('Gewerbekunde registriert und angemeldet', $s === 200 && $id && $token, "status $s");
    $pdo->prepare('UPDATE customer SET requested_customer_group_id = UNHEX(?) WHERE id = UNHEX(?)')->execute([$resellerGroup, $id]);
    [, $business] = $store('POST', '/ld-mensura/offer', ['configuration' => $configuration], $token);
    $numbers[] = $business['number'] ?? null;
    check('Gewerbekunde ohne Freischaltung: Preis wie Gast', ($business['totals']['net'] ?? null) === ($offer['totals']['net'] ?? false), json_encode([$business['totals']['net'] ?? null, $offer['totals']['net'] ?? null]));
    check('Gewerbekunde: Adresse und Kundennummer im Angebot', ($business['customer']['company'] ?? '') === 'Testfirma GmbH' && ($business['customer']['address']['city'] ?? '') === 'Teststadt' && ($business['customer']['customerNumber'] ?? '') !== '');

    // 4. Wiederverkäufer (freigeschaltet): Basis-VK
    [$s, $id, $token] = $register();
    $customers[] = $id;
    $pdo->prepare('UPDATE customer SET customer_group_id = UNHEX(?) WHERE id = UNHEX(?)')->execute([$resellerGroup, $id]);
    [, $calcReseller] = $store('POST', '/ld-mensura/calculate', ['configuration' => $configuration], $token);
    [, $reseller] = $store('POST', '/ld-mensura/offer', ['configuration' => $configuration], $token);
    $numbers[] = $reseller['number'] ?? null;
    check('Wiederverkäufer: Basis-VK 353,00 = calculate', ($reseller['totals']['net'] ?? null) === 353.0 && ($calcReseller['price']['total'] ?? null) === 353.0, json_encode([$reseller['totals']['net'] ?? null, $calcReseller['price']['total'] ?? null]));
} finally {
    foreach (array_filter($numbers) as $number) {
        $pdo->prepare('DELETE FROM ld_mensura_offer WHERE offer_number = ?')->execute([$number]);
    }
    foreach (array_filter($customers) as $id) {
        $pdo->prepare('DELETE FROM customer WHERE id = UNHEX(?)')->execute([$id]);
    }
    $pdo->prepare('DELETE FROM customer_group_translation WHERE customer_group_id = UNHEX(?)')->execute([$resellerGroup]);
    $pdo->prepare('DELETE FROM customer_group WHERE id = UNHEX(?)')->execute([$resellerGroup]);
    if ($tempRule !== null) {
        $pdo->prepare('DELETE FROM ld_mensura_customer_group_rule WHERE id = UNHEX(?)')->execute([$tempRule]);
    }
    echo 'Aufgeräumt: Testkunden ' . $pdo->query("SELECT COUNT(*) FROM customer WHERE email LIKE 'mensura-angebot-%'")->fetchColumn() . " übrig\n";
}
echo $fail === 0 ? "✓ Angebot als PDF im Shop bestanden\n" : "✗ $fail Fehler\n";
exit($fail === 0 ? 0 : 1);
