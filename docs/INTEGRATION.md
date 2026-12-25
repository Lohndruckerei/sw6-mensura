# Mensura – Schnittstellen zur Plugin-Familie

Stand: 07.11.2026. Mensura berechnet und speichert, **was** der Kunde bestellt hat und **was es kostet**.
Andere Plugins entscheiden, **wer** es fertigt, und verwalten den Auftrag. Es gibt keine harten
Abhängigkeiten: Mensura läuft ohne LieferLotse, und LieferLotse ohne Mensura.

```
Kunde ─► Mensura-Konfigurator ─► Warenkorb (Produktposition + Konfiguration) ─► Bestellung
                                                                                   │
              ┌────────────────────────────────────────────────────────────────────┤
              ▼                                                                    ▼
   Auftragsverteilung (künftig)                              Auftragsverwaltung, Versand,
   wählt Lieferant je Position ─► LieferLotse ─► Datenschnittstelle   Rechnung, Buchhaltung (künftig)
   (Vorschlag von Mensura)         (E-Mail, FTP, SFTP, API …)          lesen Konfiguration + EK/VK
```

## 1. Bestellposition

- Konfigurierte Artikel bleiben **normale Produktpositionen** (`type = product`, mit `productId`). Nur so
  findet der `SupplierResolver` des LieferLotse die Lieferanten des Produkts. Den Preis setzt Mensura
  serverseitig über einen eigenen CartProcessor.
- Die Konfiguration steht im Payload der Position unter dem Schlüssel `ldMensura` (öffentlich, ohne Preise):

  ```json
  {
    "ldMensura": {
      "schema": 1,
      "calculation": "aluverbund",
      "material":    { "id": "…", "key": "alu-3mm", "name": "Aluverbundplatte 3 mm" },
      "format":      { "width": 1000, "height": 500, "rotated": false, "unit": "mm" },
      "area":        { "piece": 0.5, "total": 5.0, "billed": 5.0 },
      "weight":      { "perSqm": 3.8, "piece": 1.9, "total": 19.0, "unit": "kg" },
      "motifs": 2, "perMotif": 5,
      "options": [ { "group": "farbigkeit", "groupName": "Farbigkeit", "value": "4-4", "valueName": "4/4 beidseitig bedruckt" } ],
      "sku": "ALU3-1000x500-44-KON",
      "delivery": "at-5", "productionDays": 5
    },
    "ldDeliveryDate": "2026-11-20"
  }
  ```
- Umgesetzt in v0.4.0 (`Service/Cart`): zusätzlich `delivery` (technischer Name der Lieferzeit), `reference` und
  `configuration` (normalisierte Konfiguration laut `docs/contract/schema/configuration.schema.json`, daraus rechnet der
  `MensuraCartProcessor` bei jeder Warenkorbberechnung neu). Menge der Position = Gesamtmenge der Konfiguration; das
  Shopware-Produkt braucht eine ausreichende Höchstbestellmenge (`maxPurchase`), sonst kürzt Shopware vorher.
- **Rundung (Entscheidung 09.11.2026):** Der Gesamtpreis der Position ist exakt der Engine-Preis; der Stückpreis
  ist nur gerundete Anzeige (12,50 € ÷ 3 → 4,17 €, „3 × 4,17“ ≠ 12,50 ist gewollt). Grund: Bei großen Auflagen mit
  kleinen Stückpreisen würde „Stückpreis auf Cent × Menge“ spürbar verteuern (300 Flyer 35,00 € → 36,00 €). Die
  `priceDefinition` trägt deshalb den Gesamtpreis mit Menge 1.
- **Währung:** Preise sind in der Basiswährung (EUR) gepflegt; Endbeträge (VK und EK, Mindestpreis) werden mit dem
  Währungsfaktor des Verkaufskanals umgerechnet, danach gerundet. Eine Endpreis-Rundung führt nie unter den Mindestpreis.
- **Bohrungen (I8, 05.12.2026):** Bei einem Wert einer Gruppe vom Typ `holes` mit Bohrbild steht im Payload
  `holes` = `{pattern, perPiece, total, countSource, diameterMm, edgeMm}`, bei verschiedener Zählung je Motiv zusätzlich
  `perMotif` (Liste je Motiv, I8-10 a; `total` = Σ je Motiv × Stück) (wie in calculate, Beispiel
  `docs/contract/fixtures/payload/holes.example.json`), die Eingaben in `configuration.holes`; sonst fehlt der Schlüssel.
  Proba schreibt `ldProba.contours.hole.count` in den Payload der Position und rechnet den Warenkorb neu; der
  `MensuraCartProcessor` nimmt dann diese Zahl (`countSource: file`). Fehlt sie bei „automatisch“, sperrt
  `MensuraCartBlockedError` (`blockOrder`) die Bestellung, die Position bleibt.
- **Nur konfiguriert käuflich:** Positionen eines Produkts mit aktivem Mensura-Profil **ohne** `configuration` (Kauf-Button
  im Listing, `/checkout/line-item/add`, Store-API) entfernt der `MensuraCartProcessor` mit Hinweis
  (`cart.configuration_required`) – sonst ginge das Produkt zum Shopware-Stammpreis weg.
- **Feste Obergrenzen** unabhängig von Kalkulation und Profil: höchstens 1.000 Motive und 1.000.000 Stück je Position
  (`PriceEngine::HARD_MAX_MOTIFS`/`HARD_MAX_QUANTITY`, Fehler `quantity.motifs_max`/`quantity.max` mit `fix`); Riesenzahlen
  laufen nicht mehr über.
- **Gewicht und Maße für den Versand:** `weight` = Gewicht je m² des Materials × Fläche (kg). Zusätzlich setzt der
  CartProcessor die Shopware-Lieferinformation der Position (Gewicht je Stück in kg, Breite/Höhe in mm aus der
  Konfiguration). So rechnen Shopware-Versandregeln (z. B. Warenkorbgewicht) und ein späteres Versand-Plugin mit den
  echten Werten statt mit den Produkt-Stammdaten. Ohne Gewicht am Material bleibt `weight` null.
- **Versandklasse, längste Seite, Abholung (Vertrag 03.12.2026, mit Vectura abgestimmt; Benutzerentscheidung
  vectura-klasse a):** drei zusätzliche, optionale Felder im Payload `ldMensura`. Sie stehen im Warenkorb (für die
  Versandberechnung) und frieren mit dem Payload in der Bestellposition ein.

  ```json
  { "ldMensura": { "shippingClass": "plate", "longestSide": 1500, "pickupAllowed": true } }
  ```

  | Feld | Typ | Bedeutung |
  |---|---|---|
  | `shippingClass` | `"plate"` \| `"flat"` \| `"roll"` \| `"parcel"` \| `null` | `plate` starre Platte (Alu-Verbund, Acryl, Hartschaum, Displaykarton …; Format-Staffel und Überlänge gelten); `flat` flexibel, flach im Karton (Folie als Bogen, Papier, Aufkleber); `roll` gerollt (Folie, Banner, Textil); `parcel` Kleinteile und Zubehör im Standardpaket; `null` = nicht gepflegt |
  | `longestSide` | int (mm) \| `null` | Paketlänge der Position: bei `roll` die Seite quer zur Wicklung (kürzere Seite des Endformats, also die Rollenbreite), sonst die längere Seite des Endformats, jeweils inklusive Formatzugaben der gewählten Werte; bei Teilung das größte Teil |
  | `pickupAllowed` | bool \| `null` | Material darf abgeholt werden (gepflegt am Material). Ob die Position intern produziert wird, entscheidet nicht Mensura, sondern der Lieferant (LieferLotse/Ordo) |

  - **Herkunft von `shippingClass`:** Der erste gesetzte Wert gewinnt, in dieser Reihenfolge: gewählter Optionswert
    (z. B. „gerollt“/„flach“ bei Folie; bei mehreren gesetzten Werten der erste in Set-Reihenfolge), Material, Kalkulation.
    Gepflegt wird das im Mensura-Admin.
  - **Regeln für Leser** (Vectura u. a.): Unbekannte Werte und `null` behandeln wie „nicht gepflegt“, dann gelten die
    eigenen Rückfall-Regeln. Neue Werte kommen nur dazu, bestehende ändern ihre Bedeutung nie. Fehlt ein Feld (ältere
    Bestellungen), gilt es als `null`.
  - **Umgesetzt** (`Service/Calculation/ShippingClass`, Migration `1794200200`): Spalten `shipping_class` an
    `ld_mensura_calculation`, `ld_mensura_material` und `ld_mensura_option_value`, dazu `pickup_allowed` am Material;
    erlaubte Werte `ShippingClass::CLASSES`, beim Schreiben geprüft (`ShippingClassValidator`). Beim Optionswert liegt die
    Klasse am Wert selbst, nicht an der Zuordnung Kalkulation × Wert: Dort stehen schon die technischen Eigenschaften des
    Werts (Formatzugabe, Teilungsart, Werktage); die Zuordnung trägt Preise, Bedingungen und einzelne Abweichungen. Gesetzt wird der Payload bei
    jeder Warenkorbberechnung (`LineItemFactory::payload`). Demo: Platten `plate`, Folien, Banner und Textil `roll`.
