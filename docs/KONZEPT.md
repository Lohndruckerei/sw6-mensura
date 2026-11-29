# Mensura – Konzept Kalkulation & Konfigurator

Stand: 07.11.2026 · Grundlage: Analyse des Comdatek-Konfigurators (connect.comdatek.de,
Produkt „Aluminiumverbundplatten“), eigene Anforderungen der Lohndruckerei.

## 1. Was der Kunde im Frontend tut (Vorbild Comdatek)

Konfiguration in 4 Schritten, Preis wird bei jeder Änderung live neu berechnet:

| Schritt | Eingabe | Beispiel Aluverbund |
|---|---|---|
| 1 Material | Auswahl | Aluverbund 3 mm / 4 mm / 6 mm / gebürstet (Bronze, Gold, Kupfer, Silber, Schwarz) |
| 2 Endformat | Breite × Höhe in mm (frei) | min. 100 × 100, max. 1500 × 3000 (Drehen erlaubt) |
| 3 Auflage | Anzahl Motive × Stück je Motiv | 1 × 1 |
| 4 Druck & Weiterverarbeitung | Optionsgruppen | Farbigkeit, Lochbohrungen, Schneiden, Veredelung |

Angezeigt werden: **Gesamtpreis**, **Preis je m²**, **Preis je Stück** (netto, zzgl. MwSt./Versand),
Materialeigenschaften (Gewicht/m², innen/außen, UV-beständig …) und eine Artikelnummer aus den
gewählten Werten (z. B. `124-29.1-57-3-134`).

Die Comdatek-Preis-API liefert zusätzlich `price_per_liter`, `price_per_kg`, `price_per_m`,
`discount` und `individual_prices` – die Engine dort kennt also auch Liter-, Kilo- und
Laufmeter-Artikel, Rabatte und kundenindividuelle Preise. Optionswerte haben dort außerdem
`width`/`height` (Formatzugabe in mm), `multiplier_width`/`multiplier_height` und `exclusions`
(Ausschlüsse); Produkte kennen `fixed_formats`, `print_positions`, `unfolded_format` (offenes Format).

## 2. Ermittelte Preisformel Aluverbund (Comdatek, netto)

Durch Variieren von Format, Menge und Optionen nachgerechnet – alle Stichproben stimmen auf den Cent:

```
Fläche je Stück [m²] = Breite [mm] × Höhe [mm] / 1.000.000          (exakt, ohne Rundung)
Satz je m²          = Materialpreis/m² + Σ Optionsaufschläge/m²
Stückpreis          = Satz je m² × Fläche + Grundpreis/Stk (0,50 €) + Σ Optionsaufschläge/Stk
Menge               = Motive × Stück je Motiv
Gesamtpreis         = max(Mindestauftragswert 12,50 €, Stückpreis × Menge)
```

Beispiel 1000 × 500 mm, 3 mm, 4/4, Lochbohrung, Konturschnitt, Anti-Graffiti beidseitig, 10 Stk:
(29 + 9 + 2 + 29) €/m² × 0,5 m² + 0,50 € + 0,30 € = 35,30 €/Stk → **353,00 €**.

**Materialpreise je m²:** 3 mm 29,00 · 4 mm 32,00 · 6 mm 50,00 · gebürstet Bronze/Gold/Kupfer/Silber 63,00 ·
gebürstet Schwarz 58,89

**Optionsaufschläge** (unabhängig vom Material):

| Gruppe | Wert | Aufschlag |
|---|---|---|
| Farbigkeit | 4/0 einseitig | ± 0 |
| | 4/4 beidseitig | + 9,00 €/m² |
| | 0/0 unbedruckt | − 8,00 €/m² (Abschlag!) |
| Lochbohrungen | Nein / Ja | 0 / + 0,30 €/Stk |
| Schneiden | rechteckig / Konturschnitt | 0 / + 2,00 €/m² |
| Veredelung | UV-Lack 4/0 glänzend / 4/4 glänzend | + 6,00 / + 12,00 €/m² |
| | UV-Lack 4/0 matt / 4/4 matt | + 6,25 / + 12,75 €/m² |
| | Laminat matt oder glänzend 1-seitig / 2-seitig | + 8,00 / + 15,00 €/m² |
| | Anti-Graffiti-Laminat 1-seitig / 2-seitig | + 15,00 / + 29,00 €/m² |

**Beobachtungen:** keine Mengenstaffel (29,00 €/m² auch bei 500 m²), keine Einrichtungskosten je Motiv
(2 Motive × 1 = 1 Motiv × 2), keine Mindestfläche je Stück (100 × 100 mm × 100 Stk = 0,79 €/Stk),
Mindestpreis gilt **je Position**, nicht je Stück. Formate werden bei Bedarf gedreht (1600 × 1000 ist erlaubt).

## 2a. Comdatek-Einkaufspreisliste 2026 (Excel der Lohndruckerei)

Quelle: `Verwaltung/kalkulation/comdatek_preise_Lohndruckerei_2026.xlsx` – das sind **Einkaufspreise**
der Lohndruckerei (z. B. Alu 3 mm 26 €/m² EK ggü. 29 €/m² im Comdatek-Shop; 4/4 +6 EK ggü. +9).
Das Verhältnis ist nicht einheitlich (×1,12 bis ×2) → EK und VK müssen getrennt pflegbar sein.

