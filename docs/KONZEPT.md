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

## 2c. Kundengruppen: Aufschlag und eigene VK-Staffel (03.12.2026, vorläufig)

**Stand:** Der Benutzer hat für die Gewerbe-Preise (Sortiment G12/G13) Option b) gewählt, ausdrücklich „erstmal“. Die
Frage wird nach dem Sortiment-Import neu gestellt, Alternative a) ist ein %-Aufschlag je Material. Gebaut ist es so, dass
der Wechsel ohne Datenverlust geht: Basis-VK, Basis-Staffeln und %-Aufschläge bleiben unverändert, die Gruppenstaffeln
liegen in einer eigenen Tabelle daneben.

**Daten** (`ld_mensura_customer_group_tier`, Migration `Migration1794200300CustomerGroupTier`):

| Feld | Inhalt |
|---|---|
| `customerGroupId` | Shopware-Kundengruppe (Fremdschlüssel auf den Core, löschen = Staffel weg) |
| `materialId` **oder** `calculationId` | Ebene, genau eine je Zeile; je Gruppe und Ebene höchstens eine Zeile |
| `priceSale` | nur Material: VK je Einheit der Gruppe, ersetzt `material.priceSale`; leer = Basis-VK des Materials |
| `tiers` | nur VK-Seite im Format von `tiers.sale`, z. B. `{"basis": "piece_area", "steps": [{"from": 0, "price": 227.6}, {"from": 0.5, "price": 166.1}, {"from": 1, "price": 92.3}]}`; leer = keine Staffel |

Es gibt keine EK-Felder, ein `purchase`-Schlüssel wird beim Speichern abgelehnt. Die Tabelle wird im Systembereich gelesen,
damit der Preis für jeden Admin-Benutzer gleich ist, wie bei der Logistik.

**Wirkung:**
- **Ersetzt die Ebene:** Gibt es für die Kundengruppe des Kontexts eine Zeile, ersetzt sie die Basis-VK-Staffel dieser
  Ebene vollständig.
  - Material: VK je Einheit und Material-Staffel.
  - Kalkulation: Kalkulations-Staffel, mit `price` als Materialpreis-Ersatz oder mit `discount` als Staffelrabatt.
- **Reihenfolge wie bisher:** Material-Staffel vor Kalkulations-Staffel mit `price`.
- **Kein doppelter Aufschlag:** Stammt der Satz je Einheit aus der Gruppe (Gruppen-`priceSale` oder Stufen-`price` einer
  Gruppenstaffel), ist er schon der Preis der Gruppe. Der %-Aufschlag aus `ld_mensura_customer_group_rule` wirkt darauf
  nicht noch einmal.
- **Übrige Anteile wie bisher:** Optionen, Preisanteile, Rüstkosten, Logistikanteil und Mindestpreis bekommen den
  %-Aufschlag wie bisher.
- **Mindestpreis je Kundengruppe (20.12.2026, A3):** Die Kundengruppen-Regel (`ld_mensura_customer_group_rule`, je
  Kalkulation oder global) hat optional `minimumPriceSale`. Gesetzt ersetzt er den Mindestpreis von Material bzw.
  Kalkulation für die Gruppe und ist schon ihr Preis, der %-Aufschlag wirkt darauf nicht. Gewählt statt „Rabatt der
  Gruppe auf den Mindestpreis“, weil die Gruppen hier keinen einheitlichen Rabatt haben (Gewerbe läuft über eigene
  Staffeln, Wiederverkäufer ist die Basis) und ein %-Satz alle Optionsaufpreise mitverändern würde. Beispiel Alu:
  Kalkulation 17,00 € (Gewerbe/Gast), Regel Wiederverkäufer 16,09 €.
- **Rabattstufen:** Eine Gruppenstaffel aus Rabattstufen (`discount`) ändert nur den Prozentsatz. Der Satz bleibt dann
  Basis-VK, der Aufschlag wirkt.
- **Bestpreis:** Die Bestpreis-Schwellen nehmen die Gruppenstaffel.
- **„ab“-Preis:** `fromPricePerSqm` nimmt Gruppen-`priceSale` statt Materialpreis, ebenfalls ohne doppelten Aufschlag.
- **Grenzen:**
  - Optionswerte haben keine Gruppenstaffel. Die Zuordnung Kalkulation × Wert × Material trägt schon Preisanteile und
    Staffeln, je Gruppe noch eine Dimension wäre viel Pflege für kleine Beträge. Optionsaufpreise bekommen weiter den
    %-Aufschlag.
  - Die günstigste Vorbelegung vergleicht weiter mit dem Basis-VK.

**Trennung im Rechenweg (Vorschlag umgesetzt):** Der Kundengruppen-Aufschlag bleibt *ein* Faktor am Ende, nach dem
Mindestpreis, wie in Abschnitt 4. Ein Satz aus der Gruppenstaffel geht vorab geteilt durch (1 + Aufschlag %) in die
Rechnung ein. Weil der Preis bis zum Aufschlag linear im Satz ist (Satz × Fläche × Faktoren × Rabatt × Profil-Aufschlag),
hebt der Aufschlag am Ende diese Teilung genau auf.
- So bekommt die Gruppe ihren gepflegten Satz, alle anderen Anteile bekommen den Aufschlag.
- Profil-Aufschlag, Faktoren und Staffelrabatt wirken auf beide gleich.
- Rundung, Mindestpreis-Logik und Logistik-Hochrechnung bleiben unverändert.

Die Alternative, zwei Zwischensummen (mit und ohne Aufschlag) durch alle Schritte zu führen, hätte jeden Schritt doppelt
gebraucht, beim Mindestpreis eine Aufteilungsregel verlangt und ergäbe dasselbe Ergebnis.

Der VK-Rechenweg hat dafür die Zeile `tierSource`:
- `material` und `calculation` je `{source: base|customerGroup|baseArea, id, from}`, dabei ist `from` die Stufe, die
  gegriffen hat
- `rate` (gepflegter Satz der Gruppe), `effectiveRate` (geteilter Satz) und `surchargeExempt`

Die Zeile `material` zeigt weiter den gepflegten Satz.

**Beispiel (Test `CustomerGroupTierTest`):** Acrylglas 3 mm, 1 m², Gewerbe +15 %.
- Wiederverkäufer: 49,30 €.
- Gewerbe mit Staffel: 92,30 €, nicht 106,15 €.
- Gewerbe ohne Staffel: 56,70 €.
- Mit 10 € Rüstkosten und 5 € je Stück: Wiederverkäufer 64,30 €, Gewerbe 92,30 + 15,00 × 1,15 = 109,55 €.

**Späterer Wechsel auf a):** Ein %-Aufschlag je Material käme als eigenes Feld bzw. eigene Zeile hinzu. Die
Gruppenstaffeln bleiben als Daten erhalten und können ausgewertet werden, etwa als Verhältnis Gruppe/Basis je Stufe als
Startwert für das %. Danach werden sie stillgelegt oder gelöscht.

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
| `ld_mensura_customer_group_tier` | eigene VK-Staffel je Kundengruppe an Material oder Kalkulation (seit 03.12.2026, vorläufig, Abschnitt 2c) |
| `ld_mensura_product_calculation` | Produkt ↔ Kalkulation (`product.extensions.ldMensura`), festes Material, eingeschränkte Auswahl, Vorbelegung. **Wird in v0.3.0 durch Produktprofile ersetzt** (3.6), weil Spezialprodukte Materialien aus mehreren Kalkulationen brauchen |
| `ld_mensura_order_line_item` | Rechenweg-Schnappschuss je Bestellposition (`orderLineItem.extensions.ldMensura`), nur Admin-API . Hängt immer an der **Live-Version** der Position: `CascadeDelete(false)` (mit der Position gelöscht, nie in Bestellversionen wie „document“ mitgeklont, seit 09.12.2026; gilt auch für `…_logistics`; Reparatur alter Klone: `Migration1794201200SnapshotLiveVersion`) |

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
| Startbreite/Starthöhe (mm, I9 04.12.2026) | Startformat im Konfigurator, wenn das Produktprofil keins vorgibt; leer = 500 × 500. Immer auf die Grenzen des Startmaterials beschränkt; feste Formate starten mit dem Standard der Format-Gruppe. Import-Spalten „Startbreite“/„Starthöhe“ (Kalkulationen) |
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
| `per_hole` | € je Bohrung: Bohrungen je Stück × Stück (I8, umgesetzt 05.12.2026; Vorgabe 0,25 €, je Material über die Zuordnung überschreibbar, Staffeln wie bei den anderen Anteilen) |
| `percent` | % auf Zwischensumme |
| `factor` | Multiplikator auf Satz je m² |

Dazu: Formatzugabe Breite/Höhe in mm (z. B. Hohlsaum, Beschnitt) mit Multiplikator, **Ausschlüsse**
(Wert X nicht mit Wert Y), Preis je Material abweichend (optional), eigene Staffeln.

**Mindestformat je Wert (M31-1 Punkt 1, umgesetzt 08.12.2026, Vertrag README „Mindestformat je Option“):** JSON
`minFormat` `{width, height}` (mm, Endformat je Stück ohne Zugaben) am Optionswert, je Material über die Zuordnung
*Kalkulation × Wert* überschreibbar (die Zeile mit Material gewinnt, `Service/Calculation/MinFormat::effective`). Ein Maß
leer = nur das andere zählt; Werte < 1 gelten als leer. Mit `allowRotation` reicht das gedrehte Format. Zu klein →
Fehler `option.format_min` an `options.<gruppe>` („Konturschnitt / Freiform: erst ab 100 × 100 mm“, nur ein Maß:
„erst ab Breite 200 mm“), `fix` nur mit den zu kleinen Maßen, `valid` false; der Wert bleibt gewählt (kein stilles
Ersetzen, Entscheidung a). `alternatives`: `delta` null mit `reason` `option.format_min`. Der configurator liefert
`values[].minFormat` aus der Zuordnung des Materials, das auch den Preis-Hinweis liefert; eine abweichende Grenze eines
anderen Materials prüft nur der Server. Demo: `schnitt:kontur` ab 150 × 150 (Beispielfälle `alu-kontur-mindestformat` 120 × 120 und
`alu-kontur-mindestformat-hoehe` 200 × 120).
Umgesetzt (Arbeitsplatz, 08.12.2026, Branch `arbeitsplatz/mindestformat`): Komponente `lm-min-format` (zwei Felder
Mindestbreite/Mindesthöhe, leer = keine Grenze, ein Maß = nur dieses) im Wert-Modal unter „Mindestformat (B × H mm)“ (alle
Gruppentypen außer Festformat) und im Preis-Modal der Kalkulation als „…, abweichend“ mit Hinweis, dass es die Grenze am
Wert ersetzt (Platzhalter zeigt die Grenze des Werts, leer = sie gilt). Chip „ab 100 × 100“ (bzw. „ab Breite 200“) in der
Werte-Liste der Optionsgruppe und an den Zeilen im Reiter Optionen der Kalkulation. Hinweis beim Speichern (Optionsgruppe
und Kalkulation) „Mindestformat über dem größten Format, dort ist der Wert nie wählbar“ mit derselben Regel wie der
Import-Probelauf (kleinere Obergrenze von Kalkulation und Material, Zeile ohne Material gegen alle Materialien der
Kalkulation, Drehen wie die Engine, ohne Obergrenze kein Hinweis): `service/min-format.js`, Test
`tests/Backend/min-format.test.mjs`.

**Farbfelder und freie Eingabe (M31-1 Punkt 3, umgesetzt im Kern 08.12.2026, Vertrag README „Farbfelder und freie
Eingabe“):** Darstellung `swatches` an der Optionsgruppe (Farbfelder mit Suche, sonst wie `select`). Am Optionswert
`color` (`#rrggbb`, nur Anzeige) und `colorCode` (Hersteller-Farbnummer, z. B. Oracal `751-031`; im configurator `code`,
bewusst getrennt vom Kürzel `code` der Artikelnummer). **Freie Eingabe** am Wert: `input` JSON `{required, maxLength,
pattern}` (gesetzt = Textfeld, Vorgabe 60 Zeichen, höchstens 200), Beschriftung, Platzhalter und Hilfetext übersetzbar
(`inputLabel`, `inputPlaceholder`, `inputHelpText`; ohne Beschriftung gilt der Name des Werts). Nur Gruppen vom Typ
`standard`, nicht ausgeblendete Gruppen. Die Engine nimmt `configuration.inputs` nur zu gewählten Werten mit `input`
(andere fallen still weg), trimmt die Ränder und nimmt keine Steuer- oder unsichtbaren Formatzeichen an; Fehler
`option.input_required` bzw. `option.input_invalid` an `inputs.<gruppe>` (Text de/en mit Grund: zu lang, Zeichen,
Format), `valid` false. **Muster:** Der ganze Text muss passen (wie HTML `pattern`), ohne Flags. Erlaubt ist nur eine
Teilmenge, die in ECMAScript und PCRE gleich wirkt und nicht katastrophal zurücksetzt (`Service/Calculation/OptionInput`):
keine Rückverweise, Lookarounds, benannten Gruppen, POSIX-Klassen oder Possessiv-Quantoren, keine wiederholte Gruppe mit
Wiederholung oder Alternative darin (`(a+)+`, `(a|b)*`), `{n,m}` bis 200, höchstens 200 Zeichen. Ungültige Muster weist
`OptionInputValidator` beim Speichern (Administration, API) und der Import ab; zur Laufzeit prüft die Engine zuerst die
Länge und begrenzt das Zurücksetzen von PCRE. Der Preis hängt nie vom Text ab. Payload `options[].input` und
Schnappschuss (`configuration.inputs`) tragen den geprüften Text, die Liste früherer Positionen (`repeatOf`) auch;
nicht in der `sku`. Demo: Produkt Folienplott (`0194e1a0…a03`, Oracal 751C, Gruppe `folienfarbe` mit 4 Farben und
„Sonderfarbe“ mit Pflicht-Eingabe, Beispielfälle `folienplott-sonderfarbe-ohne-eingabe` und `…-mit-eingabe`).
Arbeitsplatz (08.12.2026): Darstellung „Farbfelder“ an der Gruppe; am Wert Farbwähler mit Hex-Feld (beim Verlassen
vereinheitlicht, z. B. `D4202C` → `#d4202c`), Farbnummer und Bereich „Freie Eingabe“ (Bezeichnung im Arbeitsplatz Pflicht,
Platzhalter, Hilfetext, Pflicht, max. Zeichen, Muster, „Beispiel prüfen“). Die Prüfung von Farbe, Einstellung und Muster
ist in `service/option-input.js` wie im Kern nachgebaut (Test `tests/Backend/option-input.test.mjs`); Speichern hält mit
Meldung am Wert an. Werteliste mit Farbpunkt, Nummer und Eingabe-Chip, Optionsliste mit Farbpunkten und Zahl der Werte
mit Eingabe; Testrechner mit Textfeld für gewählte Werte mit Eingabe (`inputs`). Eine Bestellansicht hat Mensura im Admin nicht.