- **Druckangaben `print` (M25-1, Vertrag 06.12.2026, Benutzerentscheidung Runde 25 a):** optionales Feld im Payload
  `ldMensura`. Es sagt Proba und anderen Lesern verlässlich, wie gedruckt wird, ohne technische Namen zu parsen.

  ```json
  { "ldMensura": { "print": { "sides": 2, "white": "partial", "whiteOrder": "under" } } }
  ```

  | Feld | Werte | Bedeutung |
  |---|---|---|
  | `sides` | `1` \| `2` \| `null` | bedruckte Seiten; `null` = keine Angabe (z. B. unbedruckt oder nicht gepflegt) |
  | `white` | `"none"` \| `"partial"` \| `"full"` \| `null` | Weißdruck: keiner, partiell (Sonderfarbe in der Datei nötig), vollflächig (ergänzen wir) |
  | `whiteOrder` | `"under"` \| `"over"` \| `"only"` \| `null` | Weiß unter den Farben (z. B. auf transparentem Material), darüber (Konterdruck, Day & Night) oder nur Weiß ohne 4C |

  - **Pflege:** an jedem **Optionswert** drei optionale Felder (Admin, Reiter des Werts; leer = keine Angabe):
    `printSides`, `printWhite`, `printWhiteOrder`. Startwerte setzt Mensura für die vorhandenen Werte, z. B.:
    - `farbigkeit`: `4-0` → 1, `4-4` → 2, `4-0w-partiell` → 1/partial/under, `5-5-voll` → 2/full/under,
      `5-0-dn` → 1/full/over
    - Folie `weissdruck`: `4c-weissdruck-partiell` → partial/over, `weissdruck-flaechig-kein-4c` → full/only
  - **Ermittlung je Position:** aus allen gewählten Optionswerten (aktive Gruppen).
    - Je Feld gilt der erste gewählte Wert, der eine Angabe hat, in der Reihenfolge der Gruppen.
    - Hat kein Wert eine Angabe, ist das Feld `null`. `print` fehlt nur, wenn keines der drei Felder bestimmt ist.
    - `white: "none"` von einem späteren Wert überschreibt kein früheres `partial`/`full` (Weiß gewinnt).
  - **Leser:** Proba (Seitenzahl, Prüfung „Sonderfarbe Weiss“ bei `partial`, Datei-Zahl bei mehreren Dateien je Position);
    Opus darf es lesen. Fehlt das Feld (ältere Bestellungen), bleibt der Rückfall des Lesers, z. B. Probas Namensmuster.
  - Neue Werte kommen nur dazu; unbekannte Werte wie `null` behandeln.
  - Beispiel-Payload: `docs/contract/fixtures/payload/print.example.json`.
  - **Umsetzung:** Kern (drei Felder am Optionswert mit Migration und Startwerten, Ermittlung, Payload und Schnappschuss),
    Arbeitsplatz (drei Auswahlfelder mit Hilfetext am Optionswert).
  - **Umgesetzt (Kern, 07.12.2026, Merge kern/print-angaben a4c94b5):** Migration `1794200700PrintSpec` (Spalten
    `print_sides`, `print_white`, `print_white_order` am Optionswert, Startwerte für die Demo-Gruppen farbigkeit, druck,
    weissdruck), Ermittlung `Service/Calculation/PrintSpec`, Prüfung `PrintSpecValidator`; `print` steht im Payload
    und im Schnappschuss unter `configuration.print`. Geprüft im Shop: 4/4 → `{sides: 2, white: "none"}`,
    4/0 → `{sides: 1, white: "none"}`. Arbeitsplatz: drei Auswahlfelder am Optionswert (Merge 0c28639). Startwerte M26-2 (Migration, nur leere Felder) und Spalten `print_sides`, `print_white`, `print_white_order` im Sortiment-Import: Merge 70f779a.
  - **Gemeinsamer Weiß-Test mit Opus (o29-1 b, 07.12.2026):** Testbestellung 260047 (8 Positionen) – 4-0w-*, 5-5-voll,
    weissdruck-*-4c → `under`; 5-0-dn → `over`; weissdruck-*-kein-4c → `only`; 4-0 → `none`; folie-weiss druck/1-motiv →
    `white: null`. Opus routet allein über die Druckangabe (null und none ohne Weiß-Weg); die alte Weiß-Option als
    Routing-Weg (S1d) ist in LD-DEV entfernt.
- **„Einstellungen wie Best.-Nr. …“ – `repeatOf` (N3, Vertrag 04.12.2026, Benutzerentscheidung N3 a + b):** optionales Feld
  im Payload `ldMensura` und in der `configuration` (Schema `configuration.schema.json`). Es verweist auf **genau eine
  Position** einer früheren Bestellung desselben Kunden, damit die Produktion (Opus) deren Einstellungen (Druckprofil,
  Farben, Maschine) übernimmt – auch wenn Motiv oder Material sich geändert haben. Auf den Preis wirkt es nicht.

  ```json
  { "ldMensura": { "repeatOf": { "lineItemId": "0193f0c1a2b34c5d8e9f0a1b2c3d4e5f", "orderNumber": "10042",
                                 "source": "configurator", "filesReused": false } } }
  ```

  | Feld | Typ | Bedeutung |
  |---|---|---|
  | `lineItemId` | id (32 hex), Pflicht | `order_line_item.id` der früheren Position, maßgeblich |
  | `orderNumber` | string | Bestellnummer der früheren Bestellung; setzt der Server aus der Bestellung (Eingabe wird nur angezeigt) |
  | `source` | `"configurator"` \| `"reorder"`, Pflicht | `configurator` = Kunde wählt im Konfigurator „gleiche Einstellungen wie …“; `reorder` = „Nachbestellen“ im Partnerportal (unveränderte Nachproduktion) |
  | `filesReused` | bool | `true` = Druckdaten der früheren Position unverändert übernommen (`reorder` mit `reuseFiles`; seit 20.12.2026 auch `configurator`, siehe „Erweiterung 20.12.2026“), sonst `false` |

  - **Quellen:** Beide schreiben dasselbe Feld. Der Konfigurator bietet die früheren Mensura-Positionen des **angemeldeten**
    Kunden zur Auswahl (je Position, nicht je Bestellung: Bestellnummer, Datum, Produkt, Material, Format). Das Partnerportal
    setzt beim Nachbestellen (`…/reorder`) `repeatOf` auf die nachbestellte Position, `source: "reorder"`.
  - **Prüfung (serverseitig, bei jeder Warenkorbberechnung):** Die Position muss existieren, zu einer Bestellung desselben
    Kunden gehören und eine Mensura-Position sein (Payload `ldMensura`). Sonst – auch bei Gästen – wird das Feld
    **verworfen** (Hinweis `repeat.dropped`), die Bestellung bleibt möglich, keine Sperre. `orderNumber` wird aus der
    Bestellung gesetzt.
  - **Bestellung:** Das Feld friert wie der übrige Payload unverändert in der Bestellposition ein.
  - **Leser:** Opus (lesend; Job zur `lineItemId` vorhanden → Einstellungen übernehmen, sonst nur Hinweis), Proba
    (`filesReused`), Ordo. Fehlt das Feld, gibt es keinen Bezug. Neue `source`-Werte kommen nur dazu; unbekannte wie
    `configurator` behandeln.
  - **Erweiterung 06.12.2026 (Benutzeranmerkung Runde 23):** Der Kunde gibt den Bezug immer als **Bestellnummer +
    Positionsnummer** an. Er wählt sie aus oder tippt sie von Hand ein, angezeigt als „Best.-Nr. - Pos.“, z. B.
    „10362 - 1“. Deshalb gilt:
    - `repeatOf` braucht `source` und **entweder** `lineItemId` (Auswahl) **oder** `orderNumber` + `position`
      (Eingabe von Hand).
    - Der Server ermittelt daraus die Position und setzt im Payload immer alle drei Felder: `lineItemId`,
      `orderNumber`, `position`.
    - `position` = `order_line_item.position` der früheren Position, 1 …, wie bei Proba, Ordo und Partnerportal.
      Zuschlagspositionen zählen mit, so wie Shopware nummeriert.
    - Gründe beim Verwerfen, als Hinweis `repeat.dropped` mit `reason`:
      - `not_found`: Bestellung oder Position gibt es nicht.
      - `foreign`: nicht derselbe Kunde, oder ein Gast.
      - `not_configurable`: keine Mensura-Position, z. B. Klassiko 3.
    - **Zwei Wege** (Benutzer):
      1. **Unveränderte Nachbestellung** über das Partnerportal (`source: "reorder"`): Der Kunde sieht Daten und
         Einstellungen. Bei „dieselben Druckdaten“ übernimmt Proba die alte Datei unter der neuen Nummer
         (`filesReused: true`). Artikel ohne Konfigurator, z. B. Klassiko 3, bestellt das Portal ohne `repeatOf` nach.
      2. **„Gleiche Einstellungen wie …“** im Mensura-Konfigurator (`source: "configurator"`). Format, Material, Motive
         und Daten dürfen völlig anders sein; es geht z. B. um gleiche Farbwiedergabe bei Logos.
    - **Einstieg per Link:** Der Konfigurator-Hash nimmt `rp=<Bestellnummer>-<Position>` an, z. B.
      `#lm?…&rp=10362-1`. Damit ist „gleiche Einstellungen wie 10362 - 1“ vorbelegt; die Prüfung bleibt beim Server.
      Das Partnerportal kann so aus einer alten Position in den Konfigurator verlinken.
    - **Store-API-Liste** der früheren Positionen (Kern): je Position `lineItemId`, `orderNumber`, `position`, Datum,
      Produkt, Material, Format. Mit Filter `orderNumber` + `position` dient sie zugleich der Prüfung einer Eingabe von
      Hand, mit Anzeige der Einstellungen.
    - Bestellnummernformat (Jahr vorn, Wechsel am 01.01.) regelt Umgebung LD-DEV systemweit. Mensura behandelt
      `orderNumber` als beliebige Zeichenkette.
  - Beispiel-Payload für Fixtures: `docs/contract/fixtures/payload/repeat-of.example.json`.
  - **Umsetzung:**
    - Kern: Prüfung samt Auflösung von `orderNumber` + `position`, Payload, Store-API-Liste.
    - Frontend: Auswahl, Eingabe von Hand, `rp=` im Link.
    - Partnerportal: `reorder` setzt das Feld.
    - Zeitplan laut Benutzer: jetzt (Runde 23, Antwort a), zuerst Kern, dann Frontend.
  - **Umgesetzt (Kern, 06.12.2026, main 680982b):**
    - Prüfung: `Service/Repeat/RepeatOfResolver` an jeder Berechnung mit Kunde, also calculate, cart/add und Warenkorb.
      Hinweis in `hints` = `{code: "repeat.dropped", field: "repeatOf", reason}`.
    - Positionsliste: `GET /store-api/ld-mensura/repeat/positions?limit=&page=[&orderNumber=&position=]`, in der
      Storefront `GET /ld-mensura/repeat/positions`.
      - Gast → 401 `customer.not_logged_in`.
      - Je Eintrag `label` = „Best.-Nr. - Pos.“, keine Preise.
      - Mit Filter ohne Treffer: `positions: []` und `reason`.
      - Schema: `docs/contract/schema/repeat-positions.schema.json`.
  - **Umgesetzt (Frontend, 07.12.2026, Merge frontend/repeat-of 0ba2b1f):** Auswahl der früheren Positionen und Eingabe
    von Hand im Konfigurator nur für angemeldete Kunden (`loggedIn` in den Optionen), `rp=` im Link, Hinweis bei verworfenem Bezug
    (`repeat.dropped`) im Konfigurator, Bezug in der Warenkorbzeile. Geprüft: angemeldet Liste „10362 - 1“, als Gast 401 und kein Feld.
  - **Erweiterung 20.12.2026 (F-5, Benutzerentscheidung 20.12.): „Gleiche Einstellungen wie …“ übernimmt alles.**
    Wählt der Kunde im Konfigurator eine frühere Position, übernimmt der Konfigurator **Format, Material, Motive, Stückzahl
    und Optionen** (samt freier Eingabe `options[].input`) aus dem Eintrag der Positionsliste (`repeat-positions.schema.json`,
    keine neuen Felder nötig). Der Kunde kann danach alles ändern; der Bezug bleibt. Was es beim aktuellen Produkt nicht gibt
    (Material, Gruppe, Wert), lässt der Konfigurator weg und zeigt es an. Lieferzeit, Teilung und Bohrungen wählt der Kunde neu.
    - **Druckdaten:** Der Konfigurator bietet „Druckdaten dieser Position verwenden“ (vorgewählt). Dann schickt er
      `repeatOf.filesReused: true` mit `source: "configurator"`. Der Server übernimmt `filesReused` jetzt bei `configurator`
      **und** `reorder`, jeweils nur mit ausdrücklich angegebener `source`; unbekannte `source` gilt weiter als `configurator`
      mit `filesReused: false`. Bestehende Payloads bleiben gültig, `schema` bleibt 1.
    - **Leser:** Proba übernimmt bei `filesReused: true` die freigegebene Druckdatei der Position `lineItemId` für die neue
      Position, mit denselben Regeln wie beim Nachbestellen (`ReuseRules`: gleiche Maße, Seiten, Schnitt, Material,
      Kalkulation, Motive; sonst neue Daten anfordern mit Hinweis). Bis Proba das liest, bleibt es beim Hochladen wie bisher.
      Partnerportal und Ordo zeigen `filesReused` wie beim Nachbestellen an.
    - Umsetzung: Kern `RepeatOf::parse` (Branch `kern/wiederholung-alles`), Frontend Übernahme und Auswahl Druckdaten
      (`frontend/testtag-20-12`), Proba Übernahme der Datei (offen, Proba-Hauptsitzung).
