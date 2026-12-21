# Vertrag Backend ↔ Frontend

Backend und Frontend von Mensura reden **nur** über die hier beschriebene Store-API und das Konfigurationsschema
miteinander. Solange beide Seiten diesen Vertrag erfüllen, können sie unabhängig voneinander entwickelt werden.
Die GitHub-Prüfung (`.github/workflows/ci.yml`) stellt das bei jedem Push sicher.

| Datei | Inhalt |
|---|---|
| `store-api.yaml` | OpenAPI-Beschreibung der Store-API-Routen (ohne Einkaufspreise) |
| `schema/configuration.schema.json` | Konfiguration einer Position, wie sie Frontend → Backend schickt und im Payload `ldMensura` landet |
| `schema/configurator.schema.json` | Antwort „Konfigurator-Daten eines Produkts“ (Materialien, Sets, Gruppen, Werte, Grenzen, Lieferzeiten) |
| `schema/calculation-result.schema.json` | Antwort der Preisberechnung (gültig?, Fehler, Hinweise, Preis, Lieferzeiten, normalisierte Konfiguration) |
| `schema/data-cutoff.schema.json` | Admin-API: nächster Datenschluss für den Arbeitsplatz-Kopf (INTEGRATION.md Abschnitt 10), nicht Teil der Store-API |
| `fixtures/` | Beispielfälle: Anfrage + **Sollergebnis**. Das Backend muss diese Ergebnisse liefern, das Frontend nutzt sie als Testdaten, solange das Backend noch fehlt |

## Storefront-Routen (Aufruf aus dem Shop)

Shopware 6.7 gibt den Kontext-Token nicht mehr in HTML/JS heraus (`context.token` in Twig wirft einen Fehler). Damit Preise
für die Kundengruppe der Sitzung gelten und „In den Warenkorb“ im Warenkorb der Sitzung landet, ruft der Konfigurator im
Shop Storefront-Routen auf. Sie laufen im Sitzungskontext und haben **dieselben Bodies und Antworten** wie die Store-API-Routen:

| Storefront-Route (relativ zur Storefront-URL inkl. Sprachpräfix) | entspricht Store-API |
|---|---|
| `GET /ld-mensura/configurator/{productId}` (`frontend.ld-mensura.configurator`) | `GET /store-api/ld-mensura/product/{productId}/configurator` |
| `POST /ld-mensura/calculate` (`frontend.ld-mensura.calculate`) | `POST /store-api/ld-mensura/calculate` |
| `POST /ld-mensura/cart/add` (`frontend.ld-mensura.cart.add`) | `POST /store-api/ld-mensura/cart/add` |

**Serverseitig auf der Produktseite (seit 04.12.2026, für SEO und ohne Vorab-Abruf):** Ein Subscriber auf
`ProductPageLoadedEvent` hängt `page.extensions.ldMensuraConfigurator` an – eine `ArrayStruct` mit **genau dem Body** von
`GET /ld-mensura/configurator/{productId}` (`configurator.schema.json`), im Sitzungskontext (Kundengruppenpreise, nie EK).
Nur bei aktivem Produktprofil; sonst fehlt die Erweiterung. Twig rendert daraus die lesbare Zusammenfassung und die
strukturierten Daten, das JS-Plugin darf die Daten inline übernehmen statt sie abzurufen. Fällt der Aufbau aus (Fehler im
Katalog), fehlt die Erweiterung und die Seite lädt trotzdem; das JS ruft dann wie bisher ab.

## Sets je Material (seit 04.12.2026)

Welche Gruppen ein Material zeigt, ergibt sich **je Material** – Materialien eines Produkts können zu verschiedenen
Kalkulationen mit verschiedenen Sets gehören (z. B. a01: Aluverbund mit Veredelung, Acryl ohne):

1. `materials[].calculation.optionSet` – Start-Set der Kalkulation dieses Materials (kann `null` sein),
2. dann `materials[].optionSet` – Set des Materials (ohne eigenes Set das der Kalkulation),
3. dazu die Folge-Sets der gewählten Werte (`values[].optionSet`).

`startSet` bleibt nur zur Kompatibilität: gesetzt, wenn alle Materialien dieselbe Kalkulation haben, sonst `null`.
Neue Clients nutzen es nicht. So rechnet auch die Engine: `activeGroups` der calculate-Antwort sind genau diese Gruppen
(ohne die Lieferzeit-Gruppe `type: delivery`, die über `deliveryValue` läuft).

## Vorauswahl (Wunsch des Benutzers, 08.11.2026)