**Bohrungen (I8, umgesetzt 05.12.2026, Vertrag README „Bohrungen“):** Optionsgruppe vom Typ `holes`, ausgewählt wie
`standard` über Optionssets. Der Wert trägt `holePattern` (none, corners, even, top, bottom, contour) und `holeCount`
(feste Anzahl je Stück; leer = corners 4, top/bottom 2). Die Einstellungen (Durchmesser-Liste, Vorgabe, Mindestmaß,
freier Durchmesser, Randabstand, Faktor, `evenCount`, `autoRequiresFile`) stehen als JSON `holeSettings` an der
**Optionsgruppe** (Grundwerte), überschreibbar an der **Kalkulation** und am **Material**; es gilt
Vorgabe ⊕ Gruppe ⊕ Kalkulation ⊕ Material, je gesetzter Schlüssel (`Service/Calculation/Holes::settings`).
Vorgaben ohne Pflege (I8-12 a, ISO 273 mittel): 4,5/5,5/6,6/9/11 mm, angezeigt als Schraube mit Lochmaß („für M5 (Ø 5,5 mm)“,
en „for M5 (Ø 5.5 mm)“; jedes Lochmaß der ISO-Reihe bekommt so sein Label, andere nur „Ø … mm“), Standard 5,5, mindestens 4, frei erlaubt, Rand 10 mm, mindestens 2 × Durchmesser,
gleichmäßig 2–40, „automatisch“ nur mit Datei. Preis `per_hole` am Wert × Bohrungen je Stück × Stück; alte Werte ohne
`holePattern` (`bohrung: ja`) rechnen unverändert. `contour` + `auto`: im Warenkorb gilt die Zählung aus
`ldProba.contours.hole.count` der Position (Hinweis `hole.count_from_file` bei Abweichung); ohne Zählung bleibt die
Position mit Preis im Warenkorb, aber ein Fehler `MensuraCartBlockedError` (Snippet `checkout.ld-mensura-position-blocked`)
sperrt die Bestellung (`hole.file_required`). Hat Proba die Datei ausgewertet, aber nicht sicher gezählt (`count` null), gilt die Eingabe
(`countSource: manual`) bzw. `pending`, ohne Sperre. `configuration.holes` wird so gespeichert, wie das Frontend sendet
(count bei even/contour, source bei contour, diameterMm, edgeMm nur wenn eingegeben und nicht bei contour). Randabstand ohne Eingabe = max(Vorgabe `edgeMm`, `edgeMinFactor` × Durchmesser), z. B. Ø 8 → 16 mm
(Vertrag 51d8865); er steht als wirksamer Rand in `holes.edgeMm`, in `configuration.holes` nur ein eingegebener Rand.
Randprüfung `hole.edge_too_large`: corners/even 2 × Rand < kürzere Seite,
top/bottom 2 × Rand < Breite und Rand < Höhe. I8-11: kein Mindestbetrag.
Je Motiv (I8-10 a, `Holes::motifPlan`, nur Warenkorb, `contour` + `auto` mit Zählung): `ldProba.contours.hole.pages[]`
= {page, motif, count} (Proba 0.8.2, `motif` 1-basiert, `motif` null = Rückseite bei 4/4, zählt nicht; ohne `motif` gilt die
Reihenfolge im Array; count 0 ist eine echte Zahl).
Stück je Motiv aus `ldProba.distribution` (in Seitenreihenfolge), ohne Aufteilung `perMotif` je Motiv (nur `multiply`). Bei verschiedenen Zahlen: `holes.perMotif`, `total` = Σ Zahl × Stück je Motiv, `perPiece` = höchste
Zahl (Anzeige); der Preis rechnet `per_hole` × total (je Stück der Schnitt total / Stück). Lässt sich nicht zuordnen
(weniger Einträge als Motive, count null, Aufteilung ≠ Stückzahl, Sorten ohne Aufteilung): höchste Zahl × Stück mit Hinweis `hole.per_motif_unknown`.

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

### 3.5a Margenschutz (umg-30-5 Punkte 1–4, Fahrplan-Schritt 3, 08.12.2026)
Ziel: Die Kalkulation verliert kein Geld mehr still (Fall Stadur: VK unter EK). Sollwerte von Umgebung (07.12.2026).
Preise im Shop werden dabei **nicht** geändert; die Beispielwerte dienen nur den Tests.

**Vorhanden:** VK-Regel je Kalkulation (`saleRule`, `saleRuleValue`, `marginMin`, `marginMax`), `service/margin.js`
(Marge, Aufschlag, Vorschlag), `lm-price-pair` mit Farbe, EK- und VK-Staffeln getrennt im `lm-tier-editor`, EK im Rechenweg.

| Punkt | Kern | Arbeitsplatz |
|---|---|---|
| 1 Margen-Ampel | Marge je Stufe im Testrechner/Rechenweg (nur mit EK-Recht) | rot < Mindestmarge, gelb bis < Zielmarge, grün ≥ Zielmarge; an Material, Staffelstufen und Optionspreisen; Warnung beim Speichern (Speichern bleibt möglich) |
| 2 Zielmarge | Systemeinstellung `targetMargin` 30 % und `minMargin` 25 % (config.xml); Kalkulation überschreibt (leer = global) | Vorschlag = MAX(bisheriger VK; EK ÷ (1 − Zielmarge)), Sammelfunktion „VK neu vorschlagen“ mit Vorschau |
| 3 EK/VK auf gleichen Stufen | Prüfung: Marge je Stufe über die Vereinigung der EK- und VK-Stufen (Basis gleich) | Knopf „VK-Stufen an EK-Stufen angleichen“; Hinweis, wenn Basis oder Stufen abweichen |
| 4 Untergrenze Gruppenpreis | Schaltbar (`minMarginFloorActive`, Vorgabe aus). Serverseitig: Satz aus Kundengruppen-Staffel/-Preis nie unter EK ÷ (1 − Mindestmarge) derselben Stufe; Rechenweg `tierSource.floor` | Gruppenstaffel zeigt, wo die Untergrenze greift |

Regeln:
- Marge = (VK − EK) ÷ VK. Ohne EK keine Ampel und keine Untergrenze.
- Die Untergrenze gilt nur für Kundengruppen-Sätze (2c), nicht für den Basis-VK (der wird nur gewarnt).
- EK, Marge und Untergrenze nur mit dem EK-Recht (3b); nichts davon in Store-API, Payload oder Hinweise.
- Store-API-Form bleibt gleich; die Vertrags-Fixtures müssen unverändert bestehen (sonst Rücksprache).
- Testwerte: stadur-5mm EK 27,00 → Vorschlag 38,57; hart-pvc-070 EK 16,10/15,10/14,10 (1/5/20 m²) → 23,00/21,57/20,14.
- **Rundung wie Admin (08.12.2026):** Kern (`MarginGuard`) und Admin (`margin.js`) rechnen gleich. Die Ampel vergleicht die
  angezeigte Marge auf eine Nachkommastelle (38,57 bei EK 27,00 = 29,997 % → 30,0 % = grün). Der Vorschlag wird auf den
  Cent aufgerundet, wenn kaufmännisches Runden die Zielmarge verfehlt (EK 0,10 → 0,15 statt 0,14). Die Untergrenze
  (EK ÷ (1 − Mindestmarge)) ist davon nicht betroffen.

Reihenfolge: zuerst Kern (Einstellungen, Prüfung je Stufe, Untergrenze, Tests), danach Arbeitsplatz.

**Entscheidung Felder (Kern, 08.12.2026):** Es gibt keine neue Spalte und keine Migration. Die vorhandenen Felder der
Kalkulation bekommen diese Bedeutung:

| Feld | Bedeutung ab 3.5a | vorher |
|---|---|---|
| `saleRuleValue` | Wert der VK-Regel (Marge %, Aufschlag % oder Faktor), unverändert | gleich |
| `marginMin` | **Mindestmarge** der Kalkulation, überschreibt `minMargin`; leer = global | untere Grenze des Korridors (darunter gelb) |
| `marginMax` | **Zielmarge** der Kalkulation, überschreibt `targetMargin`; leer = global | obere Grenze des Korridors |

Damit bleiben alle gepflegten Werte erhalten (Import-Spalten „Marge min %“/„Marge max %“ unverändert). Die Umbenennung
der Beschriftungen ist Sache des Arbeitsplatzes.

**Entscheidung Altkorridor (Benutzer über Hauptsitzung, 08.12.2026):** 16 Kalkulationen im Shop, vor allem `cd-*`,
trugen noch den alten Comdatek-Korridor 20/30. Er war als Vorgabe angelegt, nicht gezielt gepflegt, und hätte mit der
neuen Bedeutung die globale Mindestmarge von 25 % überschrieben (rot erst unter 20 %). Die Migration
`Migration1794200900MarginCorridorReset` setzt `margin_min` und `margin_max` **nur dort auf leer, wo genau 20 und 30
stehen**. Dort gelten danach die globalen Werte. Selbst eingetragene Werte (z. B. `folie-druck-muster` 35/50, aber auch
20/32 oder 18/30) bleiben.

**Entscheidung Untergrenze schaltbar (Benutzer 08.12.2026, Option a):** Die Untergrenze aus Punkt 4 hätte sofort 6
Gewerbe-Preise im Shop angehoben (z. B. stadur-19mm 41,90 → 60,40 €/m²). Deshalb gibt es die Systemeinstellung
`minMarginFloorActive` (Vorgabe **aus**):
- Aus: Kein Gruppenpreis wird angehoben, auch der „ab“-Preis nicht. Der Testrechner mit EK-Recht zeigt trotzdem, wo
  die Untergrenze greifen würde (`tierSource.floor.below`, `margins.tiers[].customerGroup.floorApplies`).
- Ein: Gruppensätze unter EK ÷ (1 − Mindestmarge) werden angehoben (wie unten beschrieben).
- Ampel, Prüfung je Stufe und VK-Vorschlag wirken in beiden Zuständen.

**Umgesetzt (Kern, 08.12.2026, Branch `kern/margenschutz`):**
- **Einstellungen:** `config.xml`, Karte „Margenschutz (intern)“, mit `targetMargin` (30), `minMargin` (25) und
  `minMarginFloorActive` (aus, `CalculationContext::minMarginFloorActive`). Hilfetexte
  mit Beispiel in de-DE und en-GB. `ContextFactory` liest beide in `CalculationContext::minMargin`/`targetMargin`,
  `CatalogLoader` lädt `marginMin`/`marginMax` der Kalkulation. Regeln und Zahlen stehen in `Service\Calculation\MarginGuard`:
  Schwellen, Marge, Ampel, Untergrenze, Vorschlag MAX(VK; EK ÷ (1 − Zielmarge)) auf Cent.
- **Prüfung je Stufe:** `PriceEngine::marginCheck()` prüft den Materialsatz der Konfiguration. Die Stufen nimmt sie aus
  Material-Staffel, sonst Kalkulations-Preisstaffel, über die Vereinigung der `from`-Werte von EK, VK und Gruppenstaffel.
  Je Stufe liefert sie `purchase`, `sale`, `marginPercent`, `state` (red/yellow/green), `suggestion` und `current`
  (die Stufe der Konfiguration). Mit Kundengruppe kommt `customerGroup` dazu, mit `sale`, `marginPercent`, `state`,
  `floor` und `floorApplies`.
  - Verschiedene Basis: `basisMismatch` = {purchase, sale, customerGroup}, nur die Zeile der Konfiguration wird geprüft.
  - Satz aus `base_area` oder einer Preistabelle: `level` sagt das, ohne Stufen.
  - Im Testrechner (`/api/_action/ld-mensura/test-calculate`) steht das als `margins`, nur mit `ld_mensura.purchase`.
    Ohne das Recht ist `margins` null und wird gar nicht erst gerechnet.