- **Hinweise im Payload – `hints` (M29-1 a, Vertrag 07.12.2026, Wunsch des Partnerportals):** Pflichtfeld im Payload
  `ldMensura` jeder Mensura-Position, neuer Schlüssel ohne Erhöhung von `schema`.
  - Inhalt: **alle** Hinweise (`hints`) der **letzten** Berechnung dieser Position durch den `MensuraCartProcessor`, in
    derselben Form wie `hints` in calculate (`calculation-result.schema.json` → `$defs/message`: `code`, `message`, `field`,
    optional `fix`, `reason`, `requested`, `taken`), z. B. `repeat.dropped`, `option.replaced`, `option.reset`,
    `price.minimum_applied`. Ohne Hinweise `[]`, nie `null` und nie fehlend (ältere Positionen ohne Schlüssel: Leser
    behandeln fehlend wie `[]`).
  - Fehler (`errors`) stehen **nicht** darin; ungültige Konfigurationen behandelt der Warenkorb wie bisher.
  - Wird bei jeder Warenkorbberechnung neu gesetzt (ersetzt, nicht angehängt). `message` ist in der Sprache des
    Verkaufskanal-Kontexts der Berechnung. Keine Preise, kein EK.
  - **Präzisierung (Benutzer, 07.12.2026): Eingabe-Hinweise bleiben erhalten.** Im Payload steht die bereits bereinigte
    Konfiguration; eine Neuberechnung im Warenkorb erzeugt Hinweise zur ursprünglichen Eingabe deshalb nicht erneut.
    Diese Eingabe-Hinweise (`repeat.dropped`, `option.*` wie replaced/reset/fixed/excluded/removed/unknown sowie
    Zurücksetzen von Material, Format, Menge, Lieferzeit) übernimmt die Neuberechnung aus dem vorigen Payload – je Feld
    einmal; ein neuer Hinweis desselben Felds geht vor. Ihr Text bleibt in der Sprache von cart/add. Alle übrigen
    Hinweise werden bei jeder Berechnung ersetzt.
  - Friert mit dem Payload in der Bestellposition ein (Stand der letzten Warenkorbberechnung vor der Bestellung); der
    Schnappschuss `ld_mensura_order_line_item` bleibt unverändert.
  - Leser (Partnerportal, Opus, Proba) nehmen Mensura-Hinweise vorrangig vor eigenen Ableitungen, auch für dasselbe Feld.
  - Beispiel: `docs/contract/fixtures/payload/hints.example.json`.
  - **Umgesetzt (Kern, 07.12.2026, Merge kern/payload-hints cf4638d):** `Service/Cart/LineItemFactory`, Test
    `PayloadHintsTest`. Shop-Test SW10100 (Gast): ohne Hinweis `[]`; ungültiges repeatOf → `repeat.dropped` (reason
    foreign); 5-5-partiell → `option.replaced` (taken 4-0); beide bleiben nach erneutem GET checkout/cart erhalten.
- **Freie Eingabe – `options[].input` (Vertrag 08.12.2026, M31-1 Punkt 3):** Hat der gewählte Wert eine freie
  Eingabe (z. B. Folienplott „Sonderfarbe“), trägt der Eintrag in `options[]` zusätzlich `input` mit dem geprüften Text
  des Kunden, z. B. `"input": "751-031"`. Fehlt das Feld, gab es keine Eingabe. Nur Ergänzung, kein `schema`-Bruch;
  der Text ist Kundenangabe (für Produktion und Prüfung), nie Preis. Friert mit der Bestellung ein.
- **Produktionszeit – `productionDays` (Vertrag 16.12.2026, Wunsch von Ordo für A7 / `ldd-urgency-chip`):** Pflichtschlüssel
  im Payload `ldMensura` jeder Mensura-Position, neuer Schlüssel ohne Erhöhung von `schema`. Typ number in Arbeitstagen (AT),
  damit später auch halbe Tage gehen (z. B. `0.5`); heute ganze Zahlen. Wert = `deliveryDays` des gebuchten Werts der
  Lieferzeit-Gruppe (Typ `delivery`, technischer Name steht in `delivery`), z. B. `"delivery": "at-5", "productionDays": 5`.
  Ohne Lieferzeit-Gruppe oder ohne Tage am Wert `null`. Wird bei jeder Warenkorbberechnung neu gesetzt und friert mit der
  Bestellung ein; dasselbe Feld steht im Schnappschuss (Abschnitt 2). Leser rechnen Restzeit und Termin selbst (Ordo mit
  `ordo.work_calendar`); ältere Positionen ohne Schlüssel behandeln Leser wie `null`. Keine Preise.
  Beispiel: `docs/contract/fixtures/payload/hints.example.json`.
- `ldDeliveryDate` setzt Mensura, wenn die Kalkulation eine Lieferzeit-Gruppe hat (Wert mit Werktagen; Annahmeschluss
  und Arbeitstage-Kalender beachtet). Der `DeliveryDateResolver` des LieferLotse übernimmt den Termin dann in die
  Lieferantenbestellung („Quelle Termin: lineItem.payload.ldDeliveryDate“). Ohne Lieferzeit-Gruppe fällt der LieferLotse
  auf das Shopware-Versanddatum zurück – jede Kalkulation sollte deshalb eine Lieferzeit-Gruppe haben (Comdatek-Demo:
  Standard 5 AT, Express 3 AT). **Offen (Abstimmung mit Vectura):** Vectura plant, aus Fertigstellung + Laufzeit den
  Zustelltermin zu rechnen (sw6-vectura `docs/UMSETZUNG.md`). Bis dahin ist `ldDeliveryDate` der Liefertermin beim Kunden;
  wer ihn künftig verantwortet, wird mit Vectura festgelegt.
- **Positionen, die mit Mensura berechnet wurden, gehen nur zusammen mit ihrer Konfiguration an einen Lieferanten.**

## 2. Rechenweg-Schnappschuss (intern)

Tabelle `ld_mensura_order_line_item`, 1:1 zur Bestellposition, als Extension `orderLineItem.extensions.ldMensura`:
Konfiguration, kompletter Rechenweg, **EK gesamt, VK gesamt**, vorgeschlagener Lieferant, Schema-Version.
Die Felder sind nicht `ApiAware`, sind also **nur über die Admin-API** erreichbar und nie in der Store-API.
Einkaufspreise erscheinen damit nie im Kundenkonto. Der geplante Logistikanteil (KONZEPT 3d) steht nicht hier, sondern in
der eigenen Tabelle `ld_mensura_order_line_item_logistics` mit eigenem Recht (Abschnitt 7.1). Spätere Plugins für Rechnung und Buchhaltung lesen
EK/VK und Deckungsbeitrag von hier. Preisänderungen in den Stammdaten ändern bestehende Bestellungen nicht.