Je Optionsgruppe lässt sich im Backend einstellen, ob ein Wert vorausgewählt wird – in der Kalkulation, im Produktprofil
überschreibbar (auch je Material). Standard ist „vorauswählen“ (bisheriges Verhalten).

- Ohne Vorauswahl fehlt die Gruppe in `defaults.options` (bzw. `materials[].defaults`); `groups[].preselect` ist `false`.
- `calculate` ohne Wert für eine solche **Pflichtgruppe**: `valid: false`, Fehler `option.choose` mit `field: options.<gruppe>`,
  **kein Preis** und keine Preismatrix, `cart/add` → 400. Freiwillige Gruppen (`required: false`) dürfen leer bleiben.
- Folge-Sets einer noch nicht gewählten Gruppe erscheinen erst nach der Wahl.
- Feste und ausgeblendete Gruppen (Profilregel `fixed`/`hidden`) haben immer ihren Wert.
- `materials[].defaults` („immer den günstigsten Fall vorauswählen“) – Auslegung bestätigt vom Benutzer am 08.11.2026:
  günstigster erlaubter Wert **ohne Abschläge** (z. B. „0/0 unbedruckt“ wird nie vorausgewählt), bei gleichem Aufpreis
  der Standardwert der Kalkulation, sonst die Reihenfolge.
- **Ausnahme Standardwert (seit 21.12.2026, G-2, Entscheidung des Benutzers):** Optionsgruppen mit dem Schalter
  „Standardwert vorwählen“ (`preselectStandard`, Backend) belegen in `materials[].defaults` den Standardwert vor
  (Profilregel → Standard der Kalkulation → Reihenfolge), auch wenn er einen Aufpreis hat. Gesetzt für die Gruppe
  `datencheck`: „Daten-Check“ ist vorgewählt, der Kunde wählt bei Bedarf ab. Form der Antwort unverändert, nur ergänzt.

## Teilung und Rohformate (Modul Teilung, 29.11.2026, docs/FOLIEN.md)

Materialien können **Rohformate** haben (Rolle: Breite, Länge frei; Platte: Breite × Länge). Passt das Endformat
(Netto = Rohmaß − nicht bedruckbarer Rand der gewählten Schnittart, beide Lagen) in keines, wird **geteilt** – sofern
das Material es erlaubt. Alles optional; Materialien ohne Rohformate verhalten sich wie bisher.

- `configurator`: `materials[].panelization {allowed, rawFormats[], overlap}`, `groups[].visibleWhen: "oversize"`,
  `values[].panelMode` (`auto` / `custom` / `individual`).
- `calculate` – Anfrage: `configuration.panelization {direction, panels, overlap, comment}` (nur bei Übergröße wirksam).
  Antwort: `panelization {required, allowed, mode, review, maxSize, plan}`; `plan.pieces` sind die Teile in mm (Ursprung
  oben links) für die Vorschau. Gruppen mit `visibleWhen: oversize` stehen nur bei Übergröße in `activeGroups`.
- Preis = Endformat (wie bisher) + Preisanteile des gewählten Teilungswerts (z. B. Pauschale je Position); Überlappung
  und Verschnitt werden nicht berechnet. Neuer Preisanteil `per_area_net` = € je m² tatsächliche Fläche (ohne
  Mindestfläche), z. B. Durchschneiden.
- Codes: `panelization.applied` (Hinweis mit Plan), `panelization.not_allowed` (Fehler, `fix` kürzere Seite),
  `panelization.too_few_panels` (Fehler, `fix` `panelization.panels`), `panelization.comment_required`,
  `panelization.impossible`; `delivery.below_recommended` (Hinweis: Produktionszeit unter der Empfehlung eines Werts,
  z. B. Laminat – keine Sperre).
- Beispielfälle: `folie-muster-*` (Musterprodukt „Weiße Folie mit Druck“, `FolieMusterCatalog`).

## Bohrungen (I8, Vertrag 05.12.2026)

Antworten des Benutzers aus Runde 12–14. Runde 14 (05.12.2026): I8-10 a) je Motiv genau (Bohrungen der Seite × Stück je
Motiv, aufaddiert), I8-11 a) kein Mindestbetrag, I8-12 a) Schraubengröße mit Lochmaß, gebohrt wird das Lochmaß.

- Eine Optionsgruppe vom Typ `holes` (im Sortiment `bohrung`) bietet die Lage an: Werte mit `holePattern`
  `none`, `corners` (4), `even` (x gleichmäßig), `top`/`bottom` (2), `contour` (frei nach Bohrkontur). Alte Werte ohne
  `holePattern` (z. B. `bohrung: ja`) bleiben gültig und rechnen wie bisher.