| Blatt / Produktgruppe | Berechnungsart | Neu ggü. Aluverbund-Beispiel |
|---|---|---|
| Schilder & Platten: Aluverbund, Acryl, Hartschaum (2 Gruppen), Hart-PVC/Polystyrol, Hohlkammer, Displaykarton/DISPA, Re-Board, Stadur | €/m² Material + €/m² Optionen + €/Stk Schnitt/Bohrung, Mindestpreis je Gruppe (9,80 / 12,50 / 15,00 €) | Ein Optionswert hat **mehrere Preisanteile zugleich** (Konturschnitt Alu: 3 €/m² **und** 0,50 €/Stk); **gleiche Option, anderer Preis je Materialgruppe** (4/4: Alu +6, Hartschaum 5–10 mm +8, Hohlkammer +3); **rechteckiger Zuschnitt kostet je Stück** (0,05–0,35 €); Mindestpreis hängt an der Gruppe |
| Kaschierte Platten (Orajet 3551 + Laminat) | Trägerplatte €/m² + Druck 4/0 €/m² (15) + Schnitt €/Stk, Mindestpreis 15 € | Druck ist eigener Preisbaustein, Träger ist das „Material“ |
| Signicolor-Aluminium | nur Überschrift, Mindestpreis 12,50 € | Werte fehlen noch |
| Banner: PVC 510 g, Mesh 300 g | €/m² nach **Staffel über die Gesamtfläche** (ab 0/10/25/50/100/200 m²), Konfektion €/m² (Saum + Ösen 1 €, Hohlsaum 3 €, Keder 3 €) | Flächenstaffel |
| Banner: Blockout 610 g | €/m² je nach **Fläche je Stück** („U 1 qm“ 7,50 / „Ü 1 qm“ 6,50), zweiseitig +5 €/m² | Staffel nach Stückfläche |
| Banner: Textil Greyback, PVC-Linoleum-Boden | €/m² fest, Konturschnitt €/m² | – |
| Textilbanner: Auflicht, Blockout, Pro-Light | €/m² nach Flächenstaffel (ab 1/10/50 m²), Saum/Hohlsaum €/m², **Flauschband/Gummilippe €/lfm** | Preis je laufendem Meter (Umfang) |

**Entscheidungen (geklärt am 07.11.2026):**
- **Flächenstaffel je Position:** Fläche × Menge einer Konfiguration (5 Banner à 3 m² = 15 m² → „ab 10 m²“).
  Andere Positionen im Warenkorb zählen nicht mit.
- **Mindestpreis je Position:** jede Konfiguration kostet mindestens den Mindestpreis, wie im Comdatek-Shop.
- **Banner-Konfektion (Saum + Ösen, Hohlsaum, Keder):** laut Comdatek-Shop je m² (siehe 2b). Beide Preisanteile
  (je m² und je lfm Umfang) bleiben möglich, z. B. für Gummilippe/Flauschband je lfm.
- **EK und VK werden getrennt gepflegt**, dazu ein **Margenrechner** (siehe 3.5). Bei Comdatek liegt die Marge
  meist bei 20–30 %; bei anderen Lieferanten kann der VK anders entstehen.

**Folgerungen fürs Datenmodell** (unten eingearbeitet):
1. Jeder Preis hat ein **EK**- und ein **VK**-Feld, beide selbst gepflegt; der Margenrechner hilft beim Ausfüllen.
   Testrechner und Listen zeigen die Marge. Damit liegen auch die Einkaufspreise, die der LieferLotse bewusst
   nicht führt, in Mensura.
2. Optionswerte bekommen **Preisanteile** (beliebig kombinierbar: €/m², €/Stk, €/lfm, pauschal, %) statt einer einzigen Preisart.
3. Optionen sind eine wiederverwendbare Bibliothek (Name, Werte); **Preise werden je Kalkulation** gepflegt,
   optional je Material überschrieben.
4. Staffelbasis zusätzlich **Fläche je Stück**.
5. Mindestpreis auch am Material (überschreibt die Kalkulation).

## 2b. Weitere Entscheidungen (07.11.2026)

- **Nur B2B, immer netto.** Basis-VK = Kundengruppe **Wiederverkäufer**. Andere Gruppen bekommen einen
  Aufschlag in %, z. B. **Gewerbe** +10 bis 15 %. Gewerbe gilt auch für nicht eingeloggte Besucher und für Konten ohne
  Wiederverkäufer-Freischaltung. Dafür wird in Shopware die Standard-Kundengruppe des Verkaufskanals auf
  Gewerbe gestellt. Umgesetzt in `ld_mensura_customer_group_rule` (global oder je Kalkulation).
- **Produktions- und Lieferzeit** wählt der Kunde je Position, als Aufschlag (Optionsgruppe `type = delivery`,
  Werte mit Werktagen). Offen ist, ob eine Wahl **je Lieferant** für alle seine Positionen gelten soll. Dafür hat die Gruppe
  `scope = position | supplier`, durchgesetzt wird es später im Warenkorb. Mensura errechnet daraus `ldDeliveryDate` für den LieferLotse.
- **Produkte:** beides möglich. Ein allgemeines Produkt („Plattendirektdruck“, alle Materialien) oder ein Produkt je
  Material. **Abhängigkeiten:** Optionen gelten je Material (Material A → Veredelung A + B, Material B → C + D)
  und können andere Optionen voraussetzen oder ausschließen.
- **Motive und Druckdaten:** z. B. 20 Motive à 1 Stück. Hochladen ist schon im Konfigurator möglich; weitere Wege
  (Kundenkonto, Link) bleiben offen. Prüfung und Freigabe (Auflösung, Stückzahl, Format, Beschnitt) übernimmt ein eigenes
  Plugin. Mensura reserviert dafür `artwork` im Schnappschuss und im Payload.
- **LieferLotse und künftige Plugins:** siehe [INTEGRATION.md](INTEGRATION.md).
- **Banner-Konfektion je m²** (Comdatek-VK geprüft: gleicher Aufschlag bei 3×3, 9×1 und 4,5×2 m).
- Weitere Rechenarten (Flächenstaffel, Preistabellen für Flyer/Broschüren, Festformate, Seiten) und die daraus
  folgenden Erweiterungen des Datenmodells: [PRODUKTBEISPIELE.md](PRODUKTBEISPIELE.md).

## 3. Kalkulationsfelder (Datenmodell)

**Umgesetzt in v0.2.0** (Migration `Migration1794120000CreateMensuraTables`, alle Preise netto als EK/VK):