- **Untergrenze** (nur mit `minMarginFloorActive`): `price()` hebt einen Satz aus Gruppen-`priceSale` oder Gruppen-Preisstaffel (Material oder
  Kalkulation) auf EK ÷ (1 − Mindestmarge). Maßgeblich ist der EK derselben Stufe: der EK-Satz an derselben
  Konfiguration (Material-EK-Staffel, sonst EK-Preisstaffel der Kalkulation, sonst `pricePurchase`).
  - Ohne EK gibt es keine Untergrenze. Rabattstufen auf den Basis-VK und der Basis-VK selbst werden nicht angehoben.
  - `tierSource.rate` und die Zeile `material` zeigen weiter den gepflegten Satz, `effectiveRate` den angewandten.
  - Der „ab“-Preis (`fromPricePerSqm`) nimmt dieselbe Untergrenze mit dem Grund-EK.
  - `tierSource.floor` = {purchaseRate, minMargin, minSource, floor, active, below, applied} steht nur im VK-Rechenweg des Testrechners
    mit EK-Recht. `active` = Schalter, `below` = Gruppensatz liegt unter der Grenze, `applied` = angehoben (beides).
    `margins.floorActive` zeigt den Schalter. Intern liegt es als `marginFloor` an der VK-Seite, und `CalculationResult`
    entfernt es aus dem Schnappschuss.
- **Tests:** `tests/Backend/MarginGuardTest.php` mit den Sollwerten oben (stadur-5mm 38,57; hart-pvc-070
  23,00/21,57/20,14). Die Untergrenze greift (Gewerbe 40,00 → 47,07 €/m²), greift nicht (92,30) und nimmt den EK der
  Stufe. Dazu: Kalkulation überschreibt, ohne EK, Basis-VK, Rechte im Testrechner, Schnappschuss ohne Untergrenze,
  „ab“-Preis. Schalter aus: Preis bleibt (40,00), `below` true, Ampel und Vorschlag wirken; Vorgabe aus, Warenkorb
  übernimmt den Schalter. `tests/Backend/MarginCorridorResetTest.php`: nur genau 20/30 wird leer (SQLite, läuft in der
  GitHub-Prüfung; im Container fehlt `pdo_sqlite`, dort prüft der Test die Anweisung selbst). Die Store-API-Form und
  die Vertrags-Fixtures sind unverändert.

**Umgesetzt (Arbeitsplatz, 08.12.2026, Branch `arbeitsplatz/margen-ampel`):** Alles nur mit dem EK-Recht (3b), nur
Anzeige und Formular; gespeichert wird erst mit der Seite, kein Preis ändert sich automatisch.
- **Regeln an einer Stelle:** `service/margin.js` (ohne Imports, getestet in `tests/Backend/margin.test.mjs`) rechnet
  wie `MarginGuard`: Schwellen (`ruleOf(Kalkulation, Einstellungen)`, Einstellungen per `loadMarginSettings` aus
  `LdMensura.config`, leer = 25/30), Ampel `marginState` (rot `err` < Mindestmarge, gelb `warn` < Zielmarge, grün `ok`;
  Status-Tokens aus dem Admin-Design), Vorschlag `suggestSale`, Prüfung je Stufe `tierCheck`, Angleichen
  `alignSaleToPurchase`, Untergrenze `groupFloorCheck`. Abweichung: Die Ampel vergleicht die angezeigte Marge (eine
  Nachkommastelle), damit ein übernommener Vorschlag grün ist (38,57 bei EK 27,00 = 29,997 % → „30,0 %“, grün).
- **Ampel** an `lm-price-pair` (Grund-, Mindest-, Einrichtungspreis), an jedem Betrag in `lm-price-components`
  (nicht bei Prozent/Faktor), an den Optionspreisen der Kalkulation (schlechtester Anteil je Wert, auch je Material),
  in Material- und Kalkulations-Materialliste und je Stufe unter dem `lm-tier-editor` („Marge je Stufe“ über die
  Vereinigung der EK- und VK-Schwellen; Rabattstufen der Kalkulation brauchen den Materialpreis, dafür der Testrechner).
- **Warnung beim Speichern** (Material, Kalkulation): „Marge unter der Mindestmarge von 25 %: …“ mit allen roten
  Preisen und Stufen; gespeichert wird trotzdem.
- **Kalkulation, Reiter Preise:** Beschriftung „Mindestmarge (%)“ / „Zielmarge (%)“ mit Hilfetext und Beispiel
  („leer = Shop-Vorgabe 25 % / 30 %“), Platzhalter mit dem Wert der Einstellung, Zeile mit den geltenden Schwellen und
  ihrer Herkunft. Neue Kalkulationen legen beide Felder leer an (vorher 20/30).
- **Vorschlag:** MAX(bisheriger VK; EK ÷ (1 − Zielmarge)) auf Cent (aufgerundet, wenn kaufmännisch gerundet die
  Zielmarge verfehlt würde: EK 0,10 → 0,15 statt 0,14) bzw. auf die Rundung der Kalkulation aufgerundet;
  ohne bisherigen VK zählt der Vorschlag der VK-Regel mit (Aufschlag 60 % auf 27,00 → 43,20). Sammelfunktion
  „VK neu vorschlagen“ (`lm-suggest-modal`, Daten aus `service/price-list.js`) für ein Material (Grund-, Mindestpreis,
  Preisanteile, VK-Preisstufen mit dem EK der Stufe) bzw. eine Kalkulation (Preisanteile, Mindest-, Einrichtungspreis,
  VK-Preisstufen, Optionspreise; Materialpreise am Material). Vorschau alt → neu mit Marge alt → neu, einzeln abwählbar,
  „Übernehmen“ setzt nur die Formularfelder.
- **Stufen:** Hinweis bei verschiedener Basis bzw. verschiedenen Schwellen; Knopf „VK-Stufen an EK-Stufen angleichen“
  mit Vorschau (VK bisher → neu). Gleiche Basis: jede neue Stufe behält den VK, der dort galt (Preis oder Rabatt);
  andere Basis: Preise bleiben leer. Der Testrechner zeigt `margins` (Schwellen und Herkunft, Schalter Untergrenze,
  `basisMismatch`, `level`, Tabelle je Stufe mit Vorschlag und Kundengruppe) und `tierSource.floor` im Rechenweg.
- **Untergrenze** in `lm-group-tiers` (Material und Kalkulation): je Gruppensatz (Gruppen-`priceSale`, Stufen-`price`)
  gegen EK derselben Stufe ÷ (1 − Mindestmarge). Schalter aus: „Untergrenze aus – würde 41,90 → 60,40 heben“ (grau),
  an: „Untergrenze hebt …“ (gelb), sonst „Untergrenze greift nicht“. Rabatt auf den Basis-VK ohne Untergrenze; auf
  Kalkulationsebene zählt nur die EK-Preisstaffel der Kalkulation (der Materialpreis steht im Testrechner).

### 3.5b Mindestpreis je Position und Optionen je m² (umg-30-5 Punkte 6 und 7, 09.12.2026)
Punkt 5 (EK-Abgleich mit Comdatek) ist zurückgestellt (Benutzer 09.12.2026); Entwurf auf `contract/ek-abgleich`
und `kern/ek-abgleich`, nicht in `main`. Beide Punkte hier **ändern keinen Preis von selbst**: Die Befehle zeigen
Vorschläge (Probelauf ist Standard) und schreiben nur mit `--anwenden`, und dann nur nach oben.

**Punkt 6, Mindestpreis je Position:**
- Regel (`MarginGuard::minimumSuggestion`): Vorschlag Mindest-VK = MAX(bisheriger Mindest-VK; Mindestpreis je Position;
  Mindest-EK ÷ (1 − Zielmarge)). Einstellung `positionMinimumSale` (Karte „Margenschutz“, Vorgabe 17,00 € wie Altshop).
  Zielmarge der Kalkulation (`marginMax`) vor der Einstellung.
- Sollwerte: Mindest-EK 15,00 → 21,43 (kaschiert); 12,50 → 17,86 (Platten); 8,50 → 17,00 (Folien); bisher 25,00 → bleibt.
- Ziel wie in der Engine: Material mit eigenem Mindest-EK/-VK, sonst Kalkulation (`MinimumPriceProposal`).
- `bin/console ld-mensura:minimum-prices [--anwenden] [--tsv=datei]`. Testshop 09.12.2026: 50 Vorschläge (45 Kalkulationen,
  5 cd-banner-Materialien), z. B. aluverbund 12,50 → 17,86, cd-kaschiert 20,00 → 21,43, folie 8,00 → 17,00. Nicht übernommen.
- Erledigt (Vertrag 20.12.2026, A3): Pauschalen je Position (`per_order`, z. B. Daten-Check 4,90 €) kommen beim VK nach dem
  Mindestpreis dazu wie im Altshop (17,00 + 4,90 = 21,90); beim EK bleiben sie im Mindestpreis.

**Punkt 7, Optionen je m² statt pauschal:**
- Prüfung (`OptionAreaPriceAudit`) je Zuordnung Kalkulation × Wert (× Material):
  - `flat_sale`: EK je m² (`per_area`, `per_area_net`), VK nur pauschal (`per_order`, `per_piece`, `per_motif`).
    Vorschlag VK je m² = EK ÷ (1 − Zielmarge); pauschale VK-Anteile ohne eigenen EK entfallen, solche mit EK bleiben.
  - `missing_purchase`: Laminat, UV-Lack, 4/4 oder Kontur mit pauschalem VK und ganz ohne EK; nur Hinweis.
  - Ein vorhandener VK je m² wird nie gesenkt und nicht gemeldet (die Marge zeigt die Ampel aus 3.5a).
- `bin/console ld-mensura:option-prices:per-area [--anwenden] [--tsv=datei]`. Testshop 09.12.2026: reboard 4/4
  (EK 4,00 €/m², VK 9,00 € je Position → 5,72 €/m², lohnt ab 1,57 m²), displaykarton Kontur (VK 0,50 € je Position →
  2,86 €/m²), folie-backlit Kontur ohne EK. Alle anderen Laminat-, UV-, 4/4- und Konturpreise rechnen schon je m².
- Für Import und Vorlagen gilt: Diese Optionen in der Spalte „€/m² EK/VK“ pflegen, nicht in „€/Position“.

**Getestet:** `tests/Backend/MinimumPriceProposalTest.php`, `tests/Backend/OptionAreaPriceAuditTest.php`; im Testshop
Probelauf, einmal `--anwenden` (zweiter Lauf findet nichts mehr) und danach alte Werte zurückgespielt.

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

**Dritte Variante „einfach“ (`simple`, Wunsch des Benutzers 04.12.2026)** – die alten Varianten bleiben unverändert wählbar.
- Ziel: einfache, klare Benutzerführung. **Eine** Schriftgröße für Inhalte, eine für Überschriften; keine kleinen Zusatztexte
  unter jedem Feld. Hilfetexte und Erklärungen hinter einem „i“ bzw. „Mehr erfahren“ am Feld (ausklappbar, im HTML
  vorhanden, also für Suchmaschinen und Screenreader lesbar).
- Aufpreise an Optionen sind abschaltbar (Plugin-Einstellung `showPriceHints`, im Testshop seit 04.12. aus); der Preis
  steht nur einmal, in der Preisbox.
- Ablauf in wenigen klaren Schritten: Material → Format & Menge → Optionen → Preis & Warenkorb; nur die nächste nötige
  Entscheidung ist hervorgehoben, gewählte Schritte fassen sich zu einer Zeile zusammen.
- **Wählbar je Material** (`ld_mensura_material.layout`), sonst je Produktprofil, sonst Plugin-Einstellung. Weitere Layouts
  können später dazukommen; unbekannte Werte fallen auf `compact` zurück.
- **SEO:** Der Konfigurator ist ein Skript. Deshalb rendert die Produktseite serverseitig eine lesbare Zusammenfassung
  (Materialien mit Kurzbeschreibung, Formate bzw. Grenzen, Optionsgruppen mit Werten und Hilfetexten, „ab“-Preis) und
  strukturierte Daten (`Product` mit `AggregateOffer` lowPrice, netto, B2B). Überschriften-Reihenfolge sauber (eine h1 vom
  Produkt, Konfigurator ab h2), Bilder mit alt-Text, keine Inhalte nur per Skript.

Datenmodell (v0.4.0): Feld `layout` am Produktprofil (`compact`/`guided`/leer = Standard) und Plugin-Einstellungen
`storefrontLayout`, `allowLayoutSwitch`, `layoutTestShare` (%).
Seit 04.12.2026: Wert `simple` überall erlaubt (Klasse `Layout`, Prüfung beim Schreiben `LayoutValidator`) und Feld
`layout` am Material (`ld_mensura_material.layout`, Migration1794200400MaterialLayout). Konfigurator-Daten: `materials[].layout`;
`layout` beim Start = Startmaterial vor Produktprofil vor Plugin-Einstellung (unbekannte Werte zählen als nicht gesetzt).
Seit 07.12.2026 (P1 c): Wert `tiles` („Kacheln“, Bedienprinzip Probo) überall erlaubt, auch in der Import-Spalte „Layout“ und
in `storefrontLayout`; Preise je Kachel liefert calculate mit `alternatives: true` (Vertrag README „Kacheln“).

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