- Die Einstellungen stehen an der Gruppe unter `holes`: Durchmesser-Liste (Grundwert nach ISO 273 mittel: „für M4 (Ø 4,5 mm)“,
  „für M5 (Ø 5,5 mm)“ Standard, „für M6 (Ø 6,6 mm)“, „für M8 (Ø 9 mm)“, „für M10 (Ø 11 mm)“; `mm` ist das Lochmaß),
  Mindestdurchmesser 4 mm, freier Durchmesser, Randabstand 10 mm, mindestens 2 × Durchmesser. Nur Platten (Zuordnung
  über Optionssets, keine Vertragsfrage).
- Die Eingaben schickt das Frontend in `configuration.holes` = `{count, source, diameterMm, edgeMm}`.
  Ohne eigene Eingabe wächst der Randabstand mit: max(Vorgabe, `edgeMinFactor` × Durchmesser), damit ein größerer
  Durchmesser nicht sofort `hole.edge_min` auslöst.
- Preis: Preisanteil `per_hole` am Wert (Vorgabe 0,25 € je Bohrung, je Material überschreibbar), × Bohrungen je Stück
  × Stück. Die Antwort zeigt `holes` = `{pattern, perPiece, total, countSource, diameterMm, edgeMm}`; derselbe Block
  steht im Payload `ldMensura.holes`.
- `contour` + `source: auto`: Das Frontend übernimmt die Zahl aus dem Proba-Ereignis `ldProba:analysis`
  (`contours.hole.count`) als `count`. Im Warenkorb gilt die Zahl aus dem Payload `ldProba.contours.hole.count`
  der Position, auch gegen eine Eingabe des Kunden (I8-5, Hinweis `hole.count_from_file`). Liefert Proba je Seite
  verschiedene Zahlen (`contours.hole.pages[]`, Seite = Motiv), rechnet Mensura je Motiv genau und gibt `holes.perMotif`
  zurück (I8-10 a); `perPiece` zeigt dann nur die höchste Zahl. Ohne Datei ist die
  Position nicht bestellbar (`hole.file_required`), solange `autoRequiresFile` gilt.

| code | Art | Wann |
|---|---|---|
| `hole.count_required` | Fehler | `even` oder `contour`/`manual` ohne `count` |
| `hole.count_range` | Fehler | `even`: `count` außerhalb `evenCount` |
| `hole.diameter_min` | Fehler | Durchmesser < `minDiameterMm` bzw. frei, obwohl `freeDiameter` false |
| `hole.edge_min` | Fehler | Randabstand < `edgeMinFactor` × Durchmesser |
| `hole.edge_too_large` | Fehler | Bohrungen passen mit dem Randabstand nicht aufs Format |
| `hole.count_pending` | Hinweis | `contour`/`auto`, Zahl kommt aus der Datei; Preis ohne Bohrungen |
| `hole.file_required` | Fehler (nur Warenkorb) | `contour`/`auto` ohne Datei bzw. ohne Zählung |
| `hole.count_from_file` | Hinweis | Zahl aus der Datei weicht von der Eingabe ab und gilt |

Die Prüfung der Datei (Bohrfarbe, Mindestdurchmesser, Toleranz ± 0,5 mm) macht Proba (Vertrag Proba 0.8.1).

## „Einstellungen wie Best.-Nr. …“ – `repeatOf` (N3, umgesetzt im Kern 06.12.2026)

Vertrag: docs/INTEGRATION.md Abschnitt 1 „repeatOf“ samt Erweiterung 06.12.2026, `configuration.repeatOf` im Schema,
Beispiel `fixtures/payload/repeat-of.example.json`.

- `calculate`, `cart/add` und jede Warenkorbberechnung prüfen `configuration.repeatOf` für den **angemeldeten** Kunden:
  über `lineItemId` (maßgeblich) oder `orderNumber` + `position` (`order_line_item.position`, Live-Version, nur oberste
  Ebene). Gültig → `configuration.repeatOf` in der Antwort und `ldMensura.repeatOf` im Payload tragen
  `{lineItemId, orderNumber, position, source, filesReused}`, alle vom Server gesetzt (`filesReused` bei `reorder` und seit
  20.12.2026 auch bei `configurator`, jeweils nur mit Eingabe `filesReused: true`; unbekannte `source` gilt als `configurator`
  mit `filesReused: false`). Sonst fehlt das Feld in beiden, dazu der Hinweis unten. Nie Fehler, nie
  Einfluss auf Preis oder Bestellbarkeit.