| Tabelle | Inhalt |
|---|---|
| `ld_mensura_calculation` | Rechenvorlage: Einheit, Format (Grenzen, feste Formate, Drehen), Mindestfläche/Rundung, Grundpreise als Preisanteile, Mindestpreis EK/VK, Staffelbasis + Staffeln, Formel, VK-Regel + Margenkorridor, Lieferant + Lieferantencodes |
| `ld_mensura_calculation_material` | Kalkulation ↔ Material (n:m) |
| `ld_mensura_material` (+ `_translation`) | Preis je Einheit EK/VK, eigener Mindestpreis/Staffel, Rohformat, Max.-Format, Gewicht, Eigenschaften, Lieferant + Codes, Bild |
| `ld_mensura_option_group` (+ `_translation`) | Optionsgruppe: Typ (`standard`/`delivery`), Geltung (`position`/`supplier`), Darstellung, Pflicht |
| `ld_mensura_option_value` (+ `_translation`) | Wert: Kürzel, Formatzugabe/-faktor, Werktage, Ausschlüsse, Lieferantencodes, Bild |
| `ld_mensura_calculation_option_value` | Wert in einer Kalkulation, optional je Material: Preisanteile EK/VK, Staffeln, Bedingungen (`requires`/`excludes`), Standardwert |
| `ld_mensura_customer_group_rule` | VK-Aufschlag % je Kundengruppe, global oder je Kalkulation |
| `ld_mensura_product_calculation` | Produkt ↔ Kalkulation (`product.extensions.ldMensura`), festes Material, eingeschränkte Auswahl, Vorbelegung. **Wird in v0.3.0 durch Produktprofile ersetzt** (3.6), weil Spezialprodukte Materialien aus mehreren Kalkulationen brauchen |
| `ld_mensura_order_line_item` | Rechenweg-Schnappschuss je Bestellposition (`orderLineItem.extensions.ldMensura`), nur Admin-API |

**Ergänzt in v0.4.0** (Migration `Migration1794140000PriceTablesDeliveryAdvisor`):

| Tabelle / Feld | Inhalt |
|---|---|
| `ld_mensura_price_table` (+ `_row`) | Preistabelle je Kalkulation: Schlüssel Material (optional) + Optionswerte, Art `piece`/`total`, Zeilen Auflage → EK/VK |
| Kalkulation `setupPricePurchase`/`setupPriceSale`, `quantitySteps` | Einrichtepauschale je Position; Zeilen der Preismatrix |
| Optionswert `availability`, Übersetzung `badges` | Lieferzeit-Verfügbarkeit `{maxQuantity, maxArea, materialIds}`; Badges |
| Material-Übersetzung `badges` | Badges für Kacheln, z. B. „außen“, „Bestseller“ |
| Produktprofil `layout`, `quantitySteps` | Darstellung `compact`/`guided` (leer = Plugin-Einstellung), eigene Mengenstufen |
| `ld_mensura_feature` (+ `_translation`, `ld_mensura_feature_value`) | Merkmal-Katalog und Werte je Material/Optionswert/Profil (`value` als `{"value": …}`) |
| `ld_mensura_use_case` (+ `_translation`, `_assignment`) | Anwendungsfälle mit Eignung 0–5 und Vorbelegung je Profil/Material |
| `ld_mensura_accessory_rule` (+ `_translation`) | Zubehörregeln: Auslöser → Shopware-Produkt, Mengenregel, empfohlen/erforderlich, Begründung |
| Plugin-Einstellungen | `storefrontLayout`, `allowLayoutSwitch`, `layoutTestShare`, `orderCutoff`, `workingDays`, `holidays` |

Die folgenden Unterabschnitte beschreiben die fachliche Bedeutung der Felder.

Ziel: Jeder Artikel hängt an einer **Kalkulation** (Rechenvorlage). Die Standardformel deckt Platten und
Folien ab; jede Kalkulation kann einzelne Bausteine an- und abschalten oder eine **eigene Formel** nutzen.
Tabellen-/Entity-Präfix: `ld_mensura_`.

### 3.1 Kalkulation (`ld_mensura_calculation`)
| Feld | Zweck |
|---|---|
| Name, technischer Name, aktiv | |
| Mengeneinheit | `piece`, `area` (m²), `length` (lfm), `weight` (kg), `volume` (l) |
| Formatmodus | frei / feste Formate / beides; Liste fester Formate |
| Breite/Höhe min/max (mm), Drehen erlaubt | Formatprüfung |
| Mindestfläche je Stück (m²), Flächenrundung (auf x m² aufrunden) | z. B. Folien „mind. 0,25 m²“ |
| Grundpreis je Stück, je Motiv, je Auftrag (Rüstkosten) | |
| Mindestpreis je Position | Comdatek: 12,50 € |
| Staffelbasis | keine / Stückzahl / Gesamtfläche / Fläche je Stück / Gesamtpreis |
| VK-Regel (Vorgabe für den Margenrechner) | Zielmarge %, Aufschlag %, Faktor oder frei (siehe 3.5) |
| Preisfaktor (Aufschlag %) und Endpreis-Rundung | z. B. auf 0,05 € |
| Max. Motive, max. Menge | |
| Formel (optional) | eigener Ausdruck statt Standardformel |

### 3.2 Material (`ld_mensura_material`)
Name, Beschreibung, Bild, Kürzel (für Artikelnummer), **Preis je Einheit** (meist €/m², EK und VK),
eigener Mindestpreis (optional), eigene Staffeln, Lieferant (optional, Verweis auf LieferLotse ohne harte Abhängigkeit), Rohformat/Plattengröße (z. B. 1500 × 3050 – später für Nutzen-/Verschnittberechnung),
Max.-Format (falls kleiner als Kalkulation), Eigenschaften (Gewicht/m², innen/außen, UV, Brandschutz …),
Zuordnung zu Kalkulationen (n:m).

### 3.3 Optionsgruppe (`ld_mensura_option_group`) und Optionswert (`ld_mensura_option_value`)
Gruppe: Name, Darstellung (Auswahlliste, Kacheln mit Bild, Radio, Checkbox, Zahlenfeld), Pflicht, Position,
Hilfetext, Zuordnung zu Kalkulationen.

Wert: Name, Kürzel, Standardwert, Bild. Gruppen und Werte sind eine wiederverwendbare Bibliothek;
die **Preise** hängen an der Zuordnung *Kalkulation × Optionswert* (optional je Material überschrieben)
und bestehen aus einem oder mehreren **Preisanteilen** (je EK und VK), z. B. Konturschnitt = 3 €/m² + 0,50 €/Stk:

| Preisanteil | Wirkung |
|---|---|
| `per_area` | € je m² (auch negativ, z. B. „unbedruckt“) |
| `per_piece` | € je Stück |
| `per_motif` | € je Motiv |
| `per_order` | pauschal je Position |
| `per_perimeter` | € je lfm Umfang (z. B. Kantenschutz, Hohlsaum) |
| `percent` | % auf Zwischensumme |
| `factor` | Multiplikator auf Satz je m² |

Dazu: Formatzugabe Breite/Höhe in mm (z. B. Hohlsaum, Beschnitt) mit Multiplikator, **Ausschlüsse**
(Wert X nicht mit Wert Y), Preis je Material abweichend (optional), eigene Staffeln.