**Preise ändern nur mit eigener Rolle (Benutzer 21.12.2026, G-38):** „Preise ändern, Artikel anpassen, soll eigentlich nur der
SW Admin machen können oder ein anderer SW Benutzer mit Berechtigung.“ Im Testsystem gibt es deshalb zwei Rollen:
**„Mensura – Chef“** hat nur Ansehen, `purchase` und Lesen von Lieferantenmaterial; sie sieht alles inklusive EK, ändert aber nichts.
**„Mensura – Preispflege“** hat Ansehen, Bearbeiten, Anlegen und Löschen, dazu `purchase`, `customer_groups` und das Schreiben von
LieferLotse-Lieferantenmaterial. Diese Rolle vergibt ein Admin gezielt. Die Rollen sind Daten der Rollenverwaltung, kein Code.
Für einen Live-Shop werden sie dort genauso angelegt.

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

Ergänzung für den Logistikanteil (3d), als **Zusatzrechte** (Kategorie „Weitere Rechte“ der Rollenverwaltung):

| Recht | Inhalt | typisch für |
|---|---|---|
| `ld_mensura.logistics` | Logistikanteile sehen: Karte „Logistikanteil“ (nur lesen), Logistik-Zeilen im Admin-Rechenweg und im Schnappschuss, Vectura-Vorschläge ansehen | Chef, Buchhaltung, Einkauf |
| `ld_mensura.logistics_edit` | Logistikanteile pflegen und Vectura-Vorschläge übernehmen (setzt `ld_mensura.logistics` voraus) | Chef, Einkauf |

Anders als die EK-Felder liegt der Logistikanteil von Anfang an in **eigenen Tabellen** (3d.5). Die Entity-Rechte
(`ld_mensura_logistics_rule:read` usw.) gehören nur zu diesen Zusatzrechten, nicht zu `ld_mensura.viewer`. Damit schützt
Shopware ihn in der Admin-API ohne eigenen Filter.

## 3d. Logistikanteil (unsichtbar im VK) – Konzept freigegeben 07.11.2026, Umsetzung läuft (3d.8)

Fachliche Vorlage: `sw6-vectura/docs/LOGISTIKPAUSCHALE.md` (Modell D, Abschnitte 3.2–3.4 und 5). Entscheidung vom
07.11.2026: Versandpauschale (DE 11,90 €, AT 17,90 €) und Verpackungszuschlag bleiben sichtbar und decken die eigene
Abwicklung. Sie werden **getrennt gerechnet**, also nicht angerechnet. Die tatsächlichen Versand- und Servicekosten der
Lieferanten (Grundpaket, Paketmenge, Sperrgut, Express) deckt allein ein **Logistikanteil**, den Mensura unsichtbar in den
VK einrechnet. Ziel ist im Schnitt 20–30 % Marge auf diese Kosten (Zielwert 25 %). Comdatek-Daten aus 500 Aufträgen:
im Schnitt 6,9 % auf den Waren-EK, aber sehr ungleich verteilt (Aluverbund fast 0, Hartschaum 1.200–2.449 mm Sperrgut
ca. 11,63 €/m², 24h-Express mindestens 25 € je Bestellung).

### 3d.1 Woran der Logistikanteil hängt

Ein Logistikanteil hängt an dem, was die Kosten **verursacht**. Jede Regel hat eine **Kostenart**, dieselbe wie in
Vectura. So kann Vectura Kosten und Erlöse je Verursacher und Kostenart gegenüberstellen.

| Ziel | Typische Kostenart | Beispiel |
|---|---|---|
| **Kalkulation** | `base` Grundversand | Folien: 0,43 €/m² für alle Materialien der Kalkulation |
| **Material** | `base`, `bulky` Sperrgut, `quantity` Paketmenge | Hartschaum 5 mm: Grund 1,60 €/m² + Sperrgut 11,63 €/m² mit Rampe 1.000 → 1.400 mm |
| **Optionswert** | `express` (Produktionszeit), selten `bulky` | 24h Express: 4,18 €/m², mindestens 25 € je Bestellung |

Kostenarten: `base` (Grundversand), `quantity` (Paketmenge), `bulky` (Sperrgut), `express` (Express-Service),
`multi_source` (zweite Sendung), `other`. Der Auslandsanteil (Zone AT) läuft weiter über die sichtbare AT-Pauschale.

**Vorrang:** Je Kostenart gilt die spezifischste Regel. Eine Material-Regel `base` ersetzt die Kalkulations-Regel `base`,
eine Material-Regel `bulky` kommt zusätzlich dazu. Regeln an Optionswerten kommen immer dazu, weil sie einen anderen
Verursacher haben. Eine Optionswert-Regel lässt sich auf eine Kalkulation beschränken, z. B. Express bei Hartschaum
anders als bei Folie.

### 3d.2 Form, Rampe, Mengenschwelle, Mindestbetrag

| Feld | Bedeutung | Beispiel |
|---|---|---|
| **Form** | `percent` = % vom Waren-EK der Position (EK-Zwischensumme, Entscheidung 3d.8 Nr. 1) · `per_sqm` = € je abgerechnetem m² der Position · `per_piece` = € je Stück · `per_position` = € je Position | Magnet 12 % · Hartschaum 1,60 €/m² · Acryl groß 29,77 € je Position |
| **Wert** | Betrag netto (VK-Seite, Basis Wiederverkäufer) bzw. Prozentsatz | 11,63 |
| **Rampe längste Seite** (optional, von–bis mm) | Faktor 0 bis „von“, linear steigend bis „bis“, darüber 1. Längste Seite = max(Breite, Höhe) je Stück **inkl. Formatzugaben**. Kein Sprung, auch nicht oberhalb von „bis“ („Rampe weiterführen“). | 1.000 → 1.400 mm: bei 1.200 mm wirkt die Hälfte |
| **Mengenschwelle** (optional, Basis Gesamtfläche m² oder Stückzahl, von–bis) | ebenfalls gleitend: Faktor 0 unter „von“, linear bis „bis“, darüber 1. Der Faktor gilt für die ganze Position. Rampe und Mengenschwelle werden multipliziert. | Papier/Karton: 10 → 15 m² |
| **Mindestbetrag** (optional) + **Geltung** `position` / `order` | Der Anteil der Regel ist mindestens so hoch. `order`: einmal je Bestellung und Optionswert, verteilt auf alle Positionen mit diesem Wert (3d.3). Gedacht für Produktionszeit-Optionen. | Eilproduktion 15 €, 48h 18,75 €, 24h 25 € je Bestellung |
| **Gültig ab** (Datum, optional) | Regeln werden nicht überschrieben. Eine Änderung legt eine neue Zeile mit gültig-ab an. Je Ziel und Kostenart gilt die Zeile mit dem jüngsten gültig-ab ≤ heute. So sind geplante Änderungen möglich, und der Verlauf bleibt für Vectura nachvollziehbar. | ab 01.12.2026 2,10 €/m² |
| **Herkunft** | `manual` oder `vectura` (mit Verweis auf den Vorschlag: Zeitraum, Deckung vorher/nachher, Fallzahl) | „Vectura 01.08.–31.10.: Deckung 1,08 → 1,25, 27 Aufträge“ |

Formel je Regel:

```
L          = max(Breite, Höhe) je Stück inkl. Formatzugaben (mm)
fRampe     = Rampe ? clamp((L − von) / (bis − von), 0, 1) : 1
fMenge     = Schwelle ? clamp((Menge − von) / (bis − von), 0, 1) : 1      (Menge = Gesamtfläche m² oder Stückzahl)
Basis      = percent: Warenwert/100 · per_sqm: abgerechnete Fläche · per_piece: Stückzahl · per_position: 1
Anteil     = Wert × Basis × fRampe × fMenge
Anteil     = max(Anteil, Mindestbetrag)    (Geltung position; bei order siehe 3d.3)
Logistik   = Σ Anteil aller wirksamen Regeln
```

Eine Rampe mit „von“ = „bis“ wäre wieder ein Sprung. Die Administration lässt das nicht zu („bis“ muss mindestens
100 mm größer sein).

### 3d.3 Rechenweg

Neuer Schritt **nach den Optionen und vor dem Mindestpreis** (LOGISTIKPAUSCHALE 3.4 Nr. 3):

```
Grundpreis → Optionen → Staffelrabatt/% → Produktprofil-Aufschlag → Logistik → Mindestpreis → Kundengruppen-Aufschlag → Rundung
```

- Staffelrabatt, %-Preisanteile und Profil-Aufschlag wirken **nicht** auf den Logistikanteil. Er bleibt der Betrag, der
  gepflegt bzw. von Vectura vorgeschlagen wurde. Den **Kundengruppen-Aufschlag** trägt er mit, so zahlt Gewerbe
  verhältnismäßig mit.
- **Mindestpreis:** `Gesamt = max(Mindestpreis, Zwischensumme + Logistik)`. Greift der Mindestpreis, steckt der
  Logistikanteil anteilig darin: `Logistik im Endpreis = Endpreis × Logistik ÷ (Zwischensumme + Logistik)`. So bleibt die
  Summe für Vectura stimmig.
- Nur die **VK-Seite** bekommt einen Logistikanteil. Die EK-Seite rechnet wie bisher, die Ist-Kosten kennt Vectura.
- **Überall gleich:** Produktseite (`calculate`), Preismatrix, Warenkorb (CartProcessor) und Schnappschuss nutzen dieselbe
  Funktion `PriceEngine::price()`. Die Regeln werden mit dem Katalog geladen (`CatalogLoader`, Systemkontext, gültig am
  Rechentag).
- **Mindestbetrag je Bestellung** (`order`): `calculate` und die Preismatrix rechnen die Position allein, also mit dem vollen
  Mindestbetrag. Der CartProcessor sammelt alle Positionen mit demselben Optionswert (z. B. alle mit „24h Express“) und
  verteilt `max(Mindestbetrag, Σ lineare Anteile)` nach den linearen Anteilen, ersatzweise nach Fläche. Ergebnis: Der Preis
  im Warenkorb ist nie höher als auf der Produktseite, bei mehreren Express-Positionen sinkt er. Kommt eine Position hinzu oder
  fällt weg, rechnet der Warenkorb neu. Hat die Lieferzeit-Gruppe `scope = supplier`, wird zusätzlich nach Lieferant
  getrennt (`supplierId` aus Material bzw. Kalkulation).
- **Plausibilität:** Der Rechenweg enthält `logisticsSharePercent` = Logistik im Endpreis ÷ Endpreis. Über der Warnschwelle
  (Plugin-Einstellung `logisticsWarnPercent`, Vorschlag 15 %) warnt die Administration in Vorschau, Testrechner und
  Schnappschuss. Ab dort ist ein Angebot oder ein sichtbarer Sperrgutzuschlag ehrlicher. Der Kunde sieht diese Warnung nie.

### 3d.4 Unsichtbar machen

1. **Keine eigene Zeile für den Kunden.** Der Anteil steckt im Grundpreis (Kalkulation, Material) bzw. im Aufpreis der
   verursachenden Option. Die Summen gehen für den Kunden immer auf.
2. **Aufpreis-Hinweise** (`priceHint` der Konfigurator-Daten, „+ 4,18 €/m²“): Der lineare Teil einer Optionswert-Regel ohne
   Rampe und Schwelle (`per_sqm`, `per_piece`, `per_position`) wird in den Hinweis eingerechnet. Material- und
   Kalkulations-Regeln `per_sqm` ohne Rampe stecken im „ab“-Preis je m² (`fromPricePerSqm`). Nicht lineare Teile (Rampe,
   Mengenschwelle, `percent`, Mindestbetrag) passen in keinen festen Text. Dann zeigt die Administration den Hinweis
   „Aufpreis-Hinweis dieser Gruppe ist nicht exakt“ und empfiehlt, den Aufpreis-Hinweis der Gruppe auszublenden
   (`showPriceHint = false`, gibt es schon). Exakte Hinweise je Konfiguration wären eine eigene Vertragserweiterung und
   kommen vorerst nicht (3d.8 Nr. 3).
3. **Nie nach außen:** Store-API (`configurator`, `calculate`, Matrix), Payload `ldMensura`, Warenkorb, Kundenkonto,
   Dokumente und Lieferantenbestellung (LieferLotse `options[]`/`attributes`) enthalten nur Gesamtpreise. Der
   Logistikanteil steht nur im Admin-Rechenweg und im Logistik-Teil des Schnappschusses, beides mit `ld_mensura.logistics`.
4. **Auch Rollen ohne Recht sehen ihn nicht:** Der Verkaufs-Rechenweg im Schnappschuss (`breakdown.sale`) enthält keine
   Logistik-Zeile, sondern nur die Zwischensumme inklusive Logistik. Die Einzelheiten stehen in der eigenen Tabelle
   `ld_mensura_order_line_item_logistics` (3d.5).
5. **Prüfung im CI:** Ein Negativtest stellt sicher, dass keine Store-API-Antwort in `build/contract/` und kein Fixture ein
   Feld oder einen Text mit `logistic` enthält (wie die Prüfung „kein Einkaufspreis“).

### 3d.5 Datenmodell (Vorschlag, Migration `Migration1794200000LogisticsShare`)

**Neue Tabelle `ld_mensura_logistics_rule`** (Entity `LogisticsRuleDefinition`, nicht `ApiAware`):

