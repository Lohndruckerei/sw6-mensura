// Inhaltliche Prüfungen des Vertrags, die ein JSON-Schema nicht ausdrücken kann.
// Aufruf: node .github/scripts/check-contract.mjs  (aus dem Plugin-Verzeichnis)
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';

const root = 'docs/contract';
let failures = 0;
const fail = (file, msg) => { failures++; console.error(`✗ ${file}: ${msg}`); };

// 1. Keine Einkaufspreise in Vertrag und Beispielfällen
const forbidden = /"(purchase\w*|pricePurchase|ek|einkauf\w*|margin\w*|contributionMargin)"\s*:/i;
const walk = (dir) => readdirSync(dir, { withFileTypes: true }).flatMap((e) => (e.isDirectory() ? walk(join(dir, e.name)) : [join(dir, e.name)]));
for (const file of walk(root).filter((f) => /\.(json|ya?ml)$/.test(f))) {
  const text = readFileSync(file, 'utf8');
  if (forbidden.test(text)) fail(file, 'enthält ein Einkaufspreis-/Margenfeld');
}

// 1b. Kein Logistikanteil im Vertrag (KONZEPT 3d.4): er ist für den Kunden unsichtbar, nur der Gesamtpreis zählt
for (const file of walk(root).filter((f) => /\.(json|ya?ml|md)$/.test(f))) {
  if (/logisti/i.test(readFileSync(file, 'utf8')) || /logisti/i.test(file)) fail(file, 'erwähnt den Logistikanteil (darf nie in den Vertrag)');
}

// 2. Beispielfälle: Paare vollständig, Sollpreise in sich stimmig
const calcDir = join(root, 'fixtures', 'calculate');
const files = readdirSync(calcDir);
const names = new Set(files.map((f) => f.replace(/\.(request|expected)\.json$/, '')));
for (const name of names) {
  const reqFile = join(calcDir, `${name}.request.json`);
  const expFile = join(calcDir, `${name}.expected.json`);
  if (!files.includes(`${name}.request.json`) || !files.includes(`${name}.expected.json`)) { fail(name, 'request/expected unvollständig'); continue; }
  const req = JSON.parse(readFileSync(reqFile, 'utf8'));
  const exp = JSON.parse(readFileSync(expFile, 'utf8'));
  if (exp.configuration.productId !== req.productId) fail(expFile, 'productId weicht von der Anfrage ab');
  if (exp.valid && !exp.price) fail(expFile, 'valid=true, aber kein price');
  if (!exp.valid && exp.price) fail(expFile, 'valid=false darf keinen price haben');
  if (!exp.valid && exp.errors.length === 0) fail(expFile, 'valid=false ohne errors');
  if (exp.price) {
    const p = exp.price;
    const q = req.motifs * req.perMotif;
    const area = (req.format.width * req.format.height) / 1e6 * q;
    if (p.quantity !== q) fail(expFile, `quantity ${p.quantity} ≠ Motive × Stück ${q}`);
    if (Math.abs(p.area - area) > 0.0005) fail(expFile, `area ${p.area} ≠ ${area}`);
    if (Math.abs(p.perPiece * q - p.total) > 0.011) fail(expFile, `perPiece × quantity ≠ total`);
    if (Math.abs(p.total / area - p.perSqm) > 0.011) fail(expFile, `total / area ≠ perSqm`);
    if (p.areas) {
      const a = p.areas;
      if (Math.abs(a.total - p.area) > 0.0005) fail(expFile, `areas.total ${a.total} ≠ area ${p.area}`);
      if (Math.abs(a.piece * q - a.total) > 0.0005) fail(expFile, 'areas.piece × quantity ≠ areas.total');
      if (a.billed < a.total - 0.0005) fail(expFile, 'areas.billed kleiner als die Gesamtfläche');
      if (a.minArea != null && a.billed < a.minArea - 0.0005) fail(expFile, 'areas.billed kleiner als minArea');
    }
    const hasMinHint = exp.hints.some((h) => h.code === 'price.minimum_applied');
    if (p.minimumApplied !== hasMinHint) fail(expFile, 'minimumApplied und Hinweis price.minimum_applied passen nicht zusammen');
  }
}