### 3.4 Staffel (`ld_mensura_price_tier`)
Gehört zu Kalkulation, Material oder Optionswert. Felder: ab Menge (Stück, Gesamt-m² oder m² je Stück –
je Staffelbasis), Wert als **Preis** (ersetzt, EK/VK) oder **Rabatt %**.
Beispiele: PVC-Banner ab 0/10/25/50/100/200 m² Gesamtfläche; Blockout unter/über 1 m² je Stück.

### 3.5 Margenrechner (EK → VK)
EK und VK sind getrennte Felder; gespeichert wird immer, was im VK-Feld steht. Der Margenrechner
schlägt den VK nur vor, er rechnet nicht still im Hintergrund.

- **VK-Regel** je Kalkulation (optional je Material oder Lieferant überschreibbar):
  | Regel | VK-Vorschlag | Beispiel EK 26,00 € |
  |---|---|---|
  | Zielmarge % (auf den VK) | EK ÷ (1 − Marge) | 25 % → 34,67 € |
  | Aufschlag % (auf den EK) | EK × (1 + Aufschlag) | 25 % → 32,50 € |
  | Faktor | EK × Faktor | 1,3 → 33,80 € |
  | frei | kein Vorschlag, VK wird von Hand gepflegt | – |
- Optional **Rundung** des Vorschlags (z. B. auf 0,10 € oder auf ,50/,90).
- Neben jedem Preis zeigt die Administration **Marge % und Aufschlag %** in Farbe: grün im Zielkorridor,
  gelb darunter, rot bei VK ≤ EK. Der Korridor ist je VK-Regel einstellbar, für Comdatek als Vorgabe 20–30 %.
- **Sammelfunktion** „VK neu vorschlagen“ für eine Kalkulation, ein Material oder alle Preise eines Lieferanten.
  Die Änderungen werden als Vorschau gezeigt und erst nach Bestätigung übernommen.
- Wichtig: Marge (auf den VK) und Aufschlag (auf den EK) sind verschiedene Zahlen (25 % Marge = 33,3 % Aufschlag),
  daher werden immer beide angezeigt.
- Der Testrechner zeigt für eine Beispielkonfiguration EK gesamt, VK gesamt, Deckungsbeitrag in € und die Marge in %.
  Bei einer Position mit Mindestpreis ist die Marge oft deutlich höher; das wird dort sichtbar.

### 3.6 Produktprofile: allgemeine und spezielle Produkte

**Grundidee: Kalkulationen rechnen, Produkte wählen aus.** Preise, Optionen und Abhängigkeiten werden nur
einmal gepflegt, in der Kalkulation je Materialgruppe (Aluverbund, Hartschaum, Acryl …). Ein Shopware-Produkt
bekommt ein **Produktprofil**, das daraus auswählt und einschränkt. Es erweitert nie: Was die Kalkulation nicht
kann, kann auch kein Produkt. So bleiben Preise an einer Stelle gepflegt.

| Produkt | Profil |
|---|---|
| **Plattendirektdruck** (allgemein) | alle Materialien aus den Kalkulationen Aluverbund, Hartschaum, Acryl, PVC …, alle Optionen |
| **Aluverbundplatten** | alle Materialien der Kalkulation Aluverbund, alle Optionen |
| **Alu 3 mm** | festes Material (Schritt „Material“ entfällt) |
| **Duschrückwände** (speziell) | nur Hartschaum 5 mm, Aluverbund 3 mm, Acryl 5 mm (aus drei Kalkulationen); Laminat **fest** „Glaslaminat“; Lochbohrung **ausgeblendet** (= Nein); Schnitt nur rechteckig; Format max. 1.500 × 2.550 mm |

Tabellen (ersetzen `ld_mensura_product_calculation` aus v0.2.0, die noch keine Daten enthält):

| Tabelle | Inhalt |
|---|---|
| `ld_mensura_product_profile` | 1:1 zum Produkt (`product.extensions.ldMensura`): Art (`general`/`special`, nur zur Übersicht), Formatgrenzen enger als die Kalkulation, Mindestmenge/-preis, Preisaufschlag des Produkts (% und/oder €/m², z. B. Spezialprodukt +10 %), Vorbelegung, Schritte/Texte im Konfigurator, Vorlage (`templateProfileId`) |
| `ld_mensura_product_profile_material` | erlaubte Materialien **über Kalkulationen hinweg**: Kalkulation + Material (oder „alle Materialien der Kalkulation“), Reihenfolge, Anzeigename im Produkt, Aufschlag je Material |
| `ld_mensura_product_profile_option` | Regel je Optionsgruppe, optional nur für ein Material: Modus `inherit` (alles aus der Kalkulation) / `restrict` (nur diese Werte) / `fixed` (ein Wert, Gruppe nur als Info sichtbar) / `hidden` (Gruppe entfällt, fester Wert wird trotzdem berechnet und an den Lieferanten übermittelt), erlaubte Werte, Standardwert, Anzeigename, Reihenfolge |

**Welche Kalkulation rechnet?** Die des gewählten Materials. Wechselt der Kunde bei den Duschrückwänden von
Hartschaum auf Acryl, gelten sofort die Acryl-Preise, -Optionen und -Formatgrenzen. Das Profil schränkt sie
weiter ein. Optionsgruppen gibt es nur einmal in der Bibliothek, deshalb kann eine Regel wie „Laminat fest Glaslaminat“
für alle drei Materialien gleichzeitig gelten.

**Reihenfolge der Regeln:** Kalkulation (Grundmenge und Abhängigkeiten je Material) → Profil des Produkts →
Bedingungen der gewählten Werte (`requires`/`excludes`). Bleibt in einer Pflichtgruppe kein Wert übrig, ist die
Kombination nicht bestellbar. Die Administration warnt beim Speichern des Profils, und der Konfigurator bietet sie nicht an.

**Kategorisierung:** Die Kategorien im Shop sind normale Shopware-Kategorien. Ein Produkt kann in vielen Kategorien stehen
(„Plattendirektdruck“, „Küche & Bad“, „Gastronomie“). Mensura erfindet hier nichts Eigenes. In der Administration
lassen sich Kalkulationen, Materialien und Profile zusätzlich mit **Shopware-Tags** gruppieren und filtern
(z. B. „Platten“, „Folien“, „Banner“, „Papier“). Neue Spezialprodukte entstehen schnell durch **„Profil kopieren“**
aus einer Vorlage.