- Liste früherer Positionen: `GET /store-api/ld-mensura/repeat/positions` (Storefront `GET /ld-mensura/repeat/positions`),
  Antwort `schema/repeat-positions.schema.json`, Beispiele in `fixtures/repeat/`. Paging mit `limit` (≤ 50) und `page`;
  `orderNumber` + `position` prüft eine Eingabe von Hand (leer mit `reason`). Gäste: 401 `customer.not_logged_in`.

| code | Art | Wann |
|---|---|---|
| `repeat.dropped` | Hinweis, `field: repeatOf`, dazu `reason` | `not_found` (Bestellung/Position gibt es nicht oder kein Bezug angegeben), `foreign` (anderer Kunde, Gast, nicht angemeldet), `not_configurable` (Position ohne `ldMensura`, z. B. Klassiko 3) |

## Ersetzte Option – `option.replaced` (M27-1 a, Vertrag 07.12.2026)

Schickt ein Client einen Wert, den das Produkt nicht anbietet (Produktprofil schränkt ein, Wert ausgeblendet oder nicht
mehr vorhanden), rechnet Mensura **wie bisher** mit dem ersten erlaubten Wert bzw. dem Standard weiter – meldet das aber
jetzt immer in `hints`:
`{"code": "option.replaced", "field": "options.<gruppe>", "requested": "<gewünscht>", "taken": "<genommen>|null", "message": "…"}`.
- Gilt für calculate, cart/add und die Warenkorbberechnung (auch `repeatOf` und alte Links mit `#…`). `valid` ändert sich nicht.
- Vorhandene, genauere Hinweise bleiben (`option.reset` beim Kalkulationswechsel, `option.excluded` bei Ausschlussregeln);
  `option.replaced` deckt die bisher stillen Fälle ab und erscheint nicht zusätzlich zu ihnen für dieselbe Gruppe.
- Frontend zeigt den Hinweis an der Gruppe; das Partnerportal kann ihn bei Nachbestellungen anzeigen.

## Darstellung „Kacheln“ – `tiles` (P1 c, P2 a, Vertrag 07.12.2026)

Vierte Darstellung neben `compact`, `guided` und `simple`, nach dem Bedienprinzip von Probo. **Nur Darstellung und Führung:**
dieselben Gruppen, Werte, Regeln, Preise und Reihenfolge wie heute, keine neuen Optionen (Vorgabe des Benutzers 06.12.).
Gilt für jedes Produkt mit Konfigurator; Standard bleibt `simple` („Einfach“). Konzept: Fragenkatalog
`KONFIGURATOR-PROBO-ART.md` Abschnitt 3 (ohne Zubehör, das kommt später).

- **Auswahl der Darstellung:** `layout`, `profileLayout` und `materials[].layout` kennen zusätzlich `tiles` – wie bisher
  Material vor Produktprofil vor Plugin-Einstellung `storefrontLayout`. Ältere Clients behandeln unbekannte Werte wie `compact`.
- **Daten je Kachel** kommen aus Feldern, die es schon gibt: `image`, `description`, `badges`, `deliveryDays` an Material und
  Wert, `fromPricePerSqm` am Material, `delivery` aus calculate für die Lieferzeit-Kacheln.
- **Preis je Kachel (P2 a):** `POST …/calculate` mit `alternatives: true` liefert `alternatives`:
  - `materials[]` = Gesamtpreis der Position, wenn nur das Material gewechselt wird (`total`, sonst `null` + `reason`),
  - `options.<gruppe>[]` = Aufpreis je Wert gegenüber der aktuellen Wahl (`delta`; 0 = aktuelle Wahl, negativ = günstiger,
    `null` + `reason` = nicht bestellbar).
  - Nur bei `valid: true`, nur für Gruppen aus `activeGroups` mit Auswahlwerten (keine Zahlenfelder, nicht die Lieferzeit).
  - Gruppen mit `showPriceHint: false` bzw. `display.showPriceHints: false` fehlen in `options` – der Server gibt diese Aufpreise
    dann gar nicht heraus.
  - Rechnet der Server mit derselben Engine wie `price` (keine Näherung). Preise immer nur anzeigen, nie im Frontend
    weiterrechnen; der Warenkorb rechnet neu.
  - Ohne `alternatives: true` ändert sich die Antwort nicht. Das Frontend fragt es nur in der Darstellung `tiles` an.
- **Führung (nur Frontend):** Maße zuerst, dann eine Frage je Schritt, nach der Wahl automatisch weiter; eine einzige
  Möglichkeit wird automatisch gewählt und nur als Zeile gezeigt; fertige Schritte als Zeile „Material: Alu-Verbund 3 mm ✓
  ändern“; Listen-/Kartenansicht umschaltbar (gemerkt im Gerät), am Handy Liste; Zusammenfassung mit „ändern“ je Zeile.