Umgesetzt in v0.4.0 (`Service/Cart/OrderSnapshotSubscriber`): Beim Umwandeln des Warenkorbs in die Bestellung
(`CartConvertedEvent`) rechnet die Engine jede konfigurierte Position ein letztes Mal und speichert den Schnappschuss
zusammen mit der Bestellung. Seit 29.11.2026 (Modul Teilung) enthält er `panelization` (`required`, `mode`, `review` bei
individueller Teilung, Plan mit Rohformat, Richtung, Teilen in mm) für Produktion, Lieferant, Proba und Ordo; die Angaben des
Kunden stehen in `configuration.panelization`. Seit 05.12.2026 (I8) steht dort auch `holes` (null ohne Bohrungen). Seit 16.12.2026 steht dort auch `productionDays` (AT, number, null ohne Lieferzeit-Gruppe; wie im Payload, Abschnitt 1). Seit 20.12.2026 (A3) hat `breakdown.sale` zusätzlich die Zeilen `orderFlat` (Pauschalen je Position, kommen nach dem Mindestpreis dazu) und `minimumSource` (`customerGroup` bzw. `base`), siehe docs/contract/README.md „Mindestpreis ohne Pauschalen“. `breakdown` enthält `sale` und `purchase` (Rechenweg Zeile für Zeile), `contributionMargin`,
`orderedNetTotal` (vom Kunden bestätigter Positionspreis netto, zum Abgleich) und `calculatedAt`. Shopware selbst friert
an der Bestellposition Preis, Menge, Bezeichnung und Payload `ldMensura` (Namen von Material und Optionen) ein. Im Shop
geprüft: Preisänderung am Material nach der Bestellung ändert weder Bestellposition noch Schnappschuss.

## 3. Lieferant und Lieferantencodes

- **Lieferantenvorschlag:** Kalkulation und Material haben ein optionales `supplierId`, also eine Lieferanten-ID
  aus dem LieferLotse, ohne Fremdschlüssel. So kann z. B. Acryl von einem anderen Lieferanten kommen als Aluverbund,
  obwohl beides ein Shopware-Produkt ist. Mensura legt den Vorschlag im Schnappschuss ab
  (Material vor Kalkulation). **Entscheiden** tut die Auftragsverteilung; ohne Vorschlag gilt die
  Produktzuordnung des LieferLotse.
- **Lieferantencodes:** Kalkulation, Material und Optionswert haben `supplierCodes`
  (`[{ "supplierId": "…", "code": "124" }]`). Daraus setzt Mensura die Lieferanten-Artikelnummer der Position
  zusammen, z. B. Comdatek `124-29.1-57-3-134` (Produkt-Material.Optionen). Das Muster je Lieferant wird später an der Kalkulation
  gepflegt. Umgesetzt (`CalculationResult::supplierProductNumbers()`): Kalkulationscode, dann Materialcode, dann die
  Codes der gewählten Werte in Gruppenreihenfolge (inkl. Lieferzeit), mit „-“ verbunden; nur für Lieferanten mit
  Kalkulationscode. Der Schnappschuss speichert die Nummer des vorgeschlagenen Lieferanten (`supplierProductNumber`)
  und alle Nummern je Lieferant (`breakdown.supplierProductNumbers`).
- **Aus dem LieferLotse gelesen (ab 02.12.2026, `Service/Integration/MaterialSuppliers`):** Ist der LieferLotse
  installiert, kommen Lieferant und Code des **Materials** aus seiner Materialzuordnung (`ld_supplier_material`, gepflegt
  im Reiter „Lieferant“ der Materialseite bzw. „Materialien“ am Lieferanten). Gelesen wird nur über den öffentlichen
  Dienst `Lohndruckerei\LieferLotse\Service\Resolver\MaterialSupplierProvider::forMaterials()` (eingebunden mit
  `on-invalid="null"`, einfache Arrays, keine LieferLotse-Klassen in Mensura). Regeln:

  | Angabe | Reihenfolge |
  |---|---|
  | Lieferantenvorschlag | Standard-Lieferant des Materials im LieferLotse → eigenes Feld `supplierId` des Materials → `supplierId` der Kalkulation |
  | Materialcode je Lieferant | Code der Zuordnung im LieferLotse → eigener Code in `supplierCodes` des Materials für diesen Lieferanten |
  | Codes von Kalkulation und Optionswerten | nur die eigenen Felder (der LieferLotse kennt nur Materialien) |

  Ohne LieferLotse, ohne gepflegten Standard oder wenn er nicht lesbar ist, gelten die eigenen Felder unverändert
  (Rückfall). Zugeordnet wird beim Laden des Katalogs (`CatalogLoader`); Preis-Engine und Schnappschuss bleiben gleich.
  Gelesen wird bei jeder Berechnung frisch (kein Zwischenspeicher). Der Schnappschuss nennt die Herkunft des Vorschlags in
  `breakdown.supplierSource` (`lieferlotse` | `mensura` | null), die Artikelnummern enthalten den Materialcode aus dem
  LieferLotse.

## 4. Andocken an den LieferLotse

Mensura abonniert `SupplierOrderBuiltEvent` (`Service/Integration/SupplierOrderSubscriber`, nur über den Klassennamen –
ohne LieferLotse wird das Ereignis nie ausgelöst) und ergänzt je Position aus dem Bestell-Schnappschuss:

| Feld der Lieferantenposition | Inhalt |
|---|---|
| `options[]` (lesbare Zeilen) | „Material: Aluverbund 3 mm [29]“, „Format: 1.000 × 500 mm“, „Auflage: 2 Motiv(e) × 5 Stk = 10 Stk“, „Farbigkeit: 4/4 beidseitig bedruckt“, „Produktion & Lieferung: Express“, „Referenz des Kunden: …“ – in der **Korrespondenzsprache des Lieferanten** (sonst Sprache der Bestellung), Reihenfolge wie im Konfigurator, Lieferantencode in eckigen Klammern. Diese Zeilen gibt die E-Mail-Vorlage `ld_supplier_order` aus. |
| `supplierProductNumber` | aus den Lieferantencodes zusammengesetzt, falls vorhanden; sonst bleibt die Zuordnung aus dem LieferLotse |
| Materialcode `[…]` in `options[]`/`labels.materialSupplierCode` | Code der Materialzuordnung im LieferLotse für genau diesen Lieferanten, sonst der eigene Code (Abschnitt 3) |
| **`attributes`** | `{ "mensura": <normalisierte Konfiguration ohne Preise> + "labels": { material, materialSupplierCode, format, quantity, options[{group, name, value, valueName, supplierCode}] } }` für XML/JSON/CSV (CSV z. B. `attr.mensura.format.width`) |

Umgesetzt (18.11.2026, Testbestellung 10006 geprüft). Gelesen wird nur die Live-Version der Bestellposition.

**Nötige Erweiterung im LieferLotse** (kleiner, eigener Schritt dort): `SupplierOrderItem` bekommt ein
neutrales Feld `attributes` (Schlüssel/Wert, verschachtelt erlaubt), `toArray()` gibt es aus, und
die XML-, JSON- und CSV-Formatter schreiben es mit (CSV: flach, z. B. `attr.format.width`). Preise kommen dort
weiterhin nicht hinein. Bis dahin reicht der Text in `options[]`, und E-Mail-Bestellungen funktionieren schon so.

Die Lieferanschrift des Kunden (`shippingAddress`) und der Liefertermin stehen bereits in jeder
Lieferantenbestellung. Damit kann der Lieferant fertigen und direkt an den Kunden versenden.

## 5. Für künftige Plugins

| Plugin (künftig) | nutzt |
|---|---|
| Auftragsverteilung | Lieferantenvorschlag aus `ld_mensura_order_line_item.supplierId`, ruft LieferLotse `build()` und `send()` |
| Druckdaten-Freigabe (LdProba) | Position-ID als Schlüssel; Mensura reserviert `ldMensura.artwork` im Payload (Upload im Konfigurator über die Storefront-Erweiterungspunkte, Abschnitt 8) |
| Auftragsstatus / Versandmitteilung | Flow-Events des LieferLotse (`lieferlotse.supplier_order.sent/failed/shipping_confirmed`) |
| Rechnung, Buchhaltung | VK aus der Bestellung; EK und Deckungsbeitrag aus `ld_mensura_order_line_item` |
| Vectura (Versand, geplant) | Logistikanteil und Produktionszeit-Aufschlag je Position aus `ld_mensura_order_line_item_logistics`; liefert Vorschläge für den Logistikanteil (siehe Abschnitt 7) |
| Produktberater | Merkmale, Anwendungsfälle, Zubehörregeln, Presets, Store-API `catalog` (siehe Abschnitt 6) |

Mensura stellt dafür bereit:
- ✅ (v0.4.0) Store-API `POST /store-api/ld-mensura/calculate`: Live-Preis für das Frontend; `CalculationResult::toSnapshot()`
  liefert den Rechenweg mit EK/VK und Deckungsbeitrag für `ld_mensura_order_line_item` (geschrieben wird er mit dem Warenkorb)
- (mit Warenkorb/Bestellung, Schritt 6) `ConfigurationReader::fromLineItem()`: liest die Konfiguration einer Bestellposition
  typisiert, unabhängig von der Schema-Version
- (mit Warenkorb/Bestellung, Schritt 6) `MensuraPriceCalculatedEvent`: nach jeder Berechnung; andere Plugins können Zu- und
  Abschläge ergänzen, z. B. Kundenrabatte
- ✅ (Vertrag 05.12.2026, R18-2 a) `VocabularyProvider`: Vokabular für Opus u. a., siehe 5.1

### 5.1 Vokabular-Dienst `VocabularyProvider` (für Opus, Vertrag 05.12.2026)

Öffentlicher, nur lesender PHP-Dienst mit der Service-ID
`Lohndruckerei\Mensura\Service\Integration\VocabularyProvider`. Andere Plugins lesen Mensuras Tabellen nicht mehr
direkt, sondern binden den Dienst lose ein – fehlt Mensura, kommt `null`, und der Aufrufer arbeitet ohne Vokabular:

```xml
<argument type="service" id="Lohndruckerei\Mensura\Service\Integration\VocabularyProvider" on-invalid="null"/>
```

Im Konstruktor als `?object` (oder ohne Typ) annehmen und per `method_exists()` prüfen, damit keine Mensura-Klasse
geladen werden muss.

| Methode | Eingabe | Sprache |
|---|---|---|
| `forLocale(string $locale)` | Locale-Code, z. B. `de-DE`, `en-GB` | erste Sprache mit diesem Locale; unbekannt → Systemsprache |
| `forLanguage(string $languageId)` | Sprach-ID hex (z. B. `$context->getLanguageId()`) | ungültig → Systemsprache |

Antwort (beide Methoden, einfache Arrays):