Warenkorb: normale Produktposition mit Konfiguration im Payload, Preis über CartProcessor (siehe INTEGRATION.md).

### 3.7 Optionssets: der Konfigurationsfluss (umgesetzt in v0.3.0)

Ein **Optionsset** (`ld_mensura_option_set` + `ld_mensura_option_set_group`) ist eine geordnete Folge von
Optionsgruppen, also ein Konfigurationsschritt. Welche Gruppen der Kunde sieht, ergibt sich aus den aktiven Sets:

```
Start-Set der Kalkulation  →  Folge-Set des gewählten Materials  →  Folge-Sets der gewählten Optionswerte (rekursiv)
z. B. „Grundlagen“ (Farbigkeit)  →  Aluverbund: „Plattenveredelung“ (Laminat, Lochbohrung, Schnitt)
                                 →  Wert „Kaschierung auf Alu“: „Alu-Weiterverarbeitung“
```

- Nicht relevante Gruppen verschwinden, weil sie in keinem aktiven Set stehen. Das Produktprofil kann zusätzlich
  einschränken, festlegen oder ausblenden (3.6).
- **Frühere Wahl ändern (z. B. Aluverbund → Acryl):**
  - **Format, Menge und Motive bleiben erhalten.**
  - **Gruppen, die auch im neuen Set vorkommen, behalten ihren Wert,** solange er dort erlaubt ist. Optionsgruppen sind eine
    gemeinsame Bibliothek, deshalb ist „Laminat“ bei Alu und Acryl dieselbe Gruppe. Andernfalls gilt der Standardwert:
    **immer der günstigste erlaubte Wert des Materials** (Entscheidung 08.11.2026; Vertrag `materials[].defaults`).
  - Gruppen, die wegfallen, werden aus der Konfiguration entfernt. Kehrt der Kunde zurück, wird die frühere Wahl
    wiederhergestellt, solange er die Seite nicht verlassen hat.
  - **Grenzen des neuen Materials** (z. B. Acryl max. 2.000 mm Höhe): Der Wert wird **nicht still verändert**. Das Feld
    wird markiert und mit einem Hinweis versehen („Acryl 5 mm: max. 2.000 mm“), dazu gibt es die Schaltfläche „Auf 2.000 mm setzen“.
    Bis zur Korrektur gibt es keinen Preis und kein „In den Warenkorb“.
  - Der Kunde sieht kurz, was sich durch den Wechsel geändert hat (z. B. „Lochbohrung entfällt bei Acryl“).
- Die Engine prüft dieselben Regeln serverseitig. Der Warenkorb nimmt nur gültige Konfigurationen an.

Weitere Felder in v0.3.0: Kalkulation `motifMode` (`multiply`/`split`), `tierScope` (`total`/`per_motif`),
`bestPriceMode` (`none`/`hint`/`apply`), Material `priceComponents` (z. B. 0,20 €/Stk), Optionsgruppe Typ
`format` mit Werten `width`/`height` (Festformate wie DIN A0–A2).

## 3a. Bedienung: intuitiv und mit Hilfe-Texten (verbindlich für alle Oberflächen)

Der Funktionsumfang ist groß. Die Bedienung muss trotzdem ohne Schulung gehen:

1. **Hilfetext an jedem Feld** (de/en), in Alltagssprache und mit Beispiel aus dem Druckalltag, z. B. „Mindestpreis:
   Eine Position kostet nie weniger, z. B. 12,50 € bei Aluverbund, auch wenn nur ein kleines Schild bestellt wird.“
2. **Erklärkarten** für die Grundbegriffe (Kalkulation, Material, Optionsgruppe, Optionsset, Produktprofil) oben auf der
   jeweiligen Seite, einklappbar, mit einer kleinen Skizze des Ablaufs.
3. **Assistenten statt leerer Formulare**: „Neue Kalkulation“ fragt Schritt für Schritt (Was wird verkauft? Wie wird
   gerechnet: Fläche, Stück, Tabelle? Mindestpreis? Staffel?). Vorlagen gibt es z. B. für „Platte wie Aluverbund“, „Banner mit
   Flächenstaffel“, „Etikett“ und „Flyer mit Preistabelle“.
4. **Live-Vorschau**: Neben jeder Kalkulation bzw. jedem Profil steht der Konfigurator so, wie ihn der Kunde sieht, mit Testrechner
   und Rechenweg Zeile für Zeile (EK, VK, Marge).
5. **Warnungen beim Speichern** statt Fehlern im Shop: Pflichtgruppe ohne Wert, VK ≤ EK, Staffelsprung, Material ohne Preis,
   Option ohne Preis in einer Kalkulation, Profil ohne gültiges Material.
6. **Wenig Klicks für Massenpflege**: Tabellenansicht mit Inline-Bearbeitung für Preise, Kopieren von Kalkulationen und
   Profilen, CSV-Import/-Export.
7. Die Designs A/B/C gelten auch hier. Fachbegriffe werden konsequent gleich benannt.

## 3c. Zwei Konfigurator-Varianten im Shop (zum Testen)

Beide Varianten nutzen **dieselben Daten, dieselbe Preis-Engine und dieselbe Store-API**. Es ändert sich nur die
Darstellung. Optionssets, Produktprofile, Abhängigkeiten und das Verhalten beim Materialwechsel (3.7) gelten in beiden gleich.

| | **Kompakt** (Vorbild Comdatek) | **Geführt** (Vorbild flyeralarm) |
|---|---|---|
| Für wen | Stammkunden und Profis, die wissen, was sie wollen | Neukunden, Gelegenheitskäufer, Beratungsbedarf |
| Aufbau | **eine Seite**, nummerierte Abschnitte untereinander: 1 Material · 2 Format & Auflage (Breite × Höhe, Motive × Stück, Gesamtfläche) · 3 Druck & Weiterverarbeitung | **Reiter je Schritt**: Material · Format & Stückzahl · je Optionsgruppe (aus den Optionssets) · Lieferzeit; nach jeder Wahl automatisch weiter, rechts „Ihr Produkt“ |
| Optionen | Auswahllisten, kurze Hilfe-Symbole; nicht relevante Gruppen verschwinden | Kacheln mit Bild, Kurzinfo, Badges; Infotexte ausklappbar |
| Menge | **zusammen mit dem Format** (Stück und Motive) – daraus ergibt sich früh die Gesamtfläche Breite × Höhe × Stück, auf der die folgenden flächenbezogenen Optionen rechnen (Entscheidung 07.11.2026) | wie kompakt im Format-Schritt; Preismatrix Menge × Lieferzeit nur noch zum Vergleichen (Klick übernimmt beides) |
| Lieferzeit | Auswahlliste mit Datum und Aufschlag | eigener letzter Schritt: Kacheln mit Datum und Aufschlag |
| Preis | live, unten bzw. rechts: Gesamt, je Stück, je m² (netto) | live in der Zusammenfassung und in der Matrix |
| Tastatur | durchgehend per Tastatur bedienbar (Tab, Eingaben), Formatfelder vorne | Mausbedienung im Vordergrund |
| Wiederbestellen | „Konfiguration übernehmen“ aus früheren Bestellungen | wie kompakt |