- **Zuständig:** Kern (`alternatives`, `tiles` in Layout und Einstellung), Frontend (Darstellung), Arbeitsplatz (Auswahl
  „Kacheln“ an Produktprofil und Material), Theme (CI der Kacheln).

Umgesetzt (07.12.2026): Kern Merge b850171 (tiles, `alternatives`, `option.replaced`), Arbeitsplatz Merge a718c66
(Auswahl „Kacheln“ an Profil und Material), Frontend Merge da6859b (Kachel-Führung, Preise je Kachel nur in tiles,
`option.replaced` in allen Darstellungen; Browser-Test SW10100 Desktop und 380 px). Hinweis: Steht
`LdMensura.config.showPriceHints` shopweit auf false, zeigen Kacheln keine Aufpreise (M28-1 a); einschalten je Profil über
`display.showPriceHints`. Offen (keine Datenfelder): „Versand ab“ und Hinweis Mengenrabatt (Konzept Punkt 7).

## Mindestformat je Option – `minFormat` (M31-1 Punkt 1, Vertrag 08.12.2026, vom Benutzer freigegeben)

Manche Werte gehen erst ab einer Größe, z. B. Konturschnitt erst ab 100 × 100 mm.
- **configurator:** `groups[].values[].minFormat` = `{"width": 100, "height": 100}` (mm, Endformat je Stück ohne
  Zugaben). Fehlt oder `null` = keine Grenze; ein Maß `null` = nur das andere zählt. Erlaubt die Kalkulation das Drehen
  (`allowRotation`), reicht es, wenn das gedrehte Format passt (80 × 120 erfüllt 100 × 80).
- **calculate, cart/add, Warenkorbberechnung:** Ist ein gewählter Wert für das Format zu klein, kommt ein **Fehler**
  `{"code": "option.format_min", "field": "options.<gruppe>", "message": "Konturschnitt: erst ab 100 × 100 mm", "fix": {"format.width": 100, "format.height": 100}}`
  – `valid` false, kein Preis, kein Warenkorb (wie `format.width_min`). Mensura ersetzt den Wert **nicht** still,
  weil sich sonst das Produkt ändert. `fix` enthält nur die Maße, die zu klein sind.
- **alternatives:** Werte, die am aktuellen Format scheitern, haben `delta` `null` und `reason` `option.format_min`;
  Materialien entsprechend `total` `null`.
- **Frontend:** zeigt die Grenze am Wert (z. B. „ab 100 × 100 mm“) und den Fehler an der Gruppe; ein zu kleiner Wert
  darf wählbar bleiben, damit der Kunde das Format anpassen kann.
- **Payload, Schnappschuss, Positions-Hinweise:** unverändert (eine bestellte Position erfüllt die Grenze immer).
- Gepflegt am Optionswert (Admin, Import-Spalte „Wert Mindestformat“, z. B. `100x100`), optional je Material über die
  Zuordnung überschreibbar. Beispielfälle (Kern): Alu-Verbund mit `schnitt: kontur` (Demo ab 150 × 150 mm) bei 120 × 120 mm (nur
  `option.format_min`, `fix` Breite und Höhe 150) und bei 200 × 120 mm (`fix` nur die Höhe, gedreht reicht es auch nicht).

Umgesetzt (Kern, 08.12.2026, Branch `kern/mindestformat`): Migration `min_format` an Wert und Zuordnung,
Prüfung in `PriceEngine` (`MinFormat`), configurator `values[].minFormat`, alternatives mit `reason`, Import-Spalten
„Wert Mindestformat“ (Blatt Optionen) und „Mindestformat“ (Blatt Optionspreise), Beispielfall
`fixtures/calculate/alu-kontur-mindestformat` und `…-hoehe`. Der configurator zeigt die Grenze des Materials mit dem Preis-Hinweis;
eine je Material abweichende Grenze prüft nur der Server.

Umgesetzt (Frontend, 08.12.2026, Branch `frontend/mindestformat`): `values[].minFormat` am Wert in allen Darstellungen
(Kompakt in der Auswahlliste, Geführt/Einfach/Kacheln als Zeile in der Kachel: „ab 150 × 150 mm“, mit einem Maß „ab 150 mm
Höhe“ bzw. „Breite“; `minFormatText` in render.js). `option.format_min` steht mit der `message` des Backends an der Gruppe,
dazu ein Fix-Knopf „Format auf 150 × 150 mm setzen“ bzw. „Höhe auf 150 mm setzen“, der nur die Maße aus `fix` setzt; der
Wert bleibt gewählt und wählbar. Ansage über die Live-Region wie bei Formatfehlern; nach dem Fix liegt der Fokus an der Gruppe
(Kompakt: Auswahlliste, Geführt/Kacheln: Kachel des gewählten Werts). Kacheln: `delta` null mit `reason` `option.format_min`
zeigt „ab 150 × 150 mm“ statt eines Preises. Test: `tests/Frontend/min-format.test.mjs` (Beispielfälle
`alu-kontur-mindestformat` und `…-hoehe`).