| Spalte | Typ | Bemerkung |
|---|---|---|
| `id` | BINARY(16) | |
| `calculation_id` | BINARY(16) NULL, FK → `ld_mensura_calculation` ON DELETE CASCADE | allein = Regel der Kalkulation; zusammen mit `option_value_id` = Beschränkung auf diese Kalkulation |
| `material_id` | BINARY(16) NULL, FK → `ld_mensura_material` CASCADE | |
| `option_value_id` | BINARY(16) NULL, FK → `ld_mensura_option_value` CASCADE | |
| `cost_type` | VARCHAR(32) | `base` · `quantity` · `bulky` · `express` · `multi_source` · `other` |
| `form` | VARCHAR(16) | `percent` · `per_sqm` · `per_piece` · `per_position` |
| `value` | DOUBLE | netto, VK, Basis Wiederverkäufer |
| `ramp_from`, `ramp_to` | INT NULL | mm, längste Seite |
| `threshold_basis` | VARCHAR(16) NULL | `total_area` · `quantity` |
| `threshold_from`, `threshold_to` | DOUBLE NULL | |
| `minimum_amount` | DOUBLE NULL | |
| `minimum_scope` | VARCHAR(16) NULL | `position` · `order` |
| `valid_from` | DATE NULL | NULL = sofort |
| `active` | TINYINT(1) | |
| `source` | VARCHAR(16) | `manual` · `vectura` |
| `source_reference` | JSON NULL | Vectura-Vorschlag: `suggestionId`, Zeitraum, Deckung vorher/nachher, Fallzahl, übernommen von/am |
| `note` | LONGTEXT NULL | |
| `created_at`, `updated_at` | DATETIME(3) | |

Prüfungen: genau ein Ziel (Kalkulation allein, Material oder Optionswert) und gültige Werte der Auswahlfelder prüft der
`LogisticsRuleValidator` beim Schreiben, weil MySQL kein CHECK auf Spalten mit FK-CASCADE erlaubt. Die Datenbank prüft
`ramp_to ≥ ramp_from + 100`, Schwelle vollständig oder leer und `minimum_scope` nur zusammen mit `minimum_amount`.
Indizes auf (`material_id`, `cost_type`, `valid_from`) und entsprechend für die anderen Ziele. **Keine Rück-Assoziation**
an Kalkulation, Material und Optionswert: Die Regel wird nie versehentlich mitgeladen. Der Admin sucht sie mit einem
Filter auf das Ziel, und nur mit `ld_mensura.logistics` (umgesetzt in Schritt 1).

**Neue Tabelle `ld_mensura_order_line_item_logistics`** (1:1 zum Schnappschuss, Extension
`orderLineItem.extensions.ldMensuraLogistics`, nur Admin-API, nur mit `ld_mensura.logistics`):

| Spalte | Inhalt |
|---|---|
| `order_line_item_id`, `order_line_item_version_id` | wie beim Schnappschuss, FK CASCADE |
| `logistics_sale` | Logistikanteil im Endpreis (netto, nach Mindestpreis-Anteil und Kundengruppen-Aufschlag) |
| `production_time_sale` | Produktionszeit-Aufschlag im Endpreis: Preis mit gewählter Lieferzeit − Preis mit der Standard-Lieferzeit, beide ohne Logistik |
| `share_percent` | Logistik im Endpreis ÷ Endpreis |
| `goods_contribution_margin` | Deckungsbeitrag der Ware ohne Logistik-Erlös (`contributionMargin` − `logistics_sale`) |
| `lines` | JSON: je Regel `ruleId`, `costType`, `form`, `value`, Verursacher-Schlüssel (`calculationKey`, `materialKey`, `deliveryKey`), `longestSide`, `fRamp`, `fThreshold`, `amount`, `minimumApplied`, bei `order` der verteilte Anteil |
| `schema_version` | 1 |

`production_time_sale` ist für sich nicht geheim, er ist ja ein sichtbarer Aufpreis. Er steht hier, weil Vectura ihn
zusammen mit dem Logistikanteil braucht und der Schnappschuss ihn bisher nicht getrennt ausweist. Alternative: beide als
Spalten in `ld_mensura_order_line_item`. Das ist einfacher, aber dann sieht jede Rolle mit `ld_mensura.orders` den
Logistikanteil.

**Plugin-Einstellung** `logisticsWarnPercent` (Standard 15). Ein Schalter „Logistik an/aus“ ist nicht nötig: Ohne Regeln
ist der Anteil 0, und alle bisherigen Beispielfälle bleiben unverändert.

### 3d.6 Administration: Karte „Logistikanteil“ (`lm-logistics-card`)

Erscheint auf den Detailseiten von Kalkulation, Material und Optionswert, **nur** mit `ld_mensura.logistics`. Ohne Recht
erscheint sie gar nicht, auch nicht als deaktivierter Platzhalter. Ohne `ld_mensura.logistics_edit` ist sie nur lesbar.
Gestaltung nach `ld-admin-design` (Präfix `lm-`, Tokens, Bausteine `lm-chip`, `lm-status`):

```
┌ mt-card  [regular-truck] Logistikanteil · für Kunden unsichtbar ─────────────── [+ Logistikanteil hinzufügen] ┐
│ ⓘ mt-banner info (schließbar): „Deckt die Versand- und Servicekosten des Lieferanten. Wird unsichtbar in den  │
│   Preis eingerechnet, der Kunde sieht nur den Gesamtpreis. Versandpauschale und Verpackung bleiben getrennt.“ │
│                                                                                                                │
│  Kostenart        Form        Wert          Rampe / Schwelle      gültig ab    Status                          │
│  [Grund   c1]     €/m²        1,60 €        –                     sofort       ✓ aktiv                         │
│  [Sperrgut c2]    €/m²        11,63 €       1.000 → 1.400 mm      01.12.2026   ⚠ geplant                       │
│  [Sperrgut c2]    €/m²        2,10 €        1.000 → 1.400 mm      –            ⊘ abgelöst ab 01.12.             │
│                                                                                                                │
│ ┌ Vorschlag aus Vectura (nur wenn Vectura installiert und Recht vorhanden) ─────────────────────────────────┐  │
│ │ Sperrgut 1.200–2.449 mm: 11,63 €/m², Rampe 1.000 → 1.400 mm · Deckung 1,08 → 1,25 · 27 Aufträge,          │  │
│ │ 01.08.–31.10.2026 · ⚠ Änderung größer als ±1 €/m²    [Vorschau]  [Übernehmen ab 01.12.2026]               │  │
│ └────────────────────────────────────────────────────────────────────────────────────────────────────────────┘  │
│                                                                                                                │
│  Vorschau (Beispielformate änderbar)                                                                           │
│  Format            Menge  VK ohne Logistik  Logistik (unsichtbar)  VK gesamt   Anteil                          │
│  1.000 × 500 mm    1      38,40 €           0,80 €                 39,20 €     2 %   ✓                          │
│  1.500 × 1.000 mm  1      82,50 €           11,13 €                93,63 €     12 %  ✓                          │
│  2.400 × 1.200 mm  2      398,00 €          70,58 €                468,58 €    15 %  ⚠ über 15 %               │
│  [kleine Linie: Satz €/m² über der längsten Seite 0 … 3.000 mm, Rampe sichtbar]                               │
└────────────────────────────────────────────────────────────────────────────────────────────────────────────────┘
```

(Beträge in der Skizze sind Platzhalter.)

**Bearbeiten** im `sw-modal` „Logistikanteil bearbeiten“, Felder mit `help-text` (de/en, je mit Beispiel):

| Feld | Hilfetext (de) |
|---|---|
| Kostenart | „Welche Versandkosten deckt dieser Anteil? Muss zur Auswertung in Vectura passen, z. B. Sperrgut bei langen Hartschaumplatten.“ |
| Form | „Wie der Anteil wächst: % vom Warenwert, € je m², € je Stück oder fest je Position. Z. B. Sperrgut je m², damit kleine Schilder nicht mitbezahlen.“ |
| Wert | „Betrag netto für Wiederverkäufer. Kundengruppen-Aufschläge kommen automatisch dazu. Z. B. 11,63 €/m².“ |
| Rampe längste Seite | „Der Anteil steigt gleitend zwischen diesen Längen von 0 auf den vollen Wert, damit beim Formatvergleich kein Preissprung auffällt. Z. B. 1.000 → 1.400 mm.“ |
| Mengenschwelle | „Der Anteil wirkt erst ab einer Menge und steigt gleitend. Z. B. Papier ab 10 m² Gesamtfläche, voll ab 15 m².“ |
| Mindestbetrag | „Der Anteil ist mindestens so hoch. Z. B. 25 € für 24h Express, weil der Lieferant das je Bestellung berechnet.“ |
| Geltung Mindestbetrag | „Je Position oder einmal je Bestellung, verteilt auf alle Positionen mit dieser Option. Auf der Produktseite gilt immer der volle Betrag, im Warenkorb kann der Preis dann sinken.“ |
| Gültig ab | „Ab diesem Tag gilt der neue Wert. Leer = sofort. Der alte Wert gilt bis dahin und bleibt danach als Verlauf erhalten.“ |
| Nur für Kalkulation (bei Optionswerten) | „Leer = in allen Kalkulationen. Z. B. Express bei Hartschaum anders als bei Folie.“ |
| Notiz | „Warum dieser Wert? Z. B. ‚Comdatek Sperrgut ab 1.200 mm, Auswertung 03–10/2026‘.“ |

- **Warnungen beim Speichern** (`mt-banner attention`): Anteil in der Vorschau über `logisticsWarnPercent`; Rampe kürzer als
  100 mm; Änderung größer als ±1 €/m² bzw. ±2 Prozentpunkte zum gültigen Wert; nicht lineare Regel an einer Option mit
  sichtbarem Aufpreis-Hinweis (3d.4 Nr. 2); Mindestbetrag `order` an einem Optionswert, der keine Lieferzeit ist.
- **Leerer Zustand:** Icon `regular-truck`, „Noch kein Logistikanteil · Lege fest, welche Versandkosten dieses Material
  verursacht, z. B. Sperrgut ab 1.200 mm. · [Logistikanteil hinzufügen]“. Ohne Vectura darunter eine leise Zeile: „Mit
  Vectura bekommst du Vorschläge aus den echten Versandkosten.“
- **Vorschau** rechnet serverseitig über eine Admin-Route (3d.7) mit Demo-Formaten oder frei gewählten Formaten. Die
  Linie „Satz über Länge“ zeichnet der Browser aus den Regelfeldern (dafür sind keine Preise nötig).
- **Kostenart-Farben** (Kategorie-Farben c1–c4): `base` c1, `bulky` c2, `quantity` c3, `express` c4, sonst ohne Farbe.
  Diese Zuordnung kommt in DESIGN.md, sobald Vectura dieselben Chips nutzt (vorher abstimmen).
- **Icon:** `regular-truck` ist in DESIGN.md für „Lieferant“ belegt. Ein eigenes Paket-Icon nur nach Prüfung im
  Icon-Kit und Eintrag in DESIGN.md.
- Später möglich: eigener Bereich **„Logistik“** im Mensura-Menü (`constants.js` AREAS), der alle Regeln als Liste zeigt
  (Filterchips je Kostenart, „geplant“, „aus Vectura“), für die Massenpflege.

### 3d.7 Schnittstellen

- **Admin-Route** `POST /api/_action/ld-mensura/logistics/preview` (ACL `ld_mensura_logistics_rule:read`): Regel(n) im
  Entwurf + Beispielkonfigurationen → je Beispiel VK ohne/mit Logistik, Anteil, Warnung. Der Testrechner (Fahrplan 4)
  nutzt später dieselbe Rechnung und zeigt Logistik-Zeilen nur mit Recht.
- **Vectura → Mensura:** Mensura ruft `GET /api/_action/ld-vectura/logistics/suggestions` nur auf, wenn Vectura installiert
  ist. Rechte, Antwortformat und Übernahme stehen in [INTEGRATION.md](INTEGRATION.md) Abschnitt 7.
- **Mensura → Vectura:** Schnappschuss-Teil `ld_mensura_order_line_item_logistics` (3d.5).
- **Vertrag Backend ↔ Frontend (`docs/contract/`): keine Schemaänderung.** Der Logistikanteil erscheint dort nicht. Es
  ändern sich nur Gesamtpreise und Aufpreis-Hinweise, und das nur für Kalkulationen mit Regeln. Dazu kommen ein
  Beispielfall mit Logistikregel in den Demo-Daten (Sollwert nur als Gesamtpreis, Herleitung im Commit) und der Negativtest
  aus 3d.4 Nr. 5. Dafür reicht ein kleiner Branch `contract/logistik-beispiel`.

### 3d.8 Umsetzungsplan (kleine Schritte, je Schritt im Shop testen, committen, pushen)

