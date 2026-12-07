# Entwicklung: Kern, Arbeitsplatz und Frontend getrennt, ein Repo

Mensura bleibt **ein Plugin und ein Repository**. Darin gibt es drei Arbeitsbereiche, die nebeneinander entwickelt werden
können, je in einer eigenen Claude-Sitzung oder von verschiedenen Personen. Der Shop spricht mit dem Kern nur über den
**Vertrag** in `docs/contract/`. Das Schema für Ordner, Worktrees und Sitzungen steht in der gemeinsamen
`../CLAUDE.md` („Ordner, Worktrees und Sitzungen“).

## Sitzungen und Worktrees

| Ebene | Ordner | Branch | Sitzung |
|---|---|---|---|
| Hauptordner | `sw6-mensura/` (vom Container geladen) | `main` | **Mensura-Entwicklung** (Hauptsitzung): Doku, Version, Vertrag, Merges, Shop-Tests; vergibt den Hauptordner |
| Kern | `.claude/worktrees/kern` | `kern/<thema>` (jetzt: `kern/testrechner`) | **Mensura Kern** |
| Arbeitsplatz | `.claude/worktrees/arbeitsplatz` | `arbeitsplatz/<thema>` (jetzt: `arbeitsplatz/arbeit`) | **Mensura Arbeitsplatz** |
| Frontend | `.claude/worktrees/frontend` | `frontend/<thema>` (Bestand: `frontend/arbeit`) | **Mensura Frontend** |

- Die Worktrees bleiben dauerhaft bestehen. Die Sitzung eines Bereichs startet die Hauptsitzung erst, wenn dort gearbeitet wird.
- Bestehende Branches werden nicht umbenannt, neue heißen `<bereich>/<thema>`.
- Getestet wird nur im Hauptordner, den der Container lädt. Die Hauptsitzung vergibt ihn („Hauptordner belegt/frei“). Zum Test
  `git checkout --detach <commit>`, danach zurück auf `main`, `cache:clear` über `docker/sw` und ein leerer `git status`.

## Wer ist wofür zuständig?

| Bereich | Ordner | Inhalt |
|---|---|---|
| **Kern** | `src/Core/`, `src/Service/`, `src/Migration/`, `src/Extension/`, `src/Controller/` (Store-API, Storefront-Routen, Admin-API), `src/LdMensura.php`, `src/Resources/config/services.xml`, `routes.xml`, `tests/Backend/*.php`, `tests/Backend/Shop/` | Datenmodell, Migrationen, Preis-Engine, Store- und Admin-API, Warenkorb, Bestell-Schnappschuss, Events, Andockung an LieferLotse und Vectura |
| **Arbeitsplatz** | `src/Resources/app/administration/` (ohne den generierten Ordner `ld-admin-design/`), `src/Resources/public/administration/` (Build), `src/Resources/config/config.xml` (Plugin-Einstellungen), `tests/Backend/*.test.mjs` | Administration: Listen, Detailseiten, Assistenten, Testrechner, Hilfetexte, Admin-Snippets |
| **Frontend** | `src/Resources/app/storefront/` (mit `dist`), `src/Resources/views/storefront/`, `src/Resources/snippet/storefront.*.json`, `tests/Frontend/` | Konfigurator „kompakt“ und „geführt“ im Shop (Twig und JS-Plugin), Warenkorb-Anzeige, später die Anbindung des Produktberaters |
| **Vertrag** (gemeinsam) | `docs/contract/` | Store-API-Beschreibung, Schemas, Beispielfälle mit Sollwerten |
| gemeinsam (Hauptsitzung) | `docs/`, `README.md`, `CLAUDE.md`, `composer.json`, `.github/` | Doku, Version, Prüfungen |

Jeder Bereich ändert nur seine eigenen Ordner. Braucht das Frontend ein neues Feld, wird es zuerst im Vertrag ergänzt
(siehe unten), dann setzt der Kern es um. Bis dahin arbeitet das Frontend gegen den Beispielfall. Braucht der Arbeitsplatz
neue Felder oder Admin-Routen, liefert sie der Kern. Den Admin-Build committet nur der Arbeitsplatz, den Storefront-Build
nur das Frontend. `ld-admin-design/` kommt per `./sync.sh mensura` aus dem Design-Projekt.