## Farbfelder und freie Eingabe – `swatches`, `input` (M31-1 Punkt 3, Vertrag 08.12.2026, vom Benutzer freigegeben)

Beispiel Folienplott: Die Folienfarbe ist eine Optionsgruppe mit vielen Werten (Oracal 751C: 62 Farben). Wer eine Farbe
außerhalb der Liste braucht, wählt „Sonderfarbe“ und gibt die Nummer ein.
- **Farbfelder (configurator):** `groups[].displayType` `swatches`; Werte tragen `color` (`#rrggbb`, nur Anzeige) und
  `code` (Hersteller-Nummer, z. B. `751-031`). Das Frontend zeigt Farbfelder mit Name/Nummer und einer Suche. Sonst
  verhält sich die Gruppe wie `select`: gewählt wird ein Wert (`options.<gruppe>`), Preis und Regeln wie bisher.
  Ältere Clients zeigen `swatches` wie `select`.
- **Freie Eingabe (configurator):** `values[].input` = `{label, placeholder, helpText, required, maxLength, pattern}`.
  Ist der Wert gewählt, zeigt das Frontend ein Textfeld. Gilt für jede Gruppe vom Typ `standard`, nicht nur für Farben.
- **Konfiguration:** `inputs` = `{"<gruppe>": "<Text>"}`. Das Backend nimmt nur Eingaben zu Gruppen, deren gewählter
  Wert `input` hat; andere fallen still weg. Leerzeichen am Rand werden entfernt, Steuerzeichen nicht angenommen.
- **Prüfung (calculate, cart/add, Warenkorb):**
  - `required` und leer → Fehler `option.input_required` (field `inputs.<gruppe>`), `valid` false, kein Warenkorb.
  - zu lang oder passt nicht zu `pattern` → Fehler `option.input_invalid` (field `inputs.<gruppe>`).
  - Der Preis hängt nie vom Text ab.
- **Payload/Schnappschuss:** Der Eintrag der Gruppe in `ldMensura.options[]` bekommt `input` (der geprüfte Text), z. B.
  `{"group": "folienfarbe", "value": "sonderfarbe", "valueName": "Sonderfarbe", "input": "751-031"}` – nur Ergänzung,
  kein `schema`-Bruch. Leser ohne Kenntnis ignorieren das Feld. `repeatOf` übernimmt die Eingabe mit.
- **SEO/Artikelnummer:** Der Text geht nicht in die `sku` ein.
- Gepflegt am Optionswert (Admin; Import-Spalten „Wert Farbe“, „Wert Code“, „Wert Eingabe“ …), die Darstellung
  `swatches` an der Optionsgruppe. Beispielfälle (Kern): Folienplott mit Sonderfarbe ohne Eingabe (Fehler) und mit
  Eingabe (gültig, Preis wie ohne Eingabe).

Umgesetzt (Kern, 08.12.2026, Branch `kern/freie-eingabe`): Migration `color`, `color_code`, `input` am Optionswert und
`input_label`/`input_placeholder`/`input_help_text` in der Übersetzung, Darstellung `swatches` an der Gruppe. configurator:
`values[].color`, `code` (Feld `colorCode`, nicht das Kürzel der Artikelnummer) und `input` in der Sprache des
Verkaufskanals (ohne Beschriftung = Name des Werts), `input` nur bei Gruppen vom Typ `standard`. `inputs`: Prüfung in
`PriceEngine` (`OptionInput`), Fehler an `inputs.<gruppe>`; ungültige Texte erscheinen nicht in `configuration.inputs`.
`pattern` muss den **ganzen** Text treffen (wie HTML `pattern`) und ist auf eine sichere Teilmenge beschränkt, die in
ECMAScript und PCRE gleich wirkt (KONZEPT 3.3); Speichern und Import lehnen andere Muster ab. Payload `options[].input`,
Schnappschuss `configuration.inputs`, Liste `repeat/positions` mit `options[].input`, nicht in der `sku`. Import-Spalten
„Wert Farbe“, „Wert Code“, „Wert Eingabe“ (DE), „Wert Eingabe EN“, „Wert Eingabe Beispiel“, „Wert Eingabe Pflicht“,
„Wert Eingabe max. Zeichen“, „Wert Eingabe Muster“, Darstellung `swatches`. Demo-Produkt Folienplott
(`0194e1a0000070008000000000000a03`), Beispielfälle `fixtures/calculate/folienplott-sonderfarbe-ohne-eingabe` und
`…-mit-eingabe` (51,00 €, für jeden Text gleich), dazu `fixtures/configurator/folienplott.json`.