**Umschalten und Testen**
- Plugin-Einstellung „Standard-Darstellung im Shop“ (kompakt/geführt), dazu je **Produktprofil** überschreibbar
  (z. B. Duschrückwände geführt, Aluverbund kompakt).
- Optional darf der Kunde selbst umschalten („Kompaktansicht“ / „Geführt“). Seine Wahl wird im Kundenkonto gespeichert und
  bei Gästen in einem funktionalen Cookie.
- **Testbetrieb:** Ein Anteil der neuen Besucher bekommt zufällig die andere Variante. Gemessen wird nur mit Einwilligung:
  Konfigurator geöffnet, Preis gesehen, in den Warenkorb, bestellt, Abbruchschritt. Ausgewertet wird je Variante in der
  Administration (Übersicht).
- Technisch: Store-API und Konfigurationsschema sind für beide gleich. Die Varianten sind zwei Storefront-Komponenten
  (Twig + JS-Plugin) auf demselben Zustandsmodell. Ein Wechsel der Variante behält die aktuelle Konfiguration.

**Bewusst nicht übernommen:** die Art von wir-machen-druck (tiefe Kategoriebäume, Kombi-Dropdowns, Preis erst nach
„Berechnen“). Sie ist in der Praxis zu komplex. Die heutige Seite von lohndruckerei.eu ist kein Vorbild. Vorbild für „kompakt“ ist Comdatek.

Datenmodell (v0.4.0): Feld `layout` am Produktprofil (`compact`/`guided`/leer = Standard) und Plugin-Einstellungen
`storefrontLayout`, `allowLayoutSwitch`, `layoutTestShare` (%).

**Anzeige-Schalter** (Freigabe 07.11.2026, „Fokus auf den Gesamtpreis, nicht auf den Aufpreis“): Plugin-Einstellungen
`showPriceHints`, `showArea`, `showPerSqm`, `showPerPiece`, `showFromPrice` (Standard: alles anzeigen), je Produktprofil
überschreibbar (`display`), dazu je Optionsgruppe `showPriceHint` (Aufpreise der Werte ausblenden). Die Store-API liefert sie
im Konfigurator (`display`, `groups[].showPriceHint`); der Preis selbst wird unverändert berechnet.

## 3b. Benutzerrechte je Rolle (für alle Plugins der Familie)

Alle Plugins (LieferLotse, Mensura, künftige) melden ihre Rechte bei der **Shopware-Rollenverwaltung** an
(Einstellungen → Benutzer & Rechte → Rollen). Dort werden Rollen wie *Buchhaltung, Vertrieb, Chef, Admin* je Plugin und
Bereich freigegeben. Menüpunkte, Reiter und Schaltflächen ohne Recht werden ausgeblendet, und die API lehnt solche Zugriffe ab.

Geplante Rechte für Mensura (heute gibt es `ld_mensura` mit Ansehen/Bearbeiten/Anlegen/Löschen):

| Recht | Inhalt | typisch für |
|---|---|---|
| `ld_mensura.catalog` | Kalkulationen, Materialien, Optionen, Sets ansehen/pflegen (nur VK) | Vertrieb (ansehen), Produktmanagement (pflegen) |
| `ld_mensura.profiles` | Produktprofile pflegen | Produktmanagement, Shop-Pflege |
| `ld_mensura.purchase` | **Einkaufspreise, Margen, Deckungsbeitrag** sehen und pflegen, Margenrechner | Chef, Buchhaltung, Einkauf |
| `ld_mensura.customer_groups` | Kundengruppen-Aufschläge | Chef, Vertrieb (Leitung) |
| `ld_mensura.orders` | Rechenweg-Schnappschuss in Bestellungen (mit EK nur zusammen mit `purchase`) | Buchhaltung, Auftragsbearbeitung |
| `ld_mensura.settings` | Plugin-Einstellungen, Import/Export | Admin |

**Wichtig:** EK-Felder liegen heute in denselben Datensätzen wie die VK-Felder (`pricePurchase`, `purchase` in
den Preisanteilen). Damit eine Rolle ohne `ld_mensura.purchase` sie auch über die API nicht sieht und nicht ändert, filtert ein
serverseitiger Schutz die EK-Werte beim Lesen heraus und weist Schreibzugriffe darauf ab. LieferLotse und spätere Plugins
(Auftragsverwaltung, Rechnung, Buchhaltung) folgen demselben Muster.

**Umsetzung (v0.4.0, Admin-Schritt 6):**
- Rollenverwaltung: Raster „Mensura – Katalog“ = Schlüssel `ld_mensura` mit Ansehen/Bearbeiten/Anlegen/Löschen (entspricht
  `ld_mensura.catalog`, Name beibehalten wegen bestehender Rollen); zusätzliche Rechte `ld_mensura.profiles`, `.purchase`,
  `.customer_groups`, `.orders`, `.settings` unter „Zusätzliche Berechtigungen“. Produktprofile und Kundengruppen-Aufschläge sind
  mit dem Katalog nur lesbar; Bestell-Schnappschüsse nur mit `orders`.
