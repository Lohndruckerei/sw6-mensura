# Lückenliste der Admin-Masken (Stand 02.12.2026)

Vergleich von KONZEPT (3 Kalkulationsfelder, 3a Bedienregeln, 3b Rechte, 5 Administration, 6 Fahrplan) mit dem Ist-Stand in
`src/Resources/app/administration/src/module/ld-mensura/` auf `arbeitsplatz/arbeit` (nach Merge von `main` 627224b).
Aufwand: **S** bis ½ Tag · **M** 1–2 Tage · **L** mehr. **Reihenfolge:** 1 = zuerst. **Kern** = braucht Felder oder
Admin-API vom Kern, wird im Arbeitsplatz nicht selbst umgesetzt.

## Was schon steht

| Maske | Liste | Detail | Erklärkarte | Leerer Zustand | Warnungen beim Speichern | EK nur mit Recht |
|---|---|---|---|---|---|---|
| Übersicht | – | Kopfkarte, Ablauf, Kennzahlen, Zu erledigen | ✅ Ablauf | – | – | ✅ Bestellkennzahlen nur mit `orders`, EK/DB nur mit `purchase` |
| Kalkulationen | ✅ Filterchips, Kopieren | ✅ 9 Reiter, Vorlagen bei Neuanlage, Testrechner | ✅ Liste, Optionen, Preistabellen | ✅ | ✅ kein Material, kein Standardwert, VK ≤ EK, Material ohne Preis, Tabelle ohne Zeilen | ✅ Preispaare, Staffeln, Zuordnung, Preistabellen |
| Materialien | ✅ Margen-Spalte nur mit Recht | ✅ Grunddaten, Preise, Format, Lieferant, Logistik | ✅ Liste | ✅ Liste | ✅ kein Preis, VK ≤ EK, keine Kalkulation | ✅ |
| Optionsgruppen | ✅ | ✅ Werte im Modal | ✅ Liste | ✅ Werte | ✅ keine Werte, Lieferzeit ohne Tage, Format ohne Maße | ✅ (Preise nur in der Kalkulation) |
| Optionssets | ✅ Filter „unbenutzt“ | ✅ Reihenfolge, Verwendung | ✅ | Text statt `sw-empty-state` | ✅ keine Gruppen | – (keine Preise) |
| Produktprofile | ✅ eigene Liste, Kopieren auf Produkt | ✅ Reiter im Produkt, Vorschau-Link, Testrechner | ✅ | ✅ | ✅ 5 Prüfungen (`service/profile-checks.js`) | – |
| Logistikanteil (3d.6) | – | ✅ Karte auf Kalkulation/Material/Optionswert | ✅ | ✅ | ✅ 4 Warnungen | ✅ eigenes Recht `logistics` |

Hilfetexte: `ld-admin-design/hilfetexte.py` meldet für Mensura 0 Felder ohne `help-text`.

## Lücken