```php
[
    'schema' => 1,
    'calculations' => ['acryl' => 'Acrylglasplatten', …],          // technical_name => Name
    'materials' => ['alu-3mm' => 'Aluminium composite 3 mm', …],   // technical_name => Name
    'optionGroups' => [
        'laminat' => ['label' => 'Laminat', 'values' => ['3j-laminat-matt' => '3J Laminat matt', …]],
        …
    ],
]
```

Regeln:
- Schlüssel ist immer der `technical_name` (Optionswerte innerhalb ihrer Gruppe); keine IDs, keine Preise, keine
  Fremdschlüssel.
- Nur **aktive** Kalkulationen und Materialien. Optionsgruppen und -werte haben kein Aktiv-Feld und kommen immer;
  Gruppen ohne Werte erscheinen mit `values: []`.
- Name: gewünschte Sprache → Systemsprache → technischer Name (nie leer). Kalkulationen sind nicht übersetzt
  (ein Name für alle Sprachen).
- Reihenfolge: Kalkulationen nach technischem Namen, Materialien, Gruppen und Werte nach Position, dann technischem
  Namen. Bei doppeltem technischem Namen gilt der erste.
- `schema` steigt nur bei einem Bruch; neue Schlüssel kommen ohne Erhöhung dazu.

## 6. Produktberater (künftiges eigenes Plugin)

Vorbild: pepeprint.de → „Produktberater“. Es gibt 9 Fragen, die je nach vorheriger Antwort verzweigen (Küche, Bad, Wohnzimmer).
Jede Antwort gewichtet **Kriterien** wie wasserfest, UV-fest, rückstandslos entfernbar, hitzebeständig, günstig,
einfache Montage oder untergrundtolerant. Materialien haben je Kriterium einen Wert, empfohlen wird das Material mit der höchsten
gewichteten Summe. Einzelne Antworten **erzwingen** ein Material (Gaskochfeld → Glas) oder geben einen **Hinweis** für
den nächsten Schritt (Außenbereich → UV-geschützte Veredelung). Dazu gibt es eine Vergleichstabelle der Materialien, und
„Auswahl übernehmen“ springt in den Konfigurator mit vorgewähltem Material.

**Aufgabenteilung:** Der Berater besitzt Fragen, Verzweigung, Gewichte, Bewertung und Oberfläche (inkl. Video-Erklärungen).
**Mensura liefert die Fachdaten und nimmt das Ergebnis entgegen.** Die Merkmale werden so oder so gebraucht, für Badges,
Vergleichstabellen und Infotexte im Konfigurator. Deshalb stehen sie in Mensura und nicht im Berater.

| Baustein in Mensura | Zweck für den Berater | geplant |
|---|---|---|
| **Merkmal-Katalog** `ld_mensura_feature` (+ Übersetzung): Schlüssel, Art (`bool`, `level` 0–5, `number` + Einheit, `enum`/`multi`), Gruppe (Haltbarkeit, Umgebung, Montage, Pflege, Nachhaltigkeit), Bezeichnung, Hilfetext, Icon | gemeinsame Sprache der Kriterien: `haltbarkeit_jahre`, `einsatz` (innen/außen), `uv`, `wasserfest`, `kratzfest`, `hitzebestaendig_c`, `rueckstandslos_entfernbar`, `brandschutz` (B1), `pvc_frei`, `selbst_zuschneidbar` … | ✅ v0.4.0 (Tabelle; `material.properties` bleibt vorerst bestehen) |
| **Merkmalswerte** `ld_mensura_feature_value`: Merkmal × Material / Optionswert / Produktprofil, Wert als JSON `{"value": …}` | Material- und Optionsbewertung, z. B. Laminat Anti-Graffiti: kratzfest 4, Glaslaminat: Optik 5 | ✅ v0.4.0 |
| **Anwendungsfälle** `ld_mensura_use_case` (+ Übersetzung, `ld_mensura_use_case_assignment`): Schild innen/außen, Fahrzeugbeschriftung, Schaufenster, Fußboden, Fassade, Rückwand Küche/Bad, Messe …; Zuordnung zu Produktprofilen und Materialien mit Eignung (0–5) und optionaler Vorbelegung (`preset`) | Einstieg „Wofür brauchst du es?“, Filter, Empfehlungen | ✅ v0.4.0 |
| **Zubehörregeln** `ld_mensura_accessory_rule` (+ Übersetzung `name`, `reason`): Auslöser (`triggerType` material, option_value, use_case oder feature + `featureCondition`) → Shopware-Produkt (Abstandshalter, Klebeband, Spanngummis, Montagekleber, Profile) mit **Mengenregel** (`fixed`, `per_piece`, `per_hole`, `per_perimeter`, `per_area` × `quantityFactor`), Begründungstext, `recommended` oder `required` | Zubehörempfehlung im Berater **und** im Konfigurator/Warenkorb (z. B. 4 Bohrungen × 10 Stk = 40 Abstandshalter) | ✅ v0.4.0 (Tabelle; Auswertung mit Warenkorb/Store-API `catalog`) |
| **Konfigurations-Vorlage (Preset)**: gleiches Schema wie Payload `ldMensura` (Produkt/Profil, Material, Format, Menge, Optionen), optional Felder als „gesperrt“ markiert; als URL-Parameter `?mensura=…` oder kurze ID | „Auswahl übernehmen“ → Konfigurator vorbelegt; ungültige Teile werden mit Hinweis korrigiert (gleiche Regeln wie beim Materialwechsel, KONZEPT 3.7) | mit dem Konfigurator (Schritt 6) |
| **Store-API** (ohne EK) | `GET /store-api/ld-mensura/catalog` (Profile, Materialien, Optionswerte mit Merkmalen, Anwendungsfällen, Bildern, „ab“-Preisen), `POST /store-api/ld-mensura/preset/validate` (Vorlage prüfen → gültige Konfiguration + Hinweise), `POST /store-api/ld-mensura/calculate` (Preis für Vergleichslisten) | mit Schritt 5/6 |
| **Events** | `MensuraCatalogLoadedEvent` (Berater ergänzt Daten), `MensuraPresetAppliedEvent` (Statistik: welche Empfehlung wurde übernommen), Zubehör als eigene Warenkorbpositionen mit Verweis auf die Mensura-Position (`payload.ldMensuraParent`) | mit Schritt 6 |

Erklärtexte („Was ist der Unterschied zwischen Laminat matt, glänzend und Anti-Graffiti?“) liegen als übersetzte
Beschreibungen an Optionswerten bzw. Merkmalen und werden in Konfigurator, Vergleichstabelle und Berater gemeinsam genutzt.
Gepflegt wird also nur an einer Stelle.

## 7. Vectura (Versand): Logistikanteil – geplant, Stand 07.11.2026

Fachliche Grundlage: `sw6-vectura/docs/LOGISTIKPAUSCHALE.md` Abschnitt 5, Konzept in Mensura: [KONZEPT.md](KONZEPT.md) 3d.
Vectura sammelt die tatsächlichen Versand- und Servicekosten der Lieferanten. Mensura rechnet einen **für den Kunden
unsichtbaren Logistikanteil** in den VK ein. Beide laufen ohne den anderen.

**Gemeinsame Sprache ohne Fremdschlüssel:**

| Begriff | Mensura | Vectura |
|---|---|---|
| Material | `ld_mensura_material.technicalName` (im Payload `ldMensura.material.key`) | `materialKey` |
| Materialgruppe | `ld_mensura_calculation.technicalName` | `calculationKey` |
| Produktionszeit | `technicalName` des Optionswerts einer Gruppe vom Typ `delivery` (Payload `ldMensura.delivery`) | `deliveryKey` |
| Versandklasse | Payload `ldMensura.shippingClass` (Abschnitt 1) | Format-Staffel und Überlänge nur bei `plate`; ohne Wert eigene Listen als Rückfall |
| Kostenart | `cost_type` der Logistikregel | Kostenart der Ist-Kosten: `base`, `quantity`, `bulky`, `express`, `multi_source`, `other` |
| Längenbereich | Rampe `rampFrom`/`rampTo` (mm, längste Seite) | Längenbereich der Auswertung (`lengthFrom`/`lengthTo`) |

Ein umbenannter Schlüssel trennt die Verbindung. Die Administration warnt deshalb beim Ändern eines `technicalName`,
wenn Logistikregeln daran hängen. Vectura meldet Vorschläge mit unbekanntem Schlüssel als „nicht zugeordnet“.

### 7.1 Mensura → Vectura: Erlösseite je Position

Tabelle `ld_mensura_order_line_item_logistics` (1:1 zur Bestellposition, Extension
`orderLineItem.extensions.ldMensuraLogistics`, nur Admin-API und DAL, nie Store-API). Geschrieben wird sie zusammen mit dem
Rechenweg-Schnappschuss beim Umwandeln des Warenkorbs:

```json
{
  "schemaVersion": 1,
  "logisticsSale": 19.85,
  "productionTimeSale": 0.0,
  "sharePercent": 12.4,
  "goodsContributionMargin": 21.30,
  "lines": [
    { "ruleId": "…", "costType": "base",  "form": "per_sqm", "value": 1.60,  "materialKey": "hartschaum-5mm",
      "longestSide": 1500, "fRamp": 1.0, "fThreshold": 1.0, "amount": 2.40, "minimumApplied": false },
    { "ruleId": "…", "costType": "bulky", "form": "per_sqm", "value": 11.63, "materialKey": "hartschaum-5mm",
      "rampFrom": 1000, "rampTo": 1400, "longestSide": 1500, "fRamp": 1.0, "fThreshold": 1.0, "amount": 17.45 }
  ]
}
```

Umgesetzt (Schritt 5): Zeilen tragen statt IDs die Schlüssel `calculationKey`, `materialKey` und `deliveryKey` (bzw.
`optionKey` bei anderen Optionen). `productionTimeSale` = Preis mit gewählter − mit Standard-Lieferzeit, beide ohne Logistik.
`goodsContributionMargin` ist ohne `ld_mensura.purchase` null (EK-Schutz).
Beträge netto im Endpreis der Position (nach Mindestpreis-Anteil und Kundengruppen-Aufschlag). Vectura liest die Tabelle
per DAL über den Entity-Namen, wenn Mensura installiert ist. Ohne Mensura fehlt die Erlösseite, und Vectura zeigt nur die
Kosten. Felder werden nur ergänzt. Bei einem Bruch steigt `schemaVersion`.