| # | Branch | Inhalt | Test |
|---|---|---|---|
| 1 | `backend/logistikanteil` | Migration + Entity `ld_mensura_logistics_rule`, Assoziationen (nicht ApiAware), Zusatzrechte `ld_mensura.logistics` / `logistics_edit`, Snippets de/en | `dal:validate`; Regel über Admin-API anlegen; Rolle ohne Recht bekommt 403 |
| 2 | `contract/logistik-beispiel` → `main` | Beispielfall (z. B. Demo-Material mit Sperrgut-Rampe, Format 1.500 × 1.000) nur mit Gesamtpreis; Negativtest „kein logistic in Store-API/Fixtures“ in `check-all.sh` | Vertragsprüfung grün, Backend-Test erwartungsgemäß rot |
| 3 | `backend/logistikanteil` | Engine: Regeln im `CatalogLoader` (gültig am Rechentag, Vorrang 3d.1), Schritt „Logistik“ in `PriceEngine::price()` (nur VK), Mindestbetrag `position`, Rechenweg-Zeilen intern; Demo-Daten | PHPUnit: Rampe, Schwelle, Formen, Vorrang, gültig-ab, Mindestpreis-Anteil; alle alten Fixtures unverändert, neuer Fixture grün |
| 4 | `backend/logistikanteil` | Unsichtbarkeit: `breakdown.sale` ohne Logistik-Zeile, Aufpreis-Hinweise und „ab“-Preis mit linearem Teil, Negativtest grün | Store-API im Shop prüfen: Gesamtpreis stimmt, kein Logistikfeld |
| 5 | `backend/logistikanteil` | Schnappschuss `ld_mensura_order_line_item_logistics` inkl. Produktionszeit-Aufschlag | Testbestellung, Admin-API mit und ohne Recht |
| 6 | `backend/logistikanteil` | Mindestbetrag `order`: Verteilung im CartProcessor | zwei Express-Positionen im Warenkorb, Summe = max(Minimum, Σ linear) |
| 7 | `backend/logistikanteil` | Admin-Route `preview` + Karte `lm-logistics-card` (Liste, Modal, Hilfetexte, Vorschau, Warnungen, Einstellung `logisticsWarnPercent`), eingebunden in Kalkulation/Material/Optionswert | im Admin in Design A/B/C, mit/ohne Recht, schmales Fenster |
| 8 | `backend/vectura-vorschlaege` (nach Vectura-Schritt 4) | Karte „Vorschlag aus Vectura übernehmen“ gegen das Antwortformat aus INTEGRATION.md 7; bis dahin mit Beispiel-JSON | ohne Vectura unsichtbar; mit Vectura legt „Übernehmen“ eine neue Regel mit gültig-ab an |

**Stand 08.11.2026:** Schritte 1–8 umgesetzt. Schritt 8 (auf `backend/logistikanteil` statt eigenem Branch, gegen das
Beispiel-JSON, weil Vectura die Route noch nicht liefert): Bereich „Vorschläge aus Vectura“ in der Karte, Zuordnung über
die Schlüssel (`service/vectura-suggestions.js`, Node-Test `tests/Backend/vectura-suggestions.test.mjs`), „Übernehmen ab
…“ öffnet den Dialog vorbelegt (Standard: nächster Montag), gespeichert mit `source = vectura` und `sourceReference`.
Nicht stabile Vorschläge nur zur Information; Schrittgrenze prüft Mensura zusätzlich. Ohne Vectura unsichtbar;
Beispieldaten im Browser mit `localStorage["ld-mensura.vectura-demo"] = "1"`.
Davor: Schritte 1–7 umgesetzt (Schritt 7: Reiter „Logistik“ an Kalkulation, Material und Optionsgruppe
(Wert wählen) mit `lm-logistics-card`; Karte speichert eigenständig, Änderung einer gültigen Regel legt eine neue Zeile
mit „gültig ab“ an; Vorschau über `POST /api/_action/ld-mensura/logistics/preview` (Entwurf + gespeicherte Regeln,
`LogisticsPreview`); Plugin-Einstellung `logisticsWarnPercent`; Testrechner zeigt „davon Logistikanteil“ nur mit Recht.
Admin-Build und Bedienung im Shop noch nicht geprüft, Templates mit dem Vue-Compiler geprüft).
Davor: Schritte 1–6 umgesetzt (Schritt 6: `OrderMinimum` verteilt den Mindestbetrag je Bestellung;
CartProcessor und Bestell-Schnappschuss rechnen erst jede Position allein, dann mit den verteilten Anteilen; eine einzelne
Position behält den vollen Betrag; Gruppen mit `scope = supplier` werden je Lieferant getrennt).
Davor: Schritte 1–5 umgesetzt (Schritt 4: linearer Anteil in Aufpreis-Hinweis und „ab“-Preis, gleichartige
Aufpreise eines Werts zu einem Betrag zusammengefasst; Schritt 5: `ld_mensura_order_line_item_logistics` wird beim
Bestellen geschrieben, `goodsContributionMargin` zusätzlich vom EK-Schutz behandelt, Recht `ld_mensura.logistics` liest ihn) (Branch `backend/logistikanteil`, Vertrag `contract/logistik-beispiel`),
Unit- und Vertragstests grün, Migration in einer Test-Datenbank geprüft. Offen: Test im laufenden Shop (`dal:validate`,
Admin-API mit/ohne Recht, `mensura:demo:seed`, Store-API Acryl 1.500 × 1.000 = 120,16 €). Der Admin-Testrechner zeigt den
Anteil bis Schritt 7 nicht (er nutzt den Schnappschuss-Rechenweg ohne Logistik).

Schritt 7 braucht die Detailseiten von Material, Kalkulation und Optionswert. An denen arbeitet gerade eine andere Sitzung
(nicht committet). Die Karte wird als eigenständige Komponente gebaut und erst eingebunden, wenn diese Seiten auf `main` sind.

**Entscheidungen (07.11.2026, Plan freigegeben):**
1. **Basis von `percent`** ist der Waren-**EK** der Position (EK-Zwischensumme vor Mindestpreis). Das passt zu Vectura
   („6,9 % auf den Waren-EK“) und bleibt bei Margenänderungen stabil. Fehlt der EK (0), wirkt die Regel nicht, und die
   Administration warnt.
2. **Mindestbetrag je Bestellung** wie in 3d.3: Produktseite und Matrix mit vollem Betrag, im Warenkorb verteilt.
3. **Aufpreis-Hinweise:** Der lineare Teil steht im Hinweis. Bei nicht linearen Regeln empfiehlt die Administration, den
   Hinweis der Gruppe auszublenden. Exakte Hinweise je Konfiguration kommen vorerst nicht.
4. **Rechte und Schnappschuss:** zwei Zusatzrechte (`ld_mensura.logistics`, `ld_mensura.logistics_edit`) und die eigene
   Tabelle `ld_mensura_order_line_item_logistics`.
5. **Deckungsbeitrag:** Der Logistik-Schnappschuss weist zusätzlich `goodsContributionMargin` aus, also den
   Deckungsbeitrag der Ware ohne Logistik-Erlös (= `contributionMargin` − `logisticsSale`). Er steht dort, weil er den
   Logistikanteil verrät.

## 3e. Sortiment-Import aus dem Artikel-Template (04.12.2026, Frage G16)

Befehl `bin/console mensura:import:xlsx <datei.xlsx> [--write]` im Kern (`src/Service/Import`):
- **Probelauf:** Ohne `--write` schreibt der Befehl nichts, er zeigt nur den Bericht.
- **Schreiben:** Mit `--write` schreibt er alles in einer Transaktion.
- **Fehler:** Gibt es Fehler im Bericht, wird nichts geschrieben.
- **Gegenprobe:** Nach dem Schreiben gleicht der Befehl erneut ab; das muss 0 Änderungen ergeben.

**Quelle:** das Artikel-Template (Sortiment, nicht versioniert).
- Zeile 1 enthält die Spaltennamen, nach denen der Import liest. Zeile 2 ist das Zielfeld, die Daten stehen ab Zeile 3.
- Mehrere Werte in einer Zelle werden mit „;“ getrennt.
- Zahlen dürfen ein Komma haben.
- `ja`/`nein` sind Wahrheitswerte.

Gelesen wird ohne Fremdbibliothek, mit ZipArchive und SimpleXML. Shopware bringt PhpSpreadsheet nicht mit.

**Regeln:**
- **Nur bestätigte Zeilen:** Importiert werden nur Zeilen mit Status „bestätigt“; alle anderen werden übersprungen und gezählt. Fehlt die Spalte „Status“, gilt keine Zeile als bestätigt.
- **Abgleich über stabile Schlüssel, nie über Bezeichnungen:**
  - technischer Name für Kalkulation, Material und Optionsgruppe
  - Gruppe + Wert für Optionswerte
  - Kalkulation + Material + Gruppe + Wert für Optionspreise
  - Artikelnummer für Produktprofile
- **Wiederholbar:** Nur geänderte Felder werden geschrieben.
- **Nichts wird gelöscht:** Was in Mensura, aber nicht im Template steht, nennt der Bericht nur als Hinweis. Zuordnungen (Kalkulation ↔ Material, Profil-Materialien, Set-Gruppen) werden nur ergänzt.
- **Leere Zelle setzt nichts:** Bei neuen Datensätzen greift der Standardwert der Definition (z. B. Geltung `position`), bei vorhandenen bleibt der Wert stehen. Felder ohne Spalte im Template bleiben ebenso unberührt; geleert wird nur im Admin. Ausnahme sind die zusammengesetzten Felder (Preis je Stück, Rohformate, Gewicht, Gruppe, Bedingungen), die der Import aus mehreren Spalten bildet: Dort ist das Template führend.
- **Pflichtfelder schon im Probelauf:** Fehlt einem neuen Datensatz ein Pflichtfeld ohne Standardwert (z. B. Gruppe Name, Material-Name) oder würde ein Pflichtfeld geleert, ist das ein Fehler im Bericht. Ein Probelauf ohne Fehler schreibt damit auch sicher. Bei den Preisanteilen ersetzt der Import nur den Anteil je Stück, andere Preisanteile bleiben.
- **Nur Mensura-Daten:**
  - Kategorien und Artikel liest der Import nur; sie kommen über den Shopware-Import.
  - Ein Produktprofil entsteht nur, wenn der Artikel per Artikelnummer schon existiert, sonst meldet der Bericht „Artikel fehlt“.
  - Kundengruppen und Lieferanten werden nur nachgeschlagen: „Gewerbe“ per Name, Lieferanten per LieferLotse-Nummer. Ohne LieferLotse bleibt der Lieferant leer und der Bericht gibt einen Hinweis.
- **EK:** EK-Felder werden normal geschrieben. Der Schutz bleibt, wie er ist: kein EK in der Store-API.

**Zuordnung der Blätter:**

| Blatt | Ziel |
|---|---|
| Optionen | `ld_mensura_option_group` (Felder aus der ersten Zeile der Gruppe), `ld_mensura_option_value`; Position siehe „Positionen“ unten |
| Kalkulationen | `ld_mensura_calculation`. Grundpreis/Stk wird zum Preisanteil `per_piece`. Das Start-Set wird ein eigenes Optionsset mit dem technischen Namen der Kalkulation |
| Materialien | `ld_mensura_material` mit Übersetzung. Gruppe → `properties.group`, Gewicht g/m² → kg/m², Rollenbreiten `1330` bzw. Platte `1500x3050` → `rawFormats`. Die Kalkulationen werden als Zuordnung ergänzt. VK Gewerbe → Gruppenstaffel (2c). Eigenschaften → Merkmale (siehe unten) |
| Optionspreise | `ld_mensura_calculation_option_value`: Preisanteile EK/VK je Spaltenpaar. „setzt voraus“ und „schließt aus“ als `Gruppe:Wert` oder als eindeutiger Wertname |
| Staffeln | `tiers.purchase` bzw. `tiers.sale` des Besitzers (Kalkulation, Material oder Option `Kalkulation\|Gruppe\|Wert`), Stufen sortiert. „VK Gewerbe“ → `tiers` der Gruppenstaffel |
| Artikel | Produktprofil (Art, Darstellung, Grenzen, Mengenstufen), Profil-Materialien und Optionsregeln (siehe unten), nur für vorhandene Artikel |
| Kategorien | nur gezählt |

**Positionen (M31-1 a, 07.12.2026):** Gilt für Optionsgruppen, Optionswerte und Optionspreise. Eine Datei darf nur einen Teil
des Sortiments enthalten, ohne dass sich die Reihenfolge des Rests verschiebt.
- **Spalte gefüllt → diese Position.** Optionen: „Gruppe Position“ (nur in der ersten Zeile der Gruppe) und „Wert Position“;
  Optionspreise: „Position“. Ganze Zahl ab 0, sonst Fehler im Probelauf. Die Spalten sind freiwillig.
- **Spalte leer oder fehlt, Datensatz vorhanden → Position bleibt.** Die Reihenfolge im Blatt ändert vorhandene Positionen nicht.
- **Spalte leer oder fehlt, Datensatz neu → hinten angefügt:** höchste vorhandene Position im Bereich + 1, mehrere neue in
  Blattreihenfolge. Bereich: alle Optionsgruppen; die Werte einer Gruppe; die Optionspreise einer Kalkulation.
- **Nicht enthaltene Datensätze behalten ihre Position immer.**
- Ein voller Import in einen leeren Bestand nummeriert damit wie bisher 1, 2, 3 … in Blattreihenfolge (nur bestätigte Zeilen
  zählen), ein wiederholter Import ändert nichts. Umsortieren geht über die Spalten oder im Admin.
- Der Probelauf zeigt geänderte Positionen als Feldänderung `position: alt → neu` und fasst sie je Blatt als Hinweis zusammen:
  „Position aus Spalte „…“ geändert“ bzw. „neu, hinten angefügt (Position)“ mit `Gruppe → Position`.