- `Service\Security\PurchaseProtectionSubscriber` (Regeln in `PurchaseFieldGuard`) gilt für Benutzer und Integrationen der
  Admin-API ohne Admin-Rolle und ohne `ld_mensura.purchase`; Shop, Warenkorb und Systemprozesse sind nicht betroffen.
  - Lesen: `pricePurchase`, `minimumPricePurchase`, `setupPricePurchase`, `purchaseTotal` = null; in `priceComponents` `purchase`
    = null, in `tiers` die EK-Seite entfernt, im Schnappschuss `breakdown.purchase` und `contributionMargin` entfernt
    (Material, Kalkulation, Optionszuordnung, Preistabellenzeile, Schnappschuss).
  - Suchen: Filtern, Sortieren und Aggregieren über EK-Felder → HTTP 403 `LD_MENSURA__PURCHASE_ACCESS_DENIED`.
  - Schreiben: EK-Feld ändern → 403; bei Preisanteilen und Staffeln wird der EK-Teil aus dem gespeicherten Stand übernommen
    (VK-Änderung löscht keinen EK); Neuanlagen ohne Recht (auch Kopien) übernehmen keinen EK.
  - Testrechner: rechnet intern mit EK, liefert EK-Rechenweg und Deckungsbeitrag nur mit Recht.
- Oberfläche: EK-Felder, Margen und DB nur mit `purchase`; Reiter „Kundengruppen“ nur mit `customer_groups`; Profile bearbeiten
  nur mit `profiles` + Produkte bearbeiten (sonst Hinweis „Nur ansehen“); Bestellkennzahlen der Übersicht nur mit `orders`.
- Geprüft: Unit-Test `tests/Backend/PurchaseFieldGuardTest.php` (check-all) und im laufenden Shop
  `tests/Backend/Shop/purchase-protection.php` (zwei Test-Integrationen ohne/mit Recht, 14 Prüfungen).

## 4. Standardformel (Engine)

```
B, H           = Endformat + Formatzugaben der Optionen (mm), ggf. gedreht
Fläche         = max(Mindestfläche, aufrunden(B × H / 1e6 × Menge, Flächenrundung)) ÷ Menge   (je Position, Standard;
                 bei areaScope = piece wie bisher je Stück)
Umfang         = 2 × (B + H) / 1000
Menge          = Motive × Stück je Motiv
Satz/m²        = (Materialpreis[Staffel] + Σ per_area) × Π factor
Stückpreis     = Satz/m² × Fläche + Grundpreis/Stk + Σ per_piece + Umfang × Σ per_perimeter
Zwischensumme  = Stückpreis × Menge + Motive × (Grundpreis/Motiv + Σ per_motif) + Rüstkosten + Σ per_order
Zwischensumme  = Zwischensumme × (1 − Staffelrabatt) × (1 + Σ percent) × (1 + Preisfaktor)
Gesamt         = runden(max(Mindestpreis, Zwischensumme))
```

Die Engine rechnet dieselbe Formel zweimal – mit VK-Werten (Kundenpreis) und mit EK-Werten
(Einkauf) – und liefert den Rechenweg samt Deckungsbeitrag. Alle Preisanteile (per_area, per_piece …)
kommen aus Material, Kalkulation und den gewählten Optionswerten, jeweils nach Staffel aufgelöst.

**Umsetzung v0.4.0** (`src/Service/Calculation/PriceEngine.php`), festgelegte Details:

| Thema | Regel |
|---|---|
| Reihenfolge der Prüfung | Material (muss im Profil erlaubt sein, sonst Standard + Hinweis `material.reset`) → Festformat → Optionen in Set-Reihenfolge (Start-Set → Material-Set → Folge-Sets der gewählten Werte) → entfallene Optionen (`option.removed`) → Format (`format.*`, mit `fix`) → Menge (`quantity.*`) → Lieferzeit (`delivery.reset`) → Preis (`price.*`) |
| Optionswerte | erlaubt = in der Kalkulation zugeordnet (Zeile je Material vor allgemeiner) ∩ Profilregel; Bedingungen gegen die bereits gewählten Werte; sonst Standard (Profil-Standard → `isDefault` → erster) mit Hinweis `option.reset` / `option.fixed` / `option.excluded` |
| Staffeln | `tiers` im alten Format (Liste, Basis aus `tierBasis`) oder getrennt `{purchase:{basis,steps}, sale:{basis,steps}}`; Schritt `price` ersetzt, `discount` gibt Rabatt %. Material-Staffel ersetzt den Materialpreis; Kalkulations-Staffel mit `price` ebenso (wenn das Material keine hat), mit `discount` = Staffelrabatt auf die Zwischensumme; Staffel am Optionswert ersetzt dessen ersten Preisanteil (bzw. `base_area`) |
| Fläche (Entscheidung 07.11.2026) | **Fläche der Position = Länge × Breite × Stück** (inkl. Formatzugaben). Mindestfläche und Flächenrundung gelten standardmäßig für diese Gesamtfläche (`areaScope = total`), z. B. Folie: bis 1 m² gleicher Grundpreis, darüber in Schritten von `areaRounding` (0,1 m² → 1,23 m² wird 1,3 m²). Alle Preisanteile je m² (Material, Laminat, Schnitt …) rechnen mit dieser abgerechneten Fläche, Preisanteile je Stück mit der Stückzahl. `areaScope = piece` rechnet Mindestfläche/Rundung wie früher je Stück. Die Flächenwerte (je Stück, gesamt, abgerechnet, Mindestfläche, Schrittweite, Format, Umfang) stehen im Rechenweg, im Payload `ldMensura.area` und im Schnappschuss – für eigene Formeln und spätere Plugins (z. B. Versanddienstleister nach Format). `price.area` der Store-API ist die Gesamtfläche L × B × Stück |
| Gewicht (07.11.2026) | Gewicht je Stück = Fläche je Stück × `weightPerSqm` des Materials (kg); gesamt × Stück. Steht im Rechenweg, im Payload `ldMensura.weight`, im Schnappschuss und in der Shopware-Lieferinformation der Warenkorbposition (Versandregeln, späteres Versand-Plugin für Versand- und Verpackungskosten). Offen: Gewichtszuschläge durch Optionen (z. B. Laminat g/m²) und Verpackung |
| Bruttopreis | `price.totalGross` = Netto × (1 + Steuersatz); Steuersatz aus der Steuer des Produkts nach den Steuerregeln des Kunden (wie im Warenkorb, z. B. 0 % bei steuerfreier Lieferung). Ohne bekannten Steuersatz entfällt das Feld |
| „ab“-Preis | `fromPricePerSqm` = (Materialpreis + Preisanteile je m² aus Kalkulation, Material, Produktprofil) × (1 + Profil-Aufschlag % + Profil-Material-Aufschlag %) × (1 + Kundengruppen-Aufschlag %), ohne Optionen, Staffeln und Mindestpreis |
| `base_area` | Optionswert ersetzt den Materialpreis je m² samt Material-Staffel (Sticker-Zuschnitt) |
| Preistabelle | spezifischste passende Tabelle (alle Schlüsselwerte gewählt; mehr Schlüssel und Material vor ohne); Zeile mit größter Auflage ≤ Menge (darunter die erste); `total` wird auf den Stück-Preis der Zeile umgerechnet. Hat die Kalkulation Tabellen, aber keine passt → `price.not_available` |
| Aufschläge VK | Produktprofil (% + je Material %) vor dem Mindestpreis; Mindestpreis = max(Material bzw. Kalkulation, Profil); **Kundengruppen-Aufschlag nach dem Mindestpreis** (auch der Mindestpreis steigt), danach Rundung (Regel der Kundengruppe vor Kalkulation, sonst Cent) |
| Bestpreisregel | Schwellen aus Staffeln (Basis Menge oder Gesamtfläche) und Preistabellen; kostet eine größere Menge weniger: `hint` → Hinweis `price.best_price` mit `fix: {perMotif}`, `apply` → günstigerer Preis gilt (`price.best_price_applied`) |
| Lieferzeit | Gruppe vom Typ `delivery`, Wert mit Werktagen und `availability` `{maxQuantity, maxArea, materialIds}`; Termin ab heute bzw. nach Annahmeschluss/an freien Tagen ab dem nächsten Arbeitstag |