### 7.2 Vectura → Mensura: Vorschläge

Mensura ruft `GET /api/_action/ld-vectura/logistics/suggestions?from=YYYY-MM-DD&to=YYYY-MM-DD` auf (Admin-API, Token des
angemeldeten Benutzers):

- **Nur wenn Vectura installiert ist.** Die Administration prüft das über die geladenen Bundles
  (`Shopware.Context.app.config.bundles` enthält `LdVectura`). Fehlt Vectura, erscheint die Vorschlagskarte nicht, und
  der Logistikanteil wird von Hand gepflegt. Antwortet die Route mit 404, gilt das ebenso.
- **Rechte:** Mensura zeigt die Karte nur mit `ld_mensura.logistics`. Die Route prüft Vectura selbst. Bei 403 zeigt die
  Karte „Keine Berechtigung für Vectura-Vorschläge“, alles andere bleibt bedienbar.
- **Ohne Filter auf ein Ziel:** Mensura holt alle Vorschläge des Zeitraums (Standard: rollierend 3 Monate, offene Frage in
  LOGISTIKPAUSCHALE 7.3) und ordnet sie über die Schlüssel der aktuellen Kalkulation, des Materials bzw. Optionswerts zu.

Erwartetes Antwortformat (Vorschlag von Mensura, wird mit der Vectura-Entwicklung abgestimmt):

```json
{
  "apiVersion": 1,
  "period": { "from": "2026-08-01", "to": "2026-10-31" },
  "generatedAt": "2026-11-07T08:00:00+01:00",
  "targetMargin": 25,
  "suggestions": [
    {
      "id": "hartschaum-bulky-1200-2449",
      "cause": {
        "materialKeys": ["hartschaum-5mm", "hartschaum-10mm"],
        "calculationKey": null,
        "deliveryKey": null,
        "lengthFrom": 1200, "lengthTo": 2449,
        "thresholdBasis": null, "thresholdFrom": null
      },
      "costType": "bulky",
      "costs": 1011.00,
      "revenue": 1090.00,
      "coverage": 1.08,
      "targetCoverage": 1.25,
      "cases": 27,
      "proposal": {
        "form": "per_sqm", "value": 11.63,
        "rampFrom": 1000, "rampTo": 1400,
        "thresholdBasis": null, "thresholdFrom": null, "thresholdTo": null,
        "minimumAmount": null, "minimumScope": null
      },
      "current": { "form": "per_sqm", "value": 0.0 },
      "stable": true,
      "warnings": ["few_cases", "step_limit_exceeded"]
    }
  ]
}
```

- `stable` = Korridor zwei Zeiträume hintereinander verlassen (Hysterese, LOGISTIKPAUSCHALE 3.4 Nr. 6). Das prüft Vectura.
  Mensura zeigt nicht stabile Vorschläge nur zur Information, ohne „Übernehmen“.
- `warnings` (feste Codes): `few_cases` (unter 10 Aufträge), `step_limit_exceeded` (mehr als ±1 €/m² bzw. ±2 Prozentpunkte),
  `outliers_capped` (Kosten über dem 95. Perzentil gekappt), `unmapped_key` (Schlüssel in Mensura unbekannt).
  Mensura prüft die Schrittgrenze zusätzlich selbst gegen die gültige Regel.
- **Revenue** zählt nur den Logistikanteil (getrennte Rechnung). Versandpauschale, Verpackungszuschlag und
  Produktionszeit-Aufschlag zählen nicht.
- **Übernehmen** legt in Mensura eine **neue** Regel `ld_mensura_logistics_rule` an (gültig-ab wählbar, Standard nächster
  Montag), mit `source = vectura` und `sourceReference` (`suggestionId`, Zeitraum, `coverage`, `targetCoverage`, `cases`,
  Benutzer, Zeitpunkt). Die bisherige Regel bleibt als Verlauf erhalten. Bei mehreren `materialKeys` legt Mensura je Material
  eine Regel an, oder eine Regel an der Kalkulation, wenn alle Materialien der Kalkulation betroffen sind (Auswahl im Dialog).
  Vectura bekommt keinen Rückruf. Die Wirkung sieht es an den folgenden Schnappschüssen.

Umgesetzt in Mensura (Schritt 8): Beispielantwort `src/Resources/app/administration/src/module/ld-mensura/service/
vectura-suggestions.example.json` (passend zu den Demo-Daten) – Vectura kann sie als Sollformat nehmen. Zuordnung:
Material über `cause.materialKeys`, Kalkulation über `cause.calculationKey` (nur ohne Materialliste), Optionswert über
`cause.deliveryKey` bzw. `cause.optionKey`. Zeitraum standardmäßig rollierend 3 Monate (`from`/`to` als Query).

Mensura schreibt nie in Vectura-Tabellen und Vectura nie in Mensura-Tabellen.

## 8. Storefront-Erweiterungspunkte (Konfigurator im Shop)

Andere Plugins (zuerst LdProba: Druckdaten-Upload) docken im Shop an den Konfigurator an, ohne dessen Dateien zu ändern.
Ohne ein solches Plugin bleibt alles beim Alten: Der Block ist leer, und auf das Ereignis hört niemand.

| Punkt | Wo | Inhalt |
|---|---|---|
| Twig-Block `ld_mensura_configurator_artwork` | `views/storefront/component/ld-mensura/configurator.html.twig`, innerhalb von `ld_mensura_configurator`, **nach** `<div id="lm-configurator">` | leer; ein Plugin füllt ihn per `{% sw_extends %}` + `{% block ld_mensura_configurator_artwork %}`. Nicht im Host-Element, weil das JS dessen Inhalt per `innerHTML` ersetzt. Variablen wie `product` und `lmOptions` sind verfügbar. |
| DOM-Ereignis `ldMensura:configurationChange` | am Host-Element `#lm-configurator`, `bubbles: true` (also auch an `document` hörbar) | `detail = { productId, configuration, holes }`; `configuration` hat denselben Body wie `/ld-mensura/calculate` bzw. `/ld-mensura/cart/add` (`configuration.schema.json`). `configuration.calculationId` (seit 20.12.2026, PT-1) = id der Kalkulation, nach der gerechnet wurde; vom Server gesetzt, steht genauso im Warenkorb-Payload `ldMensura.configuration` (Proba wählt damit das Prüfprofil). `holes` (seit 06.12.2026, für Proba 0.8.3 `target.holes`) = `holes` aus dem Ergebnis dieser Berechnung, gleich `ldMensura.holes` im Payload: `{pattern, perPiece, total, countSource, diameterMm, edgeMm, perMotif?}`, ohne Bohrung `null`. Damit kennt Proba bei festen Bohrbildern das Soll je Stück schon im Konfigurator. |
| DOM-Ereignis `ldMensura:cartAdded` | ebenda | `detail = { ok, cart, lineItemId, mode, replacedLineItemId? }` (ergänzt 25.12.2026, „Position ändern“). `lineItemId` = Position der Konfiguration (auch beim normalen Hinzufügen; `null` nur bei altem Server). `mode`: `add` (neue Position) oder `update` (Position ersetzt; `replacedLineItemId` = ersetzte Position, gleich `lineItemId`, solange die ID erhalten bleibt). Bei `update` hängt eine Datei schon an der Position: kein neues Anhängen, nur gegen das neue Format prüfen (`configuration` wie bei `configurationChange`, Payload `ldMensura.format`). Fällt die Änderung auf ein Hinzufügen zurück (Position war weg), kommt `mode: 'add'` mit neuer `lineItemId`. `detail.waitUntil(promise)`: ein Plugin darf vor dem Wechsel zum Warenkorb noch etwas erledigen (Proba: nur wenn der Kunde im Änderungsmodus eine andere Datei gewählt hat, dann PATCH); Mensura wartet höchstens 3 s. Danach öffnet Mensura bei `update` die Warenkorbseite, sonst wie bisher den Offcanvas-Warenkorb. |
| Symfony-Ereignis `ld_mensura.line_item.replaced` (seit 25.12.2026) | serverseitig, nach dem Ersetzen und Speichern des Warenkorbs (cart/add mit `replaceLineItemId`, Modus `update`) | Objekt `Lohndruckerei\Mensura\Event\LineItemReplacedEvent` mit `getLineItemId(): string` (Position nach dem Ersetzen), `getReplacedLineItemId(): string` und `getSalesChannelContext(): SalesChannelContext`. Andere Plugins hören nur auf den Namen (lose gekoppelt). Proba prüft dort die Datei der Position synchron gegen das neue Format. Nicht ausgelöst, wenn die Position fehlte (Modus `add`). |
| Änderungsmodus „Konfiguration ändern“ (seit 25.12.2026) | Link aus dem Warenkorb (nicht aus Bestellungen) mit Hash `&li=<lineItemId>` | Kalkulator zeigt „Sie ändern eine Position aus Ihrem Warenkorb“, Hauptknopf „Änderung übernehmen“ (cart/add mit `replaceLineItemId`), daneben „Als neue Position hinzufügen“ (ohne) und „Abbrechen“ (Warenkorbseite). `ldMensura:configurationChange`, `ldMensura:previewRequest` und `ldMensura:analysisRequest` tragen dann zusätzlich `editLineItemId`; ein Upload-Plugin zeigt die Datei dieser Position (Vorschau/Analyse mit `lineItemId = editLineItemId`), der Kunde lädt nicht neu hoch. Ohne Änderungsmodus fehlt das Feld. |
| DOM-Ereignis `ldProba:preview` (von Proba, Mensura hört zu) | an `document` | Vorschau der hochgeladenen Druckdatei statt der Skizze (Wunsch des Benutzers 04.12.2026). `detail = { uploadId, productId, lineItemId, page, pages, imageUrl, imageSource?, trimMm {width,height}, bleedMm {top,right,bottom,left}, mediaMm {width,height}, safetyMm }`. Mensura legt das Bild maßstäblich in den Endformat-Rahmen (Bild = `mediaMm`, Endformat um `bleedMm` eingerückt), Beschnitt, Bohrungen und Kontur bleiben als Overlay. `uploadId: null` = Datei entfernt → wieder Skizze. `imageUrl` ist nie die Originaldatei (außer bei JPG/PNG) und enthält keine Preise. Seite = Motiv. Quelle: sw6-proba FRONTEND.md F6. |
| DOM-Ereignis `ldProba:analysis` (von Proba, Mensura hört zu, geplant I8) | an `document` | Ergebnis der Dateiprüfung, u. a. `contours.hole.count` (Bohrungen je Stück). Mensura übernimmt die Zahl bei Bohrungen `contour` + `source: auto` als `configuration.holes.count` (Vertrag docs/contract/README.md „Bohrungen“). Mensura fragt mit `ldMensura:analysisRequest` `{ productId }` nach. Quelle: Vertrag Proba 0.8.1. |
| DOM-Ereignis `ldMensura:previewRequest` (von Mensura) | an `document`, nach dem Start des Konfigurators | `detail = { productId }`. Proba antwortet sofort mit dem letzten `ldProba:preview` dieses Produkts, damit ein spät geladener Konfigurator nichts verpasst. |
| DOM-Ereignis `ldProba:adoptFormat` (von Proba, Mensura hört zu; Vorschlag 20.12.2026, Branch `contract/format-aus-datei`) | an `document` | Kunde wählt in Probas Upload-Block „Endformat aus Datei übernehmen“. `detail = { productId, uploadId, widthMm, heightMm }` (Endformat der Datei **ohne** Beschnitt, 0,1 mm genau; Quelle: Proba `quick-check` Punkt `format.size` Feld `suggestion`). Mensura rundet kaufmännisch auf ganze mm (`configuration.format` ist integer), berechnet den Preis für dieses Format und zeigt ihn dem Kunden **vor** der Übernahme („Neues Format B × H mm, neuer Preis …, übernehmen?“). Bei Ja setzt Mensura Breite und Höhe und feuert wie gewohnt `ldMensura:configurationChange` (Proba prüft dann neu). Nur im Konfigurator; in der Warenkorb-Position ändert Mensura kein Format (Proba bietet dort nur „beibehalten / andere Datei“). |
| DOM-Ereignis `ldMensura:formatAdoptResult` (von Mensura; Vorschlag 20.12.2026) | an `document`, immer genau einmal je `ldProba:adoptFormat` dieses Produkts | `detail = { productId, uploadId, adopted, reason?, widthMm?, heightMm? }`. `adopted: true` mit den übernommenen ganzen mm (`widthMm`, `heightMm`). Bei `adopted: false` nennt `reason`: `declined` (Kunde lehnt ab), `fixedFormat` (Produkt hat nur Festformate, Format nicht frei wählbar), `outOfRange` (außerhalb Min/Max von Kalkulation, Material oder Profil; ist nur das gedrehte Maß erlaubt und dreht die Kalkulation selbst, gilt es als übernehmbar) oder `invalid` (kein Preis berechenbar). Proba gibt danach seine Knöpfe wieder frei. |