**Versand (Vectura, INTEGRATION.md 1):** Spalte „Versandklasse“ in Kalkulationen, Materialien und Optionen → `shippingClass`,
nur `plate`, `flat`, `roll` oder `parcel` (sonst Fehler im Probelauf); es gewinnt der gewählte Optionswert, dann das Material,
dann die Kalkulation. Spalte „Abholung“ (ja/nein) in Materialien → `pickupAllowed`. Leere Zelle: Feld wird nicht gesetzt.

**Darstellung je Material (KONZEPT 3c):** Spalte „Layout“ in Materialien → `layout`, nur `compact`, `guided`, `simple` oder `tiles`
(feste Werte, das Blatt Listen zählt hier nicht; sonst Fehler im Probelauf). Leere Zelle: Feld wird nicht gesetzt.

**Bohrungen (I8, 05.12.2026):**
- Optionen: „Typ“ `holes` für die Gruppe (Gruppentypen standard, delivery, format, holes sind fest, das Blatt Listen zählt
  dafür nicht). Je Wert „Bohrbild“ → `holePattern` (none, corners, even, top, bottom, contour) und „Bohrungen je Stk“ →
  `holeCount` (ganze Zahl, leer = corners 4, top/bottom 2).
- Optionspreise: „€/Bohrung EK“/„€/Bohrung VK“ → Preisanteil `per_hole`, wie die anderen Anteile allgemein (Material leer)
  oder je Material.
- Kalkulationen (optional) → `holeSettings`: „Bohr-Ø mm“ (Liste mit `;`, z. B. 4,5;5,5;6,6;9;11), „Bohr-Ø Standard“, „Bohr-Ø min“,
  „Bohr-Ø frei“ (ja/nein), „Bohr-Rand mm“, „Bohr-Rand Faktor“, „Bohrungen gleichmäßig“ (von-bis, z. B. 2-40),
  „Bohrung auto nur mit Datei“ (ja/nein). Gefüllte Zellen setzen ihren Schlüssel, leere lassen bestehende stehen.
- Bestehende Werte werden über Gruppe und technischen Namen gefunden (z. B. bohrung|ecken-4), es entsteht nichts doppelt.

**Druckangaben (M25-1, 07.12.2026):** Optionen je Wert „Druck Seiten“ → `printSides` (1 oder 2), „Druck Weiß“ →
`printWhite` (none, partial, full), „Druck Weiß-Reihenfolge“ → `printWhiteOrder` (under, over, only); feste Werte wie in
INTEGRATION.md 1 „Druckangaben `print`“, sonst Fehler im Probelauf (gleiche Regeln wie `PrintSpecValidator`).
Leere Zelle = keine Angabe: neue Werte bleiben leer, gepflegte Angaben bleiben stehen.

**Import-Spalten (Import-Lücken 3–6, M31-1 Punkt 4, 08.12.2026):** Alle Spalten sind freiwillig. Eine leere Zelle ändert
nichts, wie bei den Positionen. Ungültige Werte sind Fehler im Probelauf, mit Blatt, Zeile (wie in Excel) und Spalte, z. B.
`Kalkulation folie: Zeile 7, Spalte „Max. Menge“ erwartet eine ganze Zahl ab 1, nicht „0“`. Seit diesem Schritt nennen
auch die übrigen Feldfehler die Zeile.

| Blatt | Spalte | Ziel | Beispiel / Regel |
|---|---|---|---|
| Kalkulationen | Flächenrundung m² | `areaRounding` | `0,1` (Zahl > 0) |
| Kalkulationen | Endpreis runden auf € | `priceRounding` | `0,05` (Zahl > 0) |
| Kalkulationen | Max. Motive, Max. Menge | `maxMotifs`, `maxQuantity` | `10`, `1000` (ganze Zahl ab 1) |
| Kalkulationen | Preisfaktor EK, Preisfaktor VK | Preisanteil `factor` in `priceComponents` (Formel 4: × Π factor) | `1,1` (Zahl > 0); nur die gefüllte Seite ändert sich, andere Preisanteile bleiben |
| Kalkulationen | Formel | `formula` (Text) | `flaeche * materialpreis`; der Bericht weist darauf hin, dass die Engine eigene Formeln noch nicht rechnet |
| Kalkulationen | Kundengruppen-Aufschlag | `ld_mensura_customer_group_rule` (2c) | `Endkunde: 15; Gewerbe: 0`, mit eigener Endpreis-Rundung `Endkunde: 15 @ 0,05`. Kundengruppe über den Namen (jede Sprache, Groß-/Kleinschreibung egal), unbekannt = Fehler. Genannte Gruppen werden ergänzt bzw. geändert, andere Regeln bleiben. Kein EK |
| Kalkulationen, Materialien | Staffel EK, Staffel VK | `tiers.purchase` / `tiers.sale` | `0:23,00; 5:21,57` (ab:Preis) oder `10:5%` (ab:Rabatt); erste Stufe darf `0` sein, Stufen werden sortiert. Basis ist die Spalte „Staffelbasis“ der Zeile, sonst die gepflegte Staffelbasis; ohne Basis (oder `none`) Fehler. Die andere Seite bleibt. Steht dieselbe Seite auch im Blatt Staffeln, ist das ein Fehler („nur einen Weg nutzen“) |
| Materialien | Flächenrundung m² | `areaRounding` | wie bei der Kalkulation |
| Materialien | Lieferant | wie „Quelle“ | LieferLotse-Nummer für „Lieferantencode“; „Lieferant“ geht vor „Quelle“, „Quelle“ geht weiter |
| Materialien; Optionen (Gruppenzeile) | die acht Bohr-Spalten („Bohr-Ø mm“ … „Bohrung auto nur mit Datei“) | `holeSettings` von Material bzw. Gruppe | gleiche Schreibweise und Regeln wie bei der Kalkulation (siehe „Bohrungen“) |
| Optionen (Wertzeile) | Wert Name EN | `translations.en-GB.name` | sonst übernimmt ein neuer Wert den deutschen Namen |
| Optionen | Zugabe Breite mm, Zugabe Höhe mm | `widthAdd`, `heightAdd` | `10`, auch negativ (ganze Zahl) |
| Optionen | Faktor Breite, Faktor Höhe | `widthFactor`, `heightFactor` | `2` (Multiplikator, Zahl > 0) |
| Optionen (Wertzeile); Optionspreise | Wert Mindestformat; Mindestformat | `minFormat` am Wert bzw. an der Zuordnung | `100x100` (mm, auch `100X100`/`100 × 100`; nur ein Maß: `100x` bzw. `x100`); leere Zelle ändert nichts. Liegt die Grenze über der größten Breite/Höhe von Kalkulation oder Material (Drehen wie die Engine), meldet der Probelauf einen Hinweis „Mindestformat über dem größten Format, Wert nie wählbar“ |
| Optionen (Gruppenzeile) | Darstellung | `displayType` | feste Werte `select`, `tiles`, `radio`, `checkbox`, `number`, `multi`, `swatches` (Farbfelder) |
| Optionen (Wertzeile) | Wert Farbe; Wert Code | `color`; `colorCode` | `#d4202c` (wird klein geschrieben, sonst Fehler); `751-031` (Hersteller-Nummer, nicht das Kürzel der Artikelnummer) |
| Optionen (Wertzeile) | Wert Eingabe, Wert Eingabe EN, Wert Eingabe Beispiel | `translations.de-DE.inputLabel`, `translations.en-GB.inputLabel`, `translations.de-DE.inputPlaceholder` | `Farbnummer`, `Colour number`, `751-031`; gefüllt = der Wert hat eine freie Eingabe |
| Optionen (Wertzeile) | Wert Eingabe Pflicht, Wert Eingabe max. Zeichen, Wert Eingabe Muster | `input {required, maxLength, pattern}` | `ja`, `20` (1–200, Vorgabe 60), `[0-9]{3}-[0-9]{3}` (ganzer Text; unsichere Muster wie `(a+)+` sind ein Fehler). Gefüllte Zellen setzen ihren Schlüssel, die übrigen bleiben; jede gefüllte Eingabe-Spalte schaltet die freie Eingabe ein |
| Optionen | Wert Badges | `translations.de-DE.badges` | `neu; beliebt` (wie „Badges“ im Blatt Materialien) |
| Optionen | Verfügbar bis Menge, Verfügbar bis m², Verfügbar nur Material | `availability {maxQuantity, maxArea, materialIds}` | `50`, `12,5`, `mat-a; mat-b` (technische Namen, auch aus derselben Datei; unbekannt = Fehler). Gefüllte Zellen setzen ihren Schlüssel, die übrigen bleiben |
| Optionen | Wert Bild | `mediaId` | Dateiname einer vorhandenen Shopware-Mediendatei, z. B. `laminat-matt.jpg`; bei einer URL zählt der letzte Pfadteil. Der Import lädt nichts hoch. Fehlt die Datei oder ist der Name mehrdeutig, bleibt das Bild, wie es ist (Hinweis) |
| Optionen | Lieferant, Lieferantencode | `supplierCodes` | wie bei der Kalkulation; ein Code ohne Lieferant ist ein Fehler, ein Lieferant ohne LieferLotse-Eintrag nur ein Hinweis |

**Zubehör, Anwendungsfälle, Logistikanteil (Import-Lücke 7, 08.12.2026):** drei freiwillige Blätter. Fehlt ein Blatt,
passiert nichts. Regeln wie in den übrigen Blättern:
- Nur Zeilen mit Status „bestätigt“ zählen, leere Zellen ändern nichts.
- Fehler nennen Blatt, Zeile und Spalte.
- „Aktiv“ ist ja/nein, leer heißt bei neuen Datensätzen ja.
- „Bemerkung“ wird nicht importiert.
- Gelöscht wird nichts.

*Anwendungsfälle* → `ld_mensura_use_case` und `ld_mensura_use_case_assignment`:
- Je Zeile eine Eignung. Die Felder des Anwendungsfalls stehen nur in seiner ersten Zeile, wie im Blatt Optionen:
  „Name“, „Name EN“, „Beschreibung“, „Beschreibung EN“, „Position“, „Aktiv“.
- Ziel ist entweder „Material“ (technischer Name) oder „Artikelnummer“ (Produktprofil des Artikels, auch eines, das das
  Blatt Artikel im selben Lauf anlegt). Sind beide gefüllt, ist das ein Fehler; eine Zeile ohne Ziel setzt nur die Felder
  des Anwendungsfalls.
- „Eignung“ ist eine ganze Zahl von 0 bis 5. Schlüssel: technischer Name + Material bzw. Artikelnummer.
- Die Vorbelegung (`preset`) importiert der Import nicht.
- Beispiel: `schild-aussen` · Material `alu-3mm` · Eignung `5`.

*Zubehör* → `ld_mensura_accessory_rule`:

| Spalte | Inhalt | Beispiel |
|---|---|---|
| Auslöser | `material`, `option_value` oder `use_case`; `feature` (Merkmalsbedingung) noch nicht | `material` |
| Auslöser-Schlüssel | technischer Name des Materials bzw. Anwendungsfalls; Optionswert nur als `gruppe:wert` | `acryl-5mm` |
| Artikelnummer | vorhandenes Shopware-Produkt; fehlt es, ist das ein Fehler | `SW10501` |
| Mengenregel | `fixed`, `per_piece`, `per_hole`, `per_perimeter`, `per_area`; neu und leer = `fixed` | `per_hole` |
| Faktor | Zahl > 0; neu und leer = 1 | `1` |
| Stufe | `recommended` oder `required`; neu und leer = `recommended` | `recommended` |
| Name, Grund, Name EN, Grund EN | Texte für den Kunden; „Name“ ist bei neuen Regeln Pflicht | „Abstandshalter“, „Für die Wandmontage mit Abstand“ |
| Aktiv, Position | | |

Schlüssel: Auslöser + Auslöser-Schlüssel + Artikelnummer.

*Logistik* → `ld_mensura_logistics_rule` (3d):
- **Ziel, genau eines:** „Kalkulation“ allein, „Material“ allein oder „Gruppe“ + „Wert“ (Optionswert, optional mit
  „Kalkulation“ als Beschränkung). Sonst Fehler.
- **Pflicht:** „Kostenart“ (`base`, `quantity`, `bulky`, `express`, `multi_source`, `other`), „Form“ (`percent`, `per_sqm`,
  `per_piece`, `per_position`) und bei neuen Regeln „Betrag“ (netto VK, Basis Wiederverkäufer).
- **Freiwillig:** „Rampe von mm“/„Rampe bis mm“ (beide, „bis“ mindestens 100 mm über „von“), „Schwelle Basis“
  (`total_area`, `quantity`)/„Schwelle von“/„Schwelle bis“ (vollständig oder leer, „bis“ > „von“), „Mindestbetrag“ mit
  „Mindest-Geltung“ (`position`, `order`; Geltung nur mit Betrag), „Gültig ab“ (`01.12.2026`, `2026-12-01` oder
  Excel-Datum; leer = sofort, also NULL), „Aktiv“, „Notiz“ (→ `note`). Herkunft ist immer `manual`.
- **Nie überschreiben (3d.2):** Schlüssel ist Ziel + Kostenart + Gültig ab. Bei einer vorhandenen Regel dürfen sich nur
  „Aktiv“ und „Notiz“ ändern. Jede andere Abweichung ist ein Fehler („Regel nicht überschreiben … neue Zeile mit
  späterem „Gültig ab“ anlegen“); eine Zeile mit neuem „Gültig ab“ legt eine neue Regel an, die alte bleibt.