// 3. Angebote: Paare vollständig, Summen stimmig, Preis = calculate-Sollwert derselben Konfiguration, Gültigkeit
const offerDir = join(root, 'fixtures', 'offer');
const offerFiles = readdirSync(offerDir);
const offerNames = new Set(offerFiles.map((f) => f.replace(/\.(request|expected)\.json$/, '')));
const cent = (a, b) => Math.abs(a - b) <= 0.005;
const canon = (v) => (Array.isArray(v) ? v.map(canon) : v && typeof v === 'object'
  ? Object.fromEntries(Object.keys(v).sort().map((k) => [k, canon(v[k])])) : v);
const sameJson = (a, b) => JSON.stringify(canon(a)) === JSON.stringify(canon(b));
for (const name of offerNames) {
  const expFile = join(offerDir, `${name}.expected.json`);
  if (!offerFiles.includes(`${name}.request.json`) || !offerFiles.includes(`${name}.expected.json`)) { fail(name, 'request/expected unvollständig'); continue; }
  const req = JSON.parse(readFileSync(join(offerDir, `${name}.request.json`), 'utf8'));
  const exp = JSON.parse(readFileSync(expFile, 'utf8'));
  if (!req.configuration) { fail(name, 'request ohne configuration'); continue; }
  const pos = exp.positions;
  const net = pos.reduce((sum, p) => sum + p.total, 0);
  if (!cent(net, exp.totals.net)) fail(expFile, `totals.net ${exp.totals.net} ≠ Summe der Positionen ${net}`);
  for (const tax of exp.totals.taxes) {
    if (!cent(Math.round(exp.totals.net * tax.rate) / 100, tax.amount)) fail(expFile, `MwSt. ${tax.amount} ≠ ${tax.rate} % von ${exp.totals.net}`);
  }
  const taxes = exp.totals.taxes.reduce((sum, t) => sum + t.amount, 0);
  if (!cent(exp.totals.net + taxes, exp.totals.gross)) fail(expFile, 'gross ≠ net + MwSt.');
  const days = (Date.parse(exp.validUntil) - Date.parse(exp.date)) / 864e5;
  if (days !== 14) fail(expFile, `validUntil liegt ${days} statt 14 Tage (offerValidDays-Standard) nach date`);
  for (const code of ['offer.plus_tax', 'offer.plus_costs', 'offer.non_binding']) {
    if (!exp.notices.some((n) => n.code === code)) fail(expFile, `Hinweis ${code} fehlt`);
  }
  if (pos.length === 1) {
    const p = pos[0];
    if (p.product.id !== req.configuration.productId) fail(expFile, 'productId weicht von der Anfrage ab');
    if (p.quantity !== p.motifs * p.perMotif) fail(expFile, 'quantity ≠ Motive × Stück');
    if (Math.abs(p.area - (p.format.width * p.format.height) / 1e6 * p.quantity) > 0.0005) fail(expFile, 'area ≠ B × H × Stück');
    const ref = req.configuration.reference;
    if (ref && !p.notes.some((n) => n.type === 'reference' && n.text === ref)) fail(expFile, 'Referenz fehlt in notes');
    // derselbe Fall als calculate-Beispiel (ohne reference): Preis muss gleich sein
    for (const calcName of names) {
      const calcReq = JSON.parse(readFileSync(join(calcDir, `${calcName}.request.json`), 'utf8'));
      const { reference, ...withoutRef } = req.configuration;
      if (sameJson(calcReq, withoutRef)) {
        const calcExp = JSON.parse(readFileSync(join(calcDir, `${calcName}.expected.json`), 'utf8'));
        if (!cent(calcExp.price.total, p.total)) fail(expFile, `Positionspreis ${p.total} ≠ calculate ${calcName} ${calcExp.price.total}`);
      }
    }
  }
}

if (failures) { console.error(`\n${failures} Fehler im Vertrag.`); process.exit(1); }
console.log(`✓ Vertrag in Ordnung (${names.size} Beispielfälle, ${offerNames.size} Angebote).`);