Wann `ldMensura:configurationChange` kommt: nach einer **fertigen** Berechnung (die Preisanfrage ist schon entprellt,
250 ms), nur wenn deren Ergebnis zur aktuellen Auswahl passt, und nur, wenn sich die Konfiguration seit der letzten
Meldung geändert hat (Vergleich über einen sortierten Schlüssel). Das erste Ergebnis nach dem Laden wird gemeldet;
erneut rechnen, Darstellung wechseln oder Neuzeichnen lösen nichts aus. Ein Ergebnis mit Fehlern (z. B. Format zu groß)
wird ebenfalls gemeldet; ob die Konfiguration bestellbar ist, entscheidet weiterhin `calculate`. Getestet in
`tests/Frontend/extension.test.mjs`.

```js
document.addEventListener('ldMensura:configurationChange', (e) => {
    const { productId, configuration } = e.detail; // z. B. Format für die Druckdaten-Prüfung
});
```

**Shopware-Preis am Produkt (seit 04.12.2026, KONZEPT 3g):** Bei Produkten mit aktivem Mensura-Profil ist `product.price`
nur der Listenpreis „ab“ (Startkonfiguration, Standard-Kundengruppe, für Sortieren und Preisfilter). Andere Plugins dürfen
ihn nicht als Verkaufspreis nehmen; der Preis einer Position steht im Payload `ldMensura` bzw. kommt aus `calculate`.

**Stabilitätsregel:** Payload `ldMensura` und Schnappschuss tragen `schema`. Felder werden nur ergänzt, nie
umbenannt. Bei einem Bruch wird `schema` erhöht, und der `ConfigurationReader` liest alte Versionen weiter.

## 9. Annahmeschluss und Arbeitstage (shopweiter Standard, Vertrag 04.12.2026)

Entscheidung des Benutzers (Gesamttest 04.12.2026): **ein** Annahmeschluss für den Shop, 11:30 Uhr, einstellbar.
Mensura führt den Standard. Die anderen Plugins lesen ihn nur, über `SystemConfigService`, ohne harte Abhängigkeit.
Ist Mensura nicht installiert, gilt bei ihnen ein eigener Standard mit denselben Werten.

| Schlüssel | Format | Beispiel | Standard ohne Mensura |
|---|---|---|---|
| `LdMensura.config.orderCutoff` | Text `HH:MM`, 24 h, Zeitzone des Shops | `"11:30"` | `"11:30"` |
| `LdMensura.config.workingDays` | Liste von ISO-Wochentagen als int, 1 = Montag … 7 = Sonntag | `[1, 2, 3, 4, 5]` | Mo–Fr |
| `LdMensura.config.holidays` | Text, ein Datum `YYYY-MM-DD` je Zeile; diese Tage sind keine Arbeitstage | `"2026-12-24\n2026-12-31"` | keine |

- **Bedeutung:** Bestellungen mit Druckdaten bis einschließlich `orderCutoff` an einem Arbeitstag zählen für diesen Tag,
  später eingehende ab dem nächsten Arbeitstag. Arbeitstag = Wochentag in `workingDays` und nicht in `holidays`.
  Feiertage gehören also nicht automatisch dazu; sie werden in `holidays` gepflegt.
- **Leser:** Partnerportal (Hinweis in der Übersicht; eigenes `productionCutoff` nur ohne Mensura), Vectura, Opus.
  Einstellbar im Admin unter Erweiterungen → Mensura → Produktions- und Lieferzeiten.
- **Abweichungen in Vectura:** Vectura darf je Versandquelle (`ld_vectura_source.cutoff`, z. B. Lieferant mit eigener
  Uhrzeit) und je Produktionsprofil einen eigenen Annahmeschluss führen. Ist das Feld dort leer, gilt `orderCutoff`;
  ist es gefüllt, gilt der Wert der Quelle bzw. des Profils. Den quellabhängigen Countdown im Frontend liefert dann Vectura.
- **Leseregeln:** Ungültige Uhrzeit oder leere Liste → eigener Standard (11:30, Mo–Fr). Unbekannte Wochentage ignorieren.
  Neue Schlüssel kommen nur dazu, bestehende ändern ihre Bedeutung nicht.
- **Mit Ordo (Ordo-Vertrag 1.29, 15.12.2026):** Die Tage pflegt Ordo zentral (Einrichtung → Kalender, Dienst `ordo.work_calendar`);
  Mensura selbst rechnet Lieferzeit und Datenschluss dann mit Ordo (Abschnitt 10). `workingDays` und `holidays` bleiben unverändert
  bestehen und gelten als Rückfall ohne Ordo; `orderCutoff` bleibt die Uhrzeit für alle.

## 10. Lesedienst Datenschluss (Vorschlag 15.12.2026, Branch `contract/datenschluss`)

Für den Kopf des Arbeitsplatzes (KONZEPT-STATIONEN §11.12: Datum, Uhrzeit, Countdown bis Datenschluss). Datenschluss =
Annahmeschluss aus Abschnitt 9: Bestellungen mit Druckdaten bis `orderCutoff` an einem Annahmetag zählen für diesen Tag.
Mensura rechnet den **nächsten** Datenschluss ab jetzt; die Leser (Admin-Design-Kopf, Ordo, Widgets) rechnen nichts selbst.
Nur ergänzend, an Abschnitt 9 ändert sich nichts.

**Admin-API** (jeder angemeldete Admin-Benutzer und jede Integration, kein eigenes Recht; enthält keine Preise):
`GET /api/_action/ld-mensura/data-cutoff` → HTTP 200, Schema `docs/contract/schema/data-cutoff.schema.json`.

```json
{
  "apiVersion": 1,
  "timezone": "Europe/Berlin",
  "now": "2026-12-15T10:12:05+01:00",
  "cutoff": "11:30",
  "deadline": "2026-12-15T11:30:59+01:00",
  "day": "today",
  "acceptsNow": true,
  "calendarSource": "mensura"
}
```

| Feld | Bedeutung |
|---|---|
| `now` | Serverzeit, mit der gerechnet wurde (ISO 8601 mit Versatz, Europe/Berlin). Der Kopf gleicht damit seine Uhr ab. |
| `cutoff` | Uhrzeit des Datenschlusses `HH:MM` (`orderCutoff`, sonst Standard 11:30) |
| `deadline` | nächster Datenschluss als Zeitpunkt: letzte Sekunde der Minute `cutoff` am nächsten Annahmetag (heute, wenn heute Annahmetag ist und `now` ≤ `deadline`). Countdown = `deadline` − `now`. |
| `day` | `today`, `tomorrow` (nächster Kalendertag) oder `later` (z. B. nach dem Wochenende), damit der Kopf „heute / morgen / Mo 11:30“ schreiben kann |
| `acceptsNow` | `true`, wenn `day = today` (Bestellungen von jetzt zählen noch für heute) |
| `calendarSource` | woher die Annahmetage kommen: `mensura` (Abschnitt 9: `workingDays` + `holidays`) oder `ordo` (zentraler Arbeitstage-Kalender, §11.13) |