Umgesetzt (Arbeitsplatz, 08.12.2026, Branch `arbeitsplatz/freie-eingabe`): Pflege von `swatches`, `color`, `colorCode` und
`input` mit übersetzbaren Texten in der Administration; Prüfung wie `OptionInput` schon vor dem Speichern, Testrechner
sendet `inputs` (KONZEPT 3.3).

## Mindestpreis ohne Pauschalen je Position, Mindestpreis je Kundengruppe (A3, Vertrag 20.12.2026)

Wie im Altshop (Benutzer 20.12.2026, `fragenkatalog/LIVE-ARTIKEL.md` A3). Nur Rechenweg; Felder und Schemas der Store-API
bleiben unverändert, es kommt nichts hinzu und nichts fällt weg.

- **Pauschalen je Position obendrauf (nur VK):** Der VK-Mindestpreis gilt für die Ware (Material, Optionen je m²/Stück/Motiv,
  Rüstkosten). Preisanteile vom Typ `per_order` (z. B. Daten-Check 4,90 €) kommen nach dem Mindestpreis
  dazu, mit denselben Faktoren wie bisher (Staffelrabatt, `percent`, Profil-Aufschlag, Kundengruppen-Aufschlag):
  `Gesamt = max(Mindestpreis, Ware) + Pauschalen` (Ware = Zwischensumme ohne Pauschalen). Greift der Mindestpreis nicht,
  ändert sich kein Preis. Beispiel Alu 3 mm 100 × 100 mit Daten-Check, Mindestpreis 17,00 €: 17,00 + 4,90 = 21,90 €
  (bisher 17,00 €). Der EK-Mindestpreis rechnet wie bisher (Pauschalen darin).
- `price.minimumApplied` und der Hinweis `price.minimum_applied` (Betrag = Mindestpreis ohne Pauschalen) bleiben, wie sie
  sind; `price.total` enthält die Pauschalen.
- **Mindestpreis je Kundengruppe:** Die Kundengruppen-Regel (`ld_mensura_customer_group_rule`, Admin-API, KONZEPT 2c)
  bekommt das optionale Feld `minimumPriceSale` (netto, Basiswährung). Gesetzt ersetzt es für diese Gruppe den
  Mindestpreis von Material bzw. Kalkulation und ist schon der Preis der Gruppe: Der %-Aufschlag der Regel wirkt darauf
  nicht noch einmal (wie bei Gruppenstaffeln). Der Mindestpreis des Produktprofils gilt weiter als Untergrenze. Leer =
  bisherige Regel. Werte A3: Kalkulation `aluverbund` 17,00 € (Gewerbe/Gast), Regel Wiederverkäufer × `aluverbund`
  16,09 € (= 17 × 53/56, Verhältnis der Alu-Staffel unter 1 m²).
- **Rechenweg (Schnappschuss `breakdown.sale`, INTEGRATION.md Abschnitt 2):** neue Zeile `{"key": "orderFlat", "amount"}`
  (Pauschalen nach Faktoren, vor Kundengruppen-Aufschlag); `minimum` ist der Warenmindestpreis; neue Zeile
  `{"key": "minimumSource", "source": "customerGroup" | "base"}`. Nur ergänzt.
- Beispielfall: `fixtures/calculate/alu-mindestpreis-datencheck` (Demo-Mindestpreis 12,50 € + Daten-Check 4,90 € = 17,40 €).

## Annahmeschluss mit Restzeit und Preisaufbau – `orderDeadline`, `delivery[].closedDays`, `priceComposition` (F3, F4, Vertrag 20.12.2026)

Wunsch des Benutzers vor dem Abschlusstest (fragenkatalog VORSCHLAEGE-SHOP-ARBEITSPLATZ.md, F3 und F4). Nur ergänzt, alle
drei Felder sind optional; ältere Clients ignorieren sie.