- Beispiel: Material `acryl-5mm` · `bulky` · `per_sqm` · `17,77` · Rampe `1000`–`1400` · Gültig ab leer.

Die Artikelnummern liest der Befehl aus den Blättern Artikel, Zubehör und Anwendungsfälle.

**Rechenbarkeit schon im Probelauf:**
- Jede Pflichtgruppe (Typ `standard` oder `holes`) im Optionsset einer Kalkulation aus dem Template braucht je Material mindestens einen aktiven zugeordneten Wert (Optionspreis ohne Material oder für dieses Material). Sonst ist das ein Fehler im Blatt Optionspreise („nicht rechenbar“). Werte ohne Aufpreis brauchen deshalb trotzdem eine Zeile.
- Verlangt die Kalkulation feste Formate (`formatMode = fixed`), braucht es ebenso einen zugeordneten Wert einer Format-Gruppe.
- Ein Artikel ohne Kalkulation (z. B. Handelsware, Zubehör) bekommt kein Produktprofil. Ein vorhandenes Profil ohne Kalkulation meldet der Bericht als Hinweis; es ist nicht konfigurierbar und gehört im Admin gelöscht.

**Optionsregeln am Artikel** → `ld_mensura_product_profile_option` (3.6):
- Schreibweise `gruppe=modus:wert,wert` bzw. `gruppe@material=modus:wert`; mehrere Regeln mit „;“, Werte mit „,“.
  Beispiel: `format=fixed:850x2000; laminat@mat-a=restrict:matt,kein-laminat`.
- Modi `inherit` (ohne Werte), `restrict` (ein oder mehr Werte), `fixed` und `hidden` (genau ein Wert); der erste Wert ist der Standard (`defaultValueId`).
- Gruppen, Werte und Materialien werden über ihren technischen Namen gesucht, ohne Annahme über ein Präfix.
  Unbekannte Gruppen, Werte (auch nicht bestätigte), Materialien oder Modi sind **Fehler** im Bericht.
- Schlüssel ist Gruppe + Material: Eine genannte Regel wird ergänzt bzw. ersetzt (bestehende Zeile behält ID und Position).
  Regeln am Profil, die das Template nicht nennt, bleiben. Eine leere Zelle ändert nichts.

**Eigenschaften am Material** → `ld_mensura_feature` und `ld_mensura_feature_value`:
- Schreibweise `Merkmal: Wert; Merkmal: Wert`, z. B. `Haltbarkeit: 7 J`. Der technische Name kommt aus dem Merkmalsnamen
  (`Haltbarkeit außen` → `haltbarkeit_aussen`); vorhandene Merkmale werden über ihn gefunden.
- Werte werden vereinheitlicht: „7J“ und „7 J“ → „7 J“, „1 - 3 J“ → „1-3 J“. Ein Bereich bleibt ein eigener Auswahlwert.
- Fehlt ein Merkmal, legt der Import es als `enum` an (Name deutsch, en-GB als Rückfall), die Auswahl aus den Werten; der Bericht nennt es als Hinweis.
- Vorhandene Merkmale müssen `enum` oder `multi` sein (bei `multi` mehrere Werte mit „,“), sonst Fehler. Fehlende Auswahlwerte
  werden nur ergänzt, nie entfernt. Der Wert des Materials wird gesetzt bzw. ersetzt.

**Aufräumen** (G18 a, 04.12.2026): `bin/console mensura:import:cleanup [--prefix=<präfix> [--empty-profiles]] [--demo-remnants] [--write]`

*Nach Präfix* (`--prefix`):
- Entfernt Kalkulationen, Materialien, Optionssets und Optionsgruppen, deren technischer Name mit dem Präfix beginnt (z. B. `ld-`),
  samt allem, was daran hängt: Werte der Gruppen, Set-Gruppen, Optionspreise, Gruppenstaffeln, Aufschlagsregeln, Logistikregeln,
  Preistabellen, Zubehörregeln, Einsatzzwecke, Merkmalswerte, Profiloptionen und Profil-Materialien (auch an Datensätzen ohne Präfix,
  z. B. ein Optionspreis einer Demo-Kalkulation mit einem Wert aus einer `ld-`-Gruppe).
- Bleiben: Produktprofile (der nächste Import befüllt sie wieder), Merkmale, alles ohne Präfix. `--empty-profiles` löscht zusätzlich
  Profile ganz ohne Profil-Material (nicht konfigurierbar, z. B. Handelsware aus einem früheren Import).
- Ohne `--write` nur Zählung je Entität; mit `--write` alles in einer Transaktion über die DAL, danach Gegenprobe (0 übrig).
  Ein Präfix ist Pflicht (Buchstaben/Ziffern mit `-` oder `_` am Ende).

*Demo-Reste* (`--demo-remnants`, feste Liste in `DemoRemnants`, kein freies Muster): Werte `lieferzeit|standard`,
`lieferzeit|express`, `farbigkeit|4-0w`, `veredelung|lam-matt`, `veredelung|ag-2`, die Gruppe `kanten` mit ihren Werten und die
Optionssets `plattenveredelung-alu`/`-acryl` samt Optionspreisen, Logistik-/Zubehörregeln, Merkmalswerten, Set-Gruppen und
Profiloptionen. Sonst hätten acryl und aluverbund nach dem Import z. B. zwei Standardwerte bei der Lieferzeit.
- Geschützt: Kalkulation `folie`, Material `folie-a`, alles mit `cd-`/`muster-` (daran hängen Vertrags-Fixtures) und Profile,
  die nicht zu SW-Artikeln gehören (Demo-Produkte). Nutzt Geschütztes einen Wert, eine Gruppe oder ein Set, bleibt der Datensatz
  stehen („Bleibt stehen“ im Probelauf), nur die Zuordnungen an Ungeschütztes gehen. Beispiel: `lieferzeit|standard` bleibt für
  folie und cd-*, verschwindet aber bei acryl und aluverbund.
- Hinweise im Probelauf: Start-Sets, die bei Materialien/Kalkulationen leer werden, Demo-Produkte, deren Kalkulation Werte verliert.
- Konflikt (kein `--write`): Regel eines SW-Profils, die einen zu löschenden Wert in `valueIds`/`defaultValueId` nennt.
- `mensura:demo:seed` legt die Reste nicht wieder an: `DemoCatalog` enthält sie seit dem Sortiment-Abgleich nicht mehr.

**Demo und echte Daten:** Die Demo-Befehle (`mensura:demo:seed`, `mensura:demo:comdatek`, `mensura:demo:folie`) legen nur an,
was fehlt: Datensätze mit gleicher ID oder gleichem technischem Namen bleiben unberührt (Hinweis „Schon vorhanden, nicht
angefasst“). So überschreibt ein erneuter Demo-Lauf nie Daten aus dem Sortiment-Import. Installation und Update legen keine Demo an.

**Noch nicht importiert, nur als Hinweis im Bericht:**
- Datenblatt-URL am Material (F13)
- Vorgabe Format am Artikel

## 3g. Listenpreis „ab“ am Produkt (Entscheidung F2, 04.12.2026)

Damit Listen sortieren und der Preisfilter funktionieren, schreibt Mensura je aktivem Produktprofil den Preis der
**Startkonfiguration** als Shopware-Preis ans Produkt: Vorgaben des Profils, Startformat-Regel (3.1), Standard-Kundengruppe
des Verkaufskanals, netto; brutto mit dem Steuersatz des Produkts. Geschrieben wird nur bei Änderung auf den Cent.

- **Nur Anzeige „ab“.** Verkauft wird immer zum Preis der Engine (calculate, Warenkorb); der Shopware-Preis wird für
  Mensura-Positionen nie verwendet. Die Kennzeichnung „ab“ in Listen macht das Frontend: Produkte mit
  `product.extensions.ldMensura` und dessen `active` (Profil, in Listen und Slidern mitgeladen) zeigen „ab“.
- **Auslöser:** Schreiben in Mensura-Stammdaten (Kalkulation, Material, Optionspreise, Profil … – im Admin wie im Import)
  merkt einen Lauf vor; am Ende des Requests bzw. Befehls geht **eine** Nachricht in die Queue (`ListPriceSyncTrigger`,
  `ListPriceSyncHandler`). Von Hand: `bin/console mensura:prices:sync [--dry-run]`.
- **Nach einem Plugin-Update** erst den Cache leeren, sonst ist der Befehl im selben Aufruf noch unbekannt (alter Container):
  `docker/sw "bin/console plugin:update LdMensura && bin/console cache:clear && bin/console mensura:prices:sync"`.
- Ein Lauf rechnet alle aktiven Profile (Testshop: 65 Profile, etwa 40–55 s im Queue-Worker). Profile ohne gültigen Startpreis
  (z. B. Pflichtgruppe ohne Vorauswahl) oder ohne Storefront-Sichtbarkeit bleiben unverändert und stehen im Bericht.

## 4. Standardformel (Engine)

```
B, H           = Endformat + Formatzugaben der Optionen (mm), ggf. gedreht
Fläche         = max(Mindestfläche, aufrunden(B × H / 1e6 × Menge, Flächenrundung)) ÷ Menge   (je Position, Standard;
                 bei areaScope = piece wie bisher je Stück)
Umfang         = 2 × (B + H) / 1000
Menge          = Motive × Stück je Motiv
Satz/m²        = (Materialpreis[Staffel] + Σ per_area) × Π factor
Stückpreis     = Satz/m² × Fläche + Grundpreis/Stk + Σ per_piece + Umfang × Σ per_perimeter + Bohrungen/Stk × Σ per_hole
Zwischensumme  = Stückpreis × Menge + Motive × (Grundpreis/Motiv + Σ per_motif) + Rüstkosten + Σ per_order
Zwischensumme  = Zwischensumme × (1 − Staffelrabatt) × (1 + Σ percent) × (1 + Preisfaktor)
Logistik       = Σ Logistikanteile (nur VK, 3d.2)                                   (geplant, 3d)
Pauschalen     = Σ per_order × dieselben Faktoren (nur VK, Vertrag 20.12.2026)
Gesamt         = runden(max(Mindestpreis, Zwischensumme + Logistik − Pauschalen) + Pauschalen)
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
| „ab“-Preis | `fromPricePerSqm` = (Materialpreis + Preisanteile je m² aus Kalkulation, Material, Produktprofil) × (1 + Profil-Aufschlag % + Profil-Material-Aufschlag %) × (1 + Kundengruppen-Aufschlag %), ohne Optionen, Staffeln und Mindestpreis; mit Gruppenstaffel am Material ersetzt deren VK je Einheit den Materialpreis, ohne doppelten Aufschlag (2c) |
| `base_area` | Optionswert ersetzt den Materialpreis je m² samt Material-Staffel (Sticker-Zuschnitt) |
| Preistabelle | spezifischste passende Tabelle (alle Schlüsselwerte gewählt; mehr Schlüssel und Material vor ohne); Zeile mit größter Auflage ≤ Menge (darunter die erste); `total` wird auf den Stück-Preis der Zeile umgerechnet. Hat die Kalkulation Tabellen, aber keine passt → `price.not_available` |
| Aufschläge VK | Produktprofil (% + je Material %) vor dem Mindestpreis; Mindestpreis = max(Material bzw. Kalkulation, Profil), beim VK ohne Pauschalen je Position (die kommen danach dazu); hat die Kundengruppen-Regel einen eigenen `minimumPriceSale`, ersetzt er Material/Kalkulation und ist schon Gruppenpreis (ohne Aufschlag, Vertrag 20.12.2026); **Kundengruppen-Aufschlag nach dem Mindestpreis** (auch der Mindestpreis steigt), danach Rundung (Regel der Kundengruppe vor Kalkulation, sonst Cent). Ein Satz aus einer Gruppenstaffel ist davon ausgenommen (2c) |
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

Eintrag **Mensura** unter dem gemeinsamen Hauptpunkt „Lohndruckerei“ (seit 21.12., DESIGN.md 7.44); die Bereiche sind
Reiter der Einrichtungsseite (erweiterbar über `module/ld-mensura/constants.js`):
Übersicht · Produktprofile · Kalkulationen · Materialien · Optionen · Optionssets – später z. B. Formeln testen, Produktzuordnung,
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
   Live-Preis, Liefertermin + Annahmeschluss, Konfiguration in der URL, Upload (Angebot als PDF: in LdOrdo); umschaltbar je Profil,
   optional durch den Kunden, mit Testbetrieb; dazu Warenkorb/Bestellung + Schnappschuss
6a. LieferLotse: Feld `attributes` in der Lieferantenposition + Mensura-Subscriber auf `SupplierOrderBuiltEvent`
6b. Logistikanteil (unsichtbar im VK, Vorschläge aus Vectura): Konzept und Schritte in 3d, Schnittstelle INTEGRATION.md 7
7. Weitere Artikel (Folien, Banner …) – eigene Kalkulationen/Formeln. Folien: Analyse, Entscheidungen und fehlende
   Funktionen in [FOLIEN.md](FOLIEN.md); Grundsatz: keine Sonderbereiche, nur die bestehenden Masken und den Konfigurator
   allgemein erweitern; **Modul Teilung** (Rollen- und Plattenware) als eigener Baustein der Engine