**Im Shop (F3, Vertrag 20.12.2026):** calculate liefert dieselben Werte als `orderDeadline` `{timezone, now, cutoff,
deadline, day}` und je Lieferzeit `delivery[].closedDays` (Werktage ohne Produktion bis zum Liefertermin), siehe
docs/contract/README.md „Annahmeschluss mit Restzeit und Preisaufbau“. Konfigurator und Partnerportal nutzen damit
denselben Annahmeschluss.

**PHP-Dienst** für andere Plugins (lose, `on-invalid="null"`, nur diese öffentliche Methode, einfache Arrays):
Dienst `Lohndruckerei\Mensura\Service\Calendar\DataCutoff`, `next(?\DateTimeInterface $now = null): array` mit genau den
Feldern oben (ohne `apiVersion`).

**Kalenderquelle (§11.13, umgesetzt mit Ordo-Vertrag 1.29):** Ist Ordo installiert, liest Mensura dessen zentralen
Arbeitstage-Kalender (Dienst `ordo.work_calendar`, lose über `on-invalid="null"`, nur `isDay(Tag, Art)`): Annahmetage sind die Art
`orders` (frei durch `closed`, `no_orders`), `calendarSource` ist dann `ordo`. Antwortform und Felder bleiben gleich, die Uhrzeit
(`orderCutoff`) bleibt bei Mensura. Fehlt Ordo, gilt Abschnitt 9 (`calendarSource` = `mensura`); schlägt das Lesen eines Tages fehl,
antwortet für diesen Tag Abschnitt 9. Dieselbe Quelle nutzt die Lieferzeit (`DeliveryCalendar`): Annahme nach `orders`,
Produktionsbeginn und Werktage nach `production`.

**Leseregeln:** Ohne Mensura gibt es die Route nicht (404) bzw. den Dienst nicht (null): Der Kopf zeigt dann nur Datum und
Uhrzeit, keinen Countdown. Der Kopf darf die Antwort bis `deadline` zwischenspeichern und rechnet den Countdown lokal mit
dem Versatz zwischen `now` und seiner Uhr; nach `deadline` fragt er neu. Findet Mensura in 366 Tagen keinen Annahmetag
(falsch gepflegter Kalender), sind `deadline` und `day` null.

## 11. Lieferanten-Zuordnung beim Sortiment-Import (Vorschlag 15.12.2026, Branch `contract/lieferant-import`)

Benutzer-Entscheidung M-NA-1 (15.12.2026): Der Sortiment-Import (`mensura:import:xlsx`) legt den Standard-Lieferanten
eines Materials im LieferLotse an, damit Ordo Positionen an die eigene Produktion (INTERN) oder einen Lieferanten leiten
kann, ohne dass jemand die Zuordnung von Hand nachträgt. Nur ergänzend; Abschnitt 3 (Lesen) bleibt unverändert.

**Weg:** Mensura schreibt nie in `ld_supplier_*` und nutzt keine LieferLotse-Klassen. Es ruft nur den öffentlichen Dienst
des LieferLotse `Lohndruckerei\LieferLotse\Service\Resolver\MaterialSupplierAssigner::assign(array $rows, bool $dryRun = false): array`
auf (eingebunden mit `on-invalid="null"`, einfache Arrays, Vertrag im README des LieferLotse).

**Was Mensura meldet:** je bestätigter Materialzeile mit Lieferant genau eine Zeile, immer als Standard:

```json
{ "materialId": "0191c3…(32 Hex)", "supplierNumber": "COMDATEK", "code": "29.1", "isDefault": true }
```

| Feld | Herkunft im Artikel-Template (Blatt „Materialien“) |
|---|---|
| `materialId` | ID des Mensura-Materials (bei neuen Materialien die im selben Lauf angelegte ID) |
| `supplierNumber` | Spalte „Lieferant“ (LieferLotse-Nummer), sonst „Quelle“, in Großbuchstaben (`Comdatek` → `COMDATEK`, `INTERN`) |
| `code` | Spalte „Lieferantencode“, leer → `null` |
| `isDefault` | immer `true` (das Template kennt je Material einen Lieferanten) |

**Regeln, die der LieferLotse anwendet** (Zusage LieferLotse 15.12.2026): unbekannte Lieferantennummer → Status
`unknown_supplier`, nichts geschrieben; fehlende Zuordnung → angelegt (aktiv, Priorität 1, Standard nur, wenn das Material
noch keinen hat); vorhandene Zuordnung → Handpflege gewinnt, nur ein leerer Code wird ergänzt und ein Standard nur gesetzt,
wenn das Material noch keinen hat; Rückgabe je Zeile `status` (`created`, `updated`, `unchanged`, `unknown_supplier`,
`invalid`) und `note` (`null`, `code_differs`, `other_default`). Wiederholte Läufe legen nichts doppelt an.

**Wann Mensura aufruft:**
- Probelauf (ohne `--write`): mit `dryRun = true`; der Bericht zeigt, was im LieferLotse angelegt oder ergänzt würde.
- Mit `--write`: nach der eigenen Transaktion (auch wenn Mensura selbst nichts zu schreiben hatte), mit `dryRun = false`.
- Ohne LieferLotse (Dienst null) ändert sich nichts; der Bericht nennt das in einer Zeile.

**Warnungen statt Abbruch:** `unknown_supplier` (z. B. LINEA, solange es den Lieferanten im LieferLotse nicht gibt),
`invalid`, `code_differs` und `other_default` erscheinen als Warnung im Bericht. Wirft der Dienst eine Ausnahme, meldet
Mensura eine Warnung; der Mensura-Import ist dann bereits geschrieben und bleibt gültig, der Befehl endet trotzdem erfolgreich,
die Zuordnung kann mit einem zweiten Lauf nachgeholt werden.

## 12. Lesedienst Materialien (Vorschlag 22.12.2026, Branch `contract/lesedienst-material`, E-4c)

Andere Plugins lesen Mensura-Materialien **nur** über diesen Dienst, nie aus `ld_mensura_material` oder über die Entität
(Benutzer 22.12.2026, E-4 „Lesedienste statt fremder Tabellen“). Erster Leser: LieferLotse (Materialkarte am Lieferanten).
Nur ergänzend; Felder kommen hinzu, nie weg. Bei Bruch steigt `schema`.

**Admin-API:** `POST /api/_action/ld-mensura/read/materials`, Recht `ld_mensura_material:read` (Route-`_acl`, sonst 403).
Ohne Mensura gibt es die Route nicht (404); daran erkennt der Leser „Mensura fehlt“. Enthält keine Preise.

Anfrage (alle Felder optional):

```json
{ "ids": ["fcf091d655871bbd49018c8e51f351f1"], "term": "alu", "limit": 50 }
```

- `ids`: nur diese Materialien (Liste von UUIDs, sonst 400 `LD_MENSURA__INVALID_IDS`); unbekannte IDs fehlen in der Antwort.
- `term`: Teil von Name oder technischem Namen.
- `limit`: 1–500, Vorgabe 500. Ohne `ids` und `term` kommen alle Materialien (höchstens `limit`), sortiert nach Name.

Antwort HTTP 200, Schema `docs/contract/schema/read-materials.schema.json`:

```json
{
  "schema": 1,
  "materials": [
    { "id": "fcf091d655871bbd49018c8e51f351f1", "key": "alu-3mm", "name": "Aluverbund 3 mm", "active": true }
  ]
}
```

`name` ist übersetzt (Sprache des Kontexts, Header `sw-language-id`). Stabil ist `key` bzw. `id`; Namen können sich ändern
(z. B. F8 am 22.12.2026).

**Material einer Bestellposition:** Dafür braucht es keinen Dienst. Die ID steht im Payload der Position
(`order_line_item.payload.ldMensura.material.id`, Abschnitt 1). Leser nehmen sie dort, nicht aus `ld_mensura_order_line_item`.

## 13. Recht „Einrichtung ansehen“ `ld_mensura.setup_view` (22.12.2026, Branch `contract/einrichtung-ansehen`, F3)

Gemeinsames Muster aller Plugins (Benutzer 22.12.2026: Wer einen Arbeitsplatz hat, darf jede Einrichtung ansehen, ändern
nur mit Recht; Ordo-Vertrag 1.46 Abschnitt 5.29.2; DESIGN.md 7.46). Nur ergänzend.

- **Schlüssel:** `ld_mensura.setup_view` (Rollenverwaltung: „Kalkulation · Einrichtung ansehen (ohne Einkaufspreise)“).
  Enthält nur Leserechte auf Katalog, Produktprofile und Kundengruppen-Regeln, **keine** Einkaufspreise (die schützt weiter
  `ld_mensura.purchase` serverseitig) und keinen Logistikanteil. `ld_mensura.viewer` hängt davon ab; Rollen mit `viewer`
  bekommen den Schlüssel per Migration `Migration1794201600SetupViewPrivilege`.
- **Menüeintrag** „Kalkulation“ verlangt `ld_mensura.setup_view`. Die Routen der Einrichtung haben kein `meta.privilege`; ohne
  Recht zeigt die Seite nur die Hinweiszeile `ldd-view-note`, nie die Fehlerseite. Mit dem Recht: echte Daten, Knöpfe
  ausgegraut. Ändern weiter nur mit `editor`/`creator`/`deleter`/`customer_groups`/`profiles`.
- **Vergabe:** Ordo vergibt den Schlüssel an jede Rolle mit Arbeitsplatz; ohne Ordo setzt ihn der Einrichter von Hand.
  Es reicht, den Schlüssel zu setzen: Mensura ergänzt beim Speichern der Rolle (`acl_role.written`) die Leserechte dazu
  (`SetupViewPrivileges`, Migration `Migration1794201700SetupViewReadPrivileges` für bestehende Rollen).
- **Auch im eigenen Lebenszyklus (Ordo-Vertrag 1.50.3, 5.29.2 Punkt 7):** Bei Install, Update und Activate von LdMensura
  ergänzt `LdMensura::postInstall`/`postUpdate`/`activate` die Leserechte für alle Rollen mit dem Schlüssel, unabhängig von der
  `acl_role.written`-Kette. `SetupViewPrivileges::complete()` wirft nie: Fehler werden je Rolle abgefangen und geloggt, eine Rolle
  hält die anderen nicht auf, und weder der Plugin-Vorgang noch fremde Subscriber werden aufgehalten.