## Branches

- `main`: immer lauffähig und im Shop getestet. Nur hierher wird zusammengeführt.
- `contract/<thema>`: Änderung am Vertrag (Schema + Beispielfall). Geht **zuerst** nach `main`.
- `kern/<thema>`, `arbeitsplatz/<thema>` bzw. `frontend/<thema>`: Arbeit in einem Bereich (übrig: `backend/angebot-pdf`, siehe Angebote/Ordo).
- **Abgleich:** Jeder Arbeits-Branch holt sich regelmäßig den aktuellen Stand von `main` (mindestens vor dem Zusammenführen).
  So hat jeder Bereich die neuen Funktionen und Vertragsänderungen der anderen. Zusammengeführt wird nur, wenn die
  GitHub-Prüfung grün ist.
- Kein Force-Push, keine umgeschriebene Historie (siehe CLAUDE.md).

## Automatischer Abgleich (GitHub-Prüfung)

`.github/workflows/ci.yml` läuft bei jedem Push und Pull-Request:

| Prüfung | Was | ab wann |
|---|---|---|
| **Vertrag** | Schemas gültig; jeder Beispielfall passt zu seinem Schema; kein Einkaufspreis in Vertrag oder Fixtures; Sollpreise in sich stimmig (Gesamt = je Stück × Menge, außer bei Mindestpreis) | jetzt |
| **Backend** | PHP-Syntax aller Dateien; Snippets de-DE/en-GB vollständig | jetzt |
| **Backend gegen Vertrag** | Preis-Engine rechnet alle Beispielfälle aus `fixtures/calculate/` (und baut `fixtures/configurator/`) und muss die Sollwerte exakt treffen (PHPUnit, `tests/Backend/ContractTest.php`, Daten aus `src/Service/Demo/DemoCatalog.php` = Stand des Shops, Kontext Gast der Kundengruppe Gewerbe; die übrigen Engine-Tests rechnen mit dem eingefrorenen `tests/Backend/EngineCatalog.php`); die Antworten landen in `build/contract/` und werden gegen die Schemas geprüft | jetzt (v0.4.0) |
| **Frontend gegen Vertrag** | Konfigurator-JS wird mit `fixtures/configurator/*.json` und `fixtures/calculate/*.expected.json` getestet (ohne Shop) | jetzt (v0.4.0) |

Damit fällt sofort auf, wenn eine Seite den Vertrag verlässt: Das Backend rechnet anders als im Beispielfall, oder das
Frontend erwartet ein Feld, das es nicht gibt.

Lokal dieselben Prüfungen ausführen:

```bash
docker exec shopware bash -c "cd /var/www/html/custom/plugins/LdMensura && bash .github/scripts/check-all.sh"
```

Nur die Backend-Tests (PHPUnit als Phar in `.cache/`, ohne Shopware-Kernel):

```bash
docker exec shopware bash -c "cd /var/www/html/custom/plugins/LdMensura && bash .github/scripts/phpunit.sh"
```

Im laufenden Shop: `bin/console mensura:demo:seed` legt das Demo-Produkt aus den Beispielfällen an
(Produkt-ID `0194e1a0000070008000000000000a01`); danach liefert die Store-API dieselben Sollwerte wie die Fixtures.
Die Demo-Befehle legen nur an, was fehlt (gleiche ID oder gleicher technischer Name bleibt unberührt, KONZEPT 3e) –
geänderte Demo-Daten stellt ein erneuter Lauf also nicht wieder her. Seit dem Sortiment-Import (G18 a) ist `DemoCatalog`
für acryl/aluverbund der importierte Stand (echte IDs); `mensura:demo:seed` legt keine entfernten Demo-Reste mehr an und
die Gewerbe-Staffeln nur, wenn es die Kundengruppe `CUSTOMER_GROUP_GEWERBE` im Shop gibt.