| # | Maske | fehlt | Aufwand | Kern? | Reihenfolge |
|---|---|---|---|---|---|
| 1 | Bestellung (`sw-order-detail`) | **Rechenweg-Schnappschuss** (`orderLineItem.extensions.ldMensura`) in der Bestellung anzeigen, nur mit `ld_mensura.orders`, EK/DB nur zusätzlich mit `purchase` (KONZEPT 3b). Recht und serverseitiger Filter gibt es, eine Ansicht nicht. Lesen über DAL reicht. | M | nein | 1 |
| 2 | Kalkulation, Material, Lieferant | **Sammelfunktion „VK neu vorschlagen“** mit Vorschau und Bestätigung (KONZEPT 3.5). Heute nur „VK übernehmen“ je Preisfeld. Im Browser rechenbar (`service/margin.js`); für „alle Preise eines Lieferanten“ besser eine Admin-Route. | M | für Lieferant: ja | 2 |
| 3 | Kalkulation › Optionen | **Warnungen ergänzen** (3a Punkt 5): Staffelsprung (VK der höheren Staffel je Einheit teurer als die niedrigere), Option ohne Preis in einer Kalkulation, Pflichtgruppe ohne erlaubten Wert nach Bedingungen (`requires`/`excludes`). Die letzte braucht die Regel-Auswertung der Engine. | S (+M) | letzte: ja (`preset/validate` auch für Kalkulation/Profil im Admin) | 3 |
| 4 | Testrechner, Übersicht | C-Baustein **`lm-kpis`** wird noch genutzt (Übersicht „Kennzahlen“, Testrechner-Kacheln, Kern-Branch `kern/testrechner`). Entfällt mit Vorlage 2.0.0 (DESIGN 7.7, 9a.5). Ersatz: Kopfkarten-Kennzahlen `lm-header__stats` oder neues B-Muster in der Vorlage. Erst nach „Kern auf main“, mit dem Design-Projekt abstimmen. Dasselbe gilt für **`lm-tiles`** bei den Vorlagen „Neue Kalkulation“. | S | nein | 4 |
| 5 | Merkmale, Anwendungsfälle, Zubehörregeln | **Keine Masken** für `ld_mensura_feature` (+ Werte je Material/Optionswert/Profil), `ld_mensura_use_case` (+ Eignung 0–5) und `ld_mensura_accessory_rule` (v0.4.0, für den Produktberater). Neue Bereiche in `constants.js` + Routen, Listen und Detailseiten über `lm-entity-list`/`lm-detail-page`. | L | nein (Entities da); ACL-Rollen prüfen | 5 |
| 6 | Kalkulation › Format | Keine Pflege für **`fixedFormats`** (Formatmodus „feste Formate“/„beides“ ist wählbar, die Liste aber nicht) und für **`formula`** (eigene Formel). Festformate laufen heute über Optionsgruppen Typ `format`; klären, ob `fixedFormats` noch gebraucht wird. Formel erst, wenn der Ausdrucks-Parser steht (Fahrplan 4). | S / M | Formel: ja (Parser + Prüf-Route) | 6 |
| 7 | Alle Listen | **Massenpflege** (3a Punkt 6): Inline-Bearbeitung der Preise (heute `allow-inline-edit=false`), CSV-Import/-Export für Materialien und Optionspreise (Preistabellen haben schon CSV). Import mit Vorschau. | L | Import: ja (Admin-Route mit Prüfung und EK-Schutz) | 7 |
| 8 | Kalkulation, Material, Profil | **Shopware-Tags** zum Gruppieren und Filtern (KONZEPT 3.6 „Platten“, „Folien“ …). | M | ja (Tag-Zuordnung als Mapping-Tabellen) | 8 |
| 9 | Kalkulation (Neuanlage) | **Assistent** in `sw-modal` mit Schrittanzeige (3a Punkt 3, DESIGN 7.9). Heute Vorlagenkacheln über dem leeren Formular. Vorlagen „Banner mit Flächenstaffel“, „Etikett“, „Flyer mit Preistabelle“ prüfen. | M | nein | 9 |
| 10 | Detailseiten Material, Optionsgruppe | **Erklärkarten** fehlen auf der Detailseite (nur in der Liste); die „kleine Skizze des Ablaufs“ (3a Punkt 2) gibt es nur in der Übersicht. | S | nein | 10 |
| 11 | Optionsset, Material › Kalkulationen | **Leere Zustände** als `sw-empty-state` (Icon, ein Satz, ein Button) statt grauem Text („keine Gruppen“, „keiner Kalkulation zugeordnet“). | S | nein | 11 |
| 12 | Hilfetexte | 30 Hilfetexte ohne „z. B.“ (u. a. 15 in `logistics.*`, 6 in `calculation.detail.*`, 2 im Testrechner). 3a Punkt 1 verlangt ein Beispiel. Finden: Snippet-Schlüssel `help*` in `de-DE.json` ohne „z. B.“/„Beispiel“; de und en ergänzen. | S | nein | 12 |
| 13 | Rechte | `ld_mensura.settings` steuert noch nichts Sichtbares (Plugin-Einstellungen laufen über Shopware). Klären, ob Import/Export (Nr. 7) daran hängt. Kundengruppen-Aufschläge nur je Kalkulation; **globale Regeln** (ohne Kalkulation) haben keine Maske. | S | nein | 13 |
| 14 | Übersicht, Listen | Snippets der früheren Design-Varianten sind noch da (`ld-mensura.groups.*`, `general.viewTiles/viewList`, `*.list.minimumShort`, `option.list.valueCount`, `calculation.detail.group*`, `general.groupConnection`). Erst nach „Kern auf main“ entfernen, weil `kern/testrechner` dieselben Snippet-Dateien ändert. | S | nein | 14 |

## Für den Kern (nicht im Arbeitsplatz umsetzen)

- Nr. 3: Regelprüfung „Pflichtgruppe ohne Wert“ für Kalkulation/Profil als Admin-Route (gleiche Logik wie `preset/validate`).
- Nr. 2: Admin-Route „VK-Vorschlag für alle Preise eines Lieferanten“ (Vorschau + Übernahme, mit EK-Schutz).
- Nr. 6: Ausdrucks-Parser für `formula` + Prüf-Route; Entscheidung, ob `fixedFormats` bleibt.
- Nr. 7: CSV-Import für Materialien und Optionspreise (Prüfung, Vorschau, EK nur mit `purchase`).
- Nr. 8: Tag-Zuordnung (`ld_mensura_calculation_tag` usw.) mit Migration.