**Eigene Formeln:** Für Artikel, die nicht ins Schema passen, bekommt die Kalkulation einen Ausdruck mit
den Variablen oben (`breite`, `hoehe`, `flaeche`, `umfang`, `menge`, `motive`, `materialpreis`,
`optionen.<gruppe>` …). Umsetzung mit sicherem Ausdrucks-Parser (Kandidat: `symfony/expression-language`
als Composer-Abhängigkeit – ist in Shopware nicht enthalten, also bewusst ergänzen) oder eigener kleiner
Parser. Nie `eval`.

Die Berechnung läuft **immer serverseitig** (Store-API-Route für den Live-Preis, CartProcessor für den
Warenkorb) – das Frontend zeigt nur an, damit niemand Preise manipulieren kann.

## 5. Administration

Eigener Hauptmenüpunkt **Mensura** mit Untermenüs (erweiterbar über `module/ld-mensura/constants.js`):
Übersicht · Kalkulationen · Materialien · Optionen – später z. B. Formeln testen, Produktzuordnung,
Import. Designs A/B/C wie im LieferLotse, je Benutzer umschaltbar. Jede Kalkulation bekommt einen
**Testrechner** (Format/Menge/Optionen eingeben → Rechenweg Zeile für Zeile), damit Formeln ohne
Shop-Frontend geprüft werden können.

## 6. Fahrplan

1. ✅ Grundgerüst, Menü, Designs, Konzept
2. ✅ Entitäten + Migration (Kalkulation, Material, Optionen, Preisanteile EK/VK, Staffeln, VK-Regel, Kundengruppen,
   Produktverknüpfung, Bestell-Schnappschuss)
2a. ✅ v0.3.0: Optionssets (Konfigurationsfluss), Produktprofile (allgemein/speziell, Materialien über Kalkulationen,
   Optionsregeln), Motiv-/Staffel-/Bestpreis-Modus, Preisanteile am Material, Festformate
2b. ✅ v0.4.0 (Datenmodell): Preistabellen (Flyer, Broschüren); getrennte EK/VK-Staffeln; aus dem
   Wettbewerbsvergleich ([WETTBEWERB.md](WETTBEWERB.md)): Verfügbarkeitsregeln und Annahmeschluss für Lieferzeiten,
   Arbeitstage-Kalender, Einrichtepauschale, Badges je Material/Wert, Referenztext je Position (`reference` in der
   Konfiguration), Darstellung je Produktprofil; für den künftigen **Produktberater** (INTEGRATION.md Abschnitt 6):
   Merkmal-Katalog + Merkmalswerte, Anwendungsfälle, Zubehörregeln mit Mengenregel.
   Offen aus 2b: CSV-Import/-Export der Preistabellen (mit Schritt 3), Versand im Preis, Services (Muster, Proof,
   Datencheck – nie vorausgewählt; als Optionsgruppe ohne Pflicht abbildbar)
3. Admin: Listen & Detailseiten je Bereich, Preisfelder EK/VK mit Margenrechner
4. ✅ v0.4.0: Preis-Engine (`src/Service/Calculation`, reines PHP) mit PHPUnit-Vertragstest gegen
   `docs/contract/fixtures` (Comdatek-Werte auf den Cent) und Unit-Tests der Einzelregeln; offen: Testrechner im Admin,
   eigene Formeln (Ausdrucks-Parser), Formatklassen für Preistabellen (freies Format → nächste Klasse)
5. ✅ v0.4.0: Store-API `configurator`, `calculate` (mit Preismatrix) und `preset/validate` laut `docs/contract`;
   Demo-Daten `bin/console mensura:demo:seed`; `cart/add` + CartProcessor (Preis serverseitig bei jeder
   Warenkorbberechnung), Produktseite lädt das Profil, Rechenweg-Schnappschuss mit EK/VK bei der Bestellung;
   offen: Store-API `catalog`
6. Storefront-Konfigurator in **zwei Varianten** (3c): **kompakt** (Comdatek: eine Seite, 4 nummerierte Abschnitte) und
   **geführt** (flyeralarm: Reiter je Optionsset, Kacheln, Zusammenfassung, Preismatrix Menge × Lieferzeit), beide mit
   Live-Preis, Liefertermin + Annahmeschluss, Konfiguration in der URL, Angebot als PDF, Upload; umschaltbar je Profil,
   optional durch den Kunden, mit Testbetrieb; dazu Warenkorb/Bestellung + Schnappschuss
6a. LieferLotse: Feld `attributes` in der Lieferantenposition + Mensura-Subscriber auf `SupplierOrderBuiltEvent`
7. Weitere Artikel (Folien, Banner …) – eigene Kalkulationen/Formeln. Folien: Analyse, Entscheidungen und fehlende
   Funktionen in [FOLIEN.md](FOLIEN.md); Grundsatz: keine Sonderbereiche, nur die bestehenden Masken und den Konfigurator
   allgemein erweitern; **Modul Teilung** (Rollen- und Plattenware) als eigener Baustein der Engine