## Beispielfall anlegen (Ablauf)

1. Branch `contract/<thema>` anlegen.
2. Schema in `docs/contract/schema/` erweitern, nur optionale Felder ergänzen.
3. Beispielfall `fixtures/calculate/<name>.request.json` + `<name>.expected.json` anlegen, Sollwerte mit Herleitung im Commit.
4. Prüfung lokal laufen lassen, nach `main` bringen.
5. Backend und Frontend setzen es in ihren Branches um und holen sich vorher den Stand von `main`.

## Cache (Produktseite mit Konfigurator-Daten)

Seit 04.12.2026 rendert die Produktseite die Konfigurator-Daten serverseitig (`page.extensions.ldMensuraConfigurator`,
Vertrag README „Serverseitig auf der Produktseite“), samt kundengruppenabhängigem „ab“-Preis. Die Seite liegt im
HTTP-Cache von Shopware, auch für angemeldete Kunden. Damit dort nichts Falsches landet (`ConfiguratorCache`,
`ConfiguratorCacheSubscriber`):

- **(a) Kundengruppe im Cache-Hash:** Shopwares `sw-cache-hash` kennt Regeln, Währung, Steuer, Anmeldung und Sprache,
  aber nicht die Kundengruppe. Mensura-Aufschläge und -Staffeln hängen an der Gruppe. Deshalb fügt ein Subscriber auf
  `HttpCacheCookieEvent` den Teil `ld-mensura-customer-group` hinzu, **nur wenn** die Gruppe von der Standardgruppe des
  Verkaufskanals abweicht. Gäste und Kunden der Standardgruppe behalten den Cache wie bisher. Auf Mensura-Seiten
  beschränken lässt sich das nicht: Der Hash gilt je Besucher für alle Seiten.
- **(b) Cache-Tag `ld-mensura-configurator`:** Produktseiten mit der Erweiterung tragen das Tag. Jedes Schreiben oder Löschen
  einer `ld_mensura_*`-Entity verwirft es (verzögert über `CacheInvalidator` wie bei Shopware), außer den
  Bestellungs-Schnappschüssen `ld_mensura_order_line_item*`. Zeitgesteuerte Änderungen (Logistikregel mit `validFrom`)
  greifen erst beim nächsten Verwerfen bzw. nach Ablauf des Caches.
- Prüfen: `tests/Backend/ConfiguratorCacheTest.php` (Regeln) und `tests/Backend/Shop/produktseite-daten.php` (im Shop).

## Katalog-Cache (M26-1 a, 07.12.2026)

`CatalogLoader::loadForSalesChannel()` (Store-API, Konfigurator, Produktseite, Warenkorb) hält den Teil des Katalogs
**ohne Einkaufspreise** in Shopwares `cache.object` (`CatalogCache`):
- **Gespeichert:** Produkt (ID, Steuer-ID), Produktprofil, alle Optionsgruppen, -werte und -sets. Vor dem Speichern
  entfernt `CatalogCache::shareable()` jeden Schlüssel mit `purchase`, `margin` oder `cost` und weist Objekte und andere
  Teile ab. **Nie gespeichert**, bei jedem Aufruf frisch: Kalkulationen (mit Zuordnungen und Preistabellen), Materialien,
  Kundengruppen-Aufschläge und -Staffeln, Logistikregeln. Den Preis rechnet weiter die Engine auf dem Server.
- **Schlüssel:** Produkt, Verkaufskanal, Sprachkette, Kundengruppe, Version und Stand der Mensura-Migrationen (Tabelle
  `migration`; `database:migrate` schreibt per SQL ohne DAL-Ereignis). Lebensdauer höchstens 1 Stunde.
- **Verworfen** über das Tag `ld-mensura-catalog`, **sofort** (`CacheInvalidator::invalidate(…, force: true)`, ohne
  Shopwares verzögerte Invalidierung): bei jedem Schreiben oder Löschen einer `ld_mensura_*`-Entity außer den
  Bestellungs-Schnappschüssen (Admin, Sortiment-Import, Demo-Befehle), dazu bei `product` (Steuer, auch geerbt) und `media`.