- **`orderDeadline` (F3):** nächster Annahmeschluss `{timezone, now, cutoff, deadline, day}`, gerechnet wie der Lesedienst
  `DataCutoff` (INTEGRATION.md Abschnitt 10) mit demselben Kalender wie die Liefertermine (Ordo `ordo.work_calendar`, sonst
  `workingDays` + `holidays`), Zeitzone Europe/Berlin. `deadline` ist die letzte Sekunde der Minute `cutoff`. Der Shop zeigt
  „Noch 2 Std. 15 Min. bestellen – Lieferung am Do., 24.12.“: Restzeit = `deadline − now` zum Zeitpunkt der Antwort, danach
  zählt er mit der eigenen Uhr nur die verstrichene Zeit ab (nicht die absolute Browser-Uhr). Ist die Restzeit abgelaufen,
  rechnet er neu. Beispiel: `{"timezone": "Europe/Berlin", "now": "2026-12-21T09:15:00+01:00", "cutoff": "11:30",
  "deadline": "2026-12-21T11:30:59+01:00", "day": "today"}`.
- **`delivery[].closedDays` (F3):** je Lieferzeit die Werktage Mo–Fr, an denen laut Kalender nicht produziert wird
  (Betriebsferien, Feiertage), nach dem Annahmetag und vor dem Liefertermin, z. B. `["2026-12-24", "2026-12-25",
  "2026-12-31", "2027-01-01"]`. Fehlt das Feld, liegt keiner dazwischen. Der Shop nennt sie als Hinweis („Betriebsferien
  24.12.–01.01., die Lieferung verschiebt sich“). Namen der Tage liefert Mensura nicht.
- **`priceComposition` (F4):** nur mit `price`. `goods` = Warenpreis nach Mindestpreis, `flats[]` = Pauschalen je Position
  (`per_order`, z. B. Daten-Check) mit `group`, `value`, `label` (Name des Werts, `null` bei Pauschalen von Kalkulation,
  Material oder Profil) und `amount`. `goods + Σ amount = price.total` auf den Cent (Rundung steckt in `goods`). Ob der
  Mindestpreis greift, sagt weiter `price.minimumApplied`, die Mindestfläche `price.areas`. Netto, Kundengruppe und Währung
  wie `price.total`; keine Einkaufspreise, keine internen Anteile.
- Beispiel: `fixtures/calculate/alu-mindestpreis-datencheck` (12,50 € Mindestpreis + Daten-Check 4,90 € = 17,40 €).

## Angebote (Entscheidung des Benutzers, 03.12.2026)

Angebote und Angebots-PDF gehören zu LdOrdo, nicht zu Mensura. Die frühere Route `offer` (Stand 01.12.2026) ist aus dem
Vertrag entfernt; sie war nie umgesetzt. Kopf und Fuß des PDFs kommen dort aus dem Shopware-Kern.

Die Store-API selbst bleibt für Headless/Apps (mit `sw-context-token` des Clients) und für die Testseite.

## Regeln

1. **Erst der Vertrag, dann der Code.** Neue oder geänderte Felder werden zuerst hier eingetragen, mit Beispielfall.
   Das passiert auf einem eigenen Branch `contract/…`, der vor Backend und Frontend nach `main` geht.
2. **Nur erweitern, nicht brechen.** Neue Felder sind optional, und nichts wird umbenannt oder entfernt. Ein Bruch erhöht `schema` in der
   Konfiguration bzw. `apiVersion` in den Antworten, und das Backend liest alte Versionen weiter.
3. **Beispielfälle sind Sollwerte.** Ein Fixture enthält `request` und `expected`. Preise stehen netto mit zwei Nachkommastellen
   und stammen aus echten Kalkulationen. Ändert sich ein Sollwert, steht im Commit, warum.
   - Seit dem Sortiment-Import (G18 a, 04.12.2026) entsprechen `acryl-*`, `alu-*` und `configurator/aluverbund.json` dem
     importierten Stand (Kalkulationen `acryl`/`aluverbund`, Materialien `acryl-5mm`/`alu-3mm`, Lieferzeiten `at-*`,
     Gruppe `datencheck`). Gerechnet wird wie für einen **Gast der Kundengruppe Gewerbe** (Standardgruppe des Shops, mit
     eigener VK-Staffel). Der Vertragstest rechnet mit `DemoCatalog` und diesem Kontext; der Shop liefert dieselben Werte
     (zusätzlich `price.totalGross`, weil er den Steuersatz kennt).
   - `alu-comdatek-353` heißt aus Kompatibilität weiter so (das Frontend nutzt den Namen). Der Fall rechnet nicht mehr
     353,00 €, sondern 4/4 + Anti-Graffiti (ag-1) + Kontur + Bohrung, 10 × 1.000 × 500 mm im Sortiment-Stand: 480,90 €.
4. **Keine Einkaufspreise** in irgendeiner Store-API-Antwort und keinem Fixture.
5. Fehler und Hinweise haben einen festen **`code`** (z. B. `format.height_max`), damit das Frontend sie unabhängig vom
   Text behandeln kann. Den Text liefert das Backend übersetzt mit.