- **Ohne Cache:** Administration, Testrechner, Bestellungs-Schnappschuss und Listenpreise (`load`, `loadForCalculation`).
- Prüfen: `tests/Backend/CatalogCacheTest.php` (Regeln, kein EK) und `tests/Backend/Shop/katalog-cache.php` (im Shop:
  Cache greift, Admin-Änderung wirkt sofort auf den Preis).

## Frontend: Konfigurator im Shop (kompakt/geführt)

**Aufbau** (`src/Resources/app/storefront/src/ld-mensura-configurator/`, ES-Module ohne Abhängigkeiten):

| Datei | Aufgabe |
|---|---|
| `state.js` | gemeinsames Zustandsmodell beider Varianten (rein funktional, `apply(state, action)`): aktive Gruppen aus Optionssets, Materialwechsel nach KONZEPT 3.7 (Format/Menge bleiben, gemeinsame Gruppen behalten den Wert, wegfallende werden gemerkt und bei Rückkehr wiederhergestellt, Grenzen werden nie still geändert), Schritte der geführten Darstellung, URL-Hash `#lm?…` |
| `api-client.js` | `StoreApiClient` (Store-API laut `docs/contract/store-api.yaml`, Header `sw-access-key`/`sw-context-token`) und `FixtureClient` (beantwortet Anfragen aus `docs/contract/fixtures`; Preise nur für Beispielfälle, sonst Hinweis `fixture.no_price`) |
| `controller.js` | hält den Zustand, rechnet entprellt über `calculate` (Auswahl 250 ms, Tippen in Zahlen-/Textfeldern 700 ms, Feld verlassen/Enter sofort; veraltete Antworten werden verworfen, geführt mit `matrix: true`) |
| `redraw.js` | Neuzeichnen ohne das fokussierte Zahlen-/Textfeld zu ersetzen (Wert, Cursor, Auswahl bleiben; `Element.moveBefore`, sonst Fokus neu setzen); sonst Fokus über die Kennung wiederfinden (`captureFocus`/`restoreFocus`) |
| `render.js` | HTML beider Varianten + Preis, „Ihr Produkt“, Vorschau mit Schnittmarken; Fehler/Hinweise nach `code`, `fix` als Schaltfläche |
| `mount.js` / `configurator.plugin.js` | DOM-Anbindung bzw. Shopware-JS-Plugin `LdMensuraConfigurator` (PluginManager, `main.js`) |

- **Preise rechnet nur das Backend.** Das Frontend prüft lokal nur Formatgrenzen (sofortige Markierung) und sichtbare Gruppen;
  maßgeblich ist immer das frische Ergebnis von `calculate`. Ohne gültiges, frisches Ergebnis kein „In den Warenkorb“.
- **Twig:** `views/storefront/component/buy-widget/buy-widget.html.twig` ersetzt Preis und Kaufformular durch den Konfigurator,
  wenn `product.extensions.ldMensura` gesetzt ist (Backend muss die Assoziation auf der Produktseite laden).
  `component/ld-mensura/configurator.html.twig` übergibt Storefront-URL, Store-API-Zugang (ohne Kontext-Token – Shopware 6.7 sperrt `context.token` in Twig) und Texte. Im Shop laufen Konfigurator, Preis und Warenkorb über die Storefront-Routen aus `docs/contract/README.md` (Sitzungskontext); fehlen sie (404), weicht das JS für Konfigurator/Preis auf die Store-API ohne Token aus (Gastpreise), der Warenkorb geht dann nicht (`lmTextKeys` = Snippets `ldMensura.configurator.*`).
- **Warenkorb:** `component/line-item/type/product.html.twig` zeigt bei `payload.ldMensura` die Konfiguration, den Liefertermin
  (`ldDeliveryDate`) und „Konfiguration ändern“ (Link mit demselben Hash wie der Konfigurator); `element/quantity.html.twig`
  sperrt die Menge (sie kommt aus Motive × Stück). Snippet `checkout.ld-mensura-configuration-invalid` für entfernte Positionen.
- **Schritte:** kompakt 1 Material · 2 Format & Auflage · 3 Druck & Weiterverarbeitung; geführt Material · Format & Stückzahl ·
  je Optionsgruppe · Lieferzeit. Die Stückzahl steht beim Format, die Gesamtfläche (B × H × Stück) wird dort angezeigt (vom Backend,
  sobald das Ergebnis frisch ist). `steps[].key` „quantity“ aus den Konfigurator-Daten = Lieferzeit-Schritt.
- **Anzeige-Schalter** (Vertragsvorschlag `contract/billed-area-display`, Teil display): `display.showPriceHints/showArea/showPerSqm/showPerPiece/showFromPrice`
  und je Gruppe `showPriceHint` blenden Aufpreise, Fläche und Einzelpreise aus (Fokus auf den Gesamtpreis); fehlt ein Schalter = anzeigen.
  `price.areas.billed`/`minArea` (Vertrag contract/area-values) erscheinen beim Format und im Preis, wenn die abgerechnete
  Fläche größer ist als die echte. Die Schalter kommen aus den Plugin-Einstellungen (Karte „Anzeige im Shop“), je Produktprofil
  (`display`) und je Optionsgruppe (`showPriceHint`) überschreibbar.
- **Vorauswahl:** immer der günstigste Wert (`materials[].defaults`, sonst `defaults.options`). Gruppen mit `preselect: false`
  werden nie vorbelegt: Pflichtgruppe zeigt „Bitte wählen“, Fehler `option.choose` am Feld (lokal sofort, sonst vom Backend),
  kein Preis, kein Warenkorb, geführt kein „Weiter“; wird ein Wert beim Materialwechsel ungültig: „bitte neu wählen“.
- **Teilung** (`render-panelization.js`, Vertrag „Teilung und Rohformate“, docs/FOLIEN.md): Gruppen mit `visibleWhen`
  zählen nur, wenn `calculate` sie in `activeGroups` meldet (Zustand `config.conditionalGroups`; anfangs nur aus
  ausdrücklich übergebenen Werten) – sonst entfallen sie samt Wert. Eingaben (`configuration.panelization`) erscheinen nur
  bei `panelization.required`, je nach `panelMode` des gewählten Werts: auto = Richtung + Überlappung, custom = + Bahnen,
  individual = Kommentar (Pflicht). Lokal normalisiert wie das Backend (Richtung `auto`, Überlappung = Vorgabe des
  Materials). Vorschau: maßstäbliche Skizze aus `panelization.plan.pieces` (Bahnen, Überlappung, Lineal; Schalter
  „Bahnen anzeigen / Lineal anzeigen“). Unter dem Format: verfügbare Breiten und `maxSize`. Link: `pd`, `pn`, `po`.
- **Maßeingabe:** Beim Tippen (Breite, Höhe, Motive, Stück je Motiv, Bahnen, Überlappung, Kommentar, Referenz) steht das
  Feld in `state.editing`; Grenzwert-Meldungen und Fix-Knöpfe zu diesem Feld (`currentErrors`) erscheinen erst nach dem
  Verlassen, der Preis zeigt so lange „wird berechnet“. Gesperrt wird trotzdem nach allen Fehlern (`allErrors`, z. B.
  „Weiter“). Test: `tests/Frontend/typing.test.mjs` mit kleinem Test-DOM (`mini-dom.mjs`).
- **Fokus und Tastatur:** Jedes fokussierbare Element im Konfigurator hat eine `id` oder ein `data-lm-focus-key`
  (`focusKey()` in render.js; Hilfesymbole `help:<id>`, Fix-Knöpfe `fix:<Ort>:<Code>:<Pfad>`, Kacheln, Matrixzellen,
  Schritte …). Nach dem Neuzeichnen liegt der Fokus wieder am selben logischen Element; fehlt es, auf
  `data-lm-focus-fallback` (Fix-Knopf → zugehöriges Feld), sonst auf dem Nachbarn in Tab-Reihenfolge, zuletzt auf dem
  Konfigurator selbst, nie auf BODY. Neue fokussierbare Elemente brauchen eine Kennung – `tests/Frontend/focus.test.mjs`
  prüft das für alle Fixtures. Hilfesymbole bleiben `span role="button" tabindex="0"` (ein `<button>` ist im `<label for>`
  nicht erlaubt): Hilfetext bei Hover/Fokus, Enter/Leertaste/Klick hält ihn offen bzw. schließt ihn, Escape blendet ihn aus.
- **Erweiterungspunkte** für andere Plugins (LdProba, docs/INTEGRATION.md Abschnitt 8): Twig-Block
  `ld_mensura_configurator_artwork` nach dem Host-Element, Ereignis `ldMensura:configurationChange` (`mount.js`,
  `createConfigurationWatcher`: nach frischem Ergebnis, nur bei geänderter Konfiguration).
- **Festformat:** Hat ein Wert der Format-Gruppe eine `id`, sendet das Frontend `format.formatValueId` (Vertrag `contract/format-value-id`).
- **Gestaltung = Shopware-Theme:** Bootstrap-Klassen (btn, form-select, alert, nav-tabs, table, badge, card) und `--bs-*`-Variablen,
  `scss/base.scss` nur für Layout. Das Admin-Designsystem gilt im Storefront nicht. Breite per Container-Query: in der Kaufbox
  einspaltig, auf voller Breite zweispaltig.
- **Variante:** `layout` aus den Konfigurator-Daten; mit `allowLayoutSwitch` kann der Kunde umschalten (gemerkt im Browser,
  `localStorage`), die Auswahl bleibt erhalten. Konfiguration steht im URL-Hash (teilen/wiederherstellen).
- **Testbetrieb** (`layout-test.js`, Vertrag `layoutTest.share` = Plugin-Einstellung `layoutTestShare`): Reihenfolge Link (`v=`) →
  eigene Wahl (`ldMensuraLayout`) → Testzuteilung → Standard. Neue Besucher ohne eigene Wahl werden einmalig zufällig zugeteilt
  (`share` % = Gruppe `test` mit der anderen als der Standard-Darstellung, sonst `control`); gemerkt unter `ldMensuraLayoutTest`
  (die Gruppe, nicht die Darstellung, weil der Standard je Produktprofil abweichen kann). Die Zuteilung gilt auch ohne
  `allowLayoutSwitch`; selbst umschalten bleibt möglich, wenn erlaubt, und gewinnt danach. Am Konfigurator-Element stehen
  `data-lm-layout-source` (link/choice/test/default), `data-lm-test-group` und `data-lm-test-layout` für eine spätere Messung
  (nur mit Einwilligung, noch nicht umgesetzt). Testseite: `?layoutTest=30` simuliert den Anteil.

**Prüfen ohne Shop**

```bash
docker exec shopware bash -c "cd /var/www/html/custom/plugins/LdMensura && node --test tests/Frontend/*.test.mjs"
```

Statische Testseite (Fixtures; mit `?api=http://localhost/store-api&key=<sw-access-key>` gegen die echte Store-API):

```bash
docker exec -d shopware bash -c "cd /var/www/html/custom/plugins/LdMensura && node tests/Frontend/static/serve.mjs 8888"
```

Dann http://localhost:8888/ öffnen (Port 8888 ist im Dockware-Container freigegeben).

**Im Shop:** `~/projekte/sw6-entwicklung-lohndruckerei/docker/sw "bin/build-storefront.sh && bin/console cache:clear"`
(gemeinsame Sperre, nie direkt mit `docker exec`; schreibt `src/Resources/app/storefront/dist`, der Ordner muss für `www-data`
beschreibbar sein, sonst vorher `docker/sw -u root chmod -R a+rwX custom/plugins/LdMensura/src/Resources/app/storefront/dist`).
