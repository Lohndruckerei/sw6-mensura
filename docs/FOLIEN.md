# Folienprodukte in Mensura – Analyse und fehlende Funktionen

Stand 29.11.2026. Grundlage: lohndruckerei.eu „Weisse Folie mit Druck“ (OFSKD.1), „3D Autofolie“ (DH11495),
„Folie Logo Konturschnitt“ (sticker-4181) samt Info-Texten; Comdatek connect Kategorien 2111 (Standard Folien),
2112 (Etiketten/Sticker auf Rolle & Sammelbogen), 2114 (Fahrzeugfolien); Comdatek-Excel Kat. 57 (PRODUKTBEISPIELE.md).

## 1. Was die Folienprodukte heute können (lohndruckerei.eu)

| Bereich | Heute im Shop | Mensura heute |
|---|---|---|
| Format | B × H mm × Stück, frei | ✅ |
| Preis | €/m² mit Quadratmeter-Staffel über die **Gesamtfläche** (z. B. ab 5 m² günstiger), Mindestfläche 1 m² je Position | ✅ Staffelbasis Gesamtfläche, `minArea`, `areaScope = total` |
| Material | 2–12 Folien je Produkt, gruppiert nach Haltbarkeit (monomer 2–4 J, polymer 5–7 J, gegossen 7–10 J, Spezial), je Material **Druckbreite** (1.330 / 1.480 / 1.500 mm, „1.560 ohne Laminat“) und Datenblatt | ⚠️ Material ja; **keine Gruppen/Überschriften**, **keine Rollenbreiten**, **keine Datenblätter** |
| Druck | 1 Motiv / mehrseitiges PDF; bei Transparentfolie 100 % / 200 % Farbe | ✅ Motive, Optionen |
| Laminat | bis 11 Laminate, je Material eingeschränkt (OneVision-Laminat nur für Lochfolie, 3D-Cast nur für Cast-Folie), Preis je m² | ✅ Optionswerte je Material, Bedingungen |
| Schneiden | nicht schneiden (auf Rolle) / durchschneiden / Konturschnitt; maschinell bis 1,2 × 1,2 m, größer von Hand | ⚠️ Optionen ja; **keine format­abhängige Verfügbarkeit oder Preisänderung** |
| Plott/Sticker | angeschnitten; entgittert + Übertragungspapier; Mindestgröße 25 mm je Element | ⚠️ Optionen ja; **keine Mindest-Elementgröße** |
| Teilung | Formate über Druckbreite: Bahnen mit 10 mm Überlappung; Folie ohne Laminat bis 50 mm breiter | ❌ Format ist hart auf `widthMax` begrenzt |
| Produktionszeit | 5 / 4 / 3 / 2 / 1 / 0,5 Arbeitstage mit Aufpreis, Liefertermin + Annahmeschluss | ✅ Lieferzeit-Gruppe, Kalender |
| Laminat + Eilproduktion | Hinweis: Laminat erst nach 24–72 h Auslüften, kurze Produktionszeit nicht empfohlen | ❌ Lieferzeit-Verfügbarkeit kennt nur Material/Menge/Fläche, nicht gewählte Optionen; Optionen können keine Tage aufschlagen |
| Daten | kein Check / Daten-Check + 4,90 € / offene Daten + 29,00 € je Position | ✅ `per_order`, nie vorausgewählt |
| Fertigung | überwiegend eigene Produktion, künftig auch Comdatek | ⚠️ Lieferant je Kalkulation/Material; „eigene Produktion“ ist bisher nur „kein Lieferant“ |

## 1b. Comdatek-Folien (connect, Stand 29.11.2026)

| Produkt (Kategorie) | Aufbau | Bemerkung für Mensura |
|---|---|---|
| PVC-frei 2 J / monomer 4 J / polymer 7 J / gegossen 10 J, Lochfolien (2111) | 4 Schritte wie Platten: Material → Endformat → Auflage (Motive × Stück) → Druck & Weiterverarbeitung. **Materialfilter** als Chips (ablösbar / permanent / Luftkanal), z. B. 18 polymere Folien (Orajet 3551/3591, GF E2xx, Milchglas, Gold/Silber). Optionen: Farbigkeit 4/0, Laminat (ohne / matt / glänzend / Anti-Graffiti), Schneiden (rechteckig / Kontur / rund), Tapen (ja/nein), Zuschnitt (ohne Trägerrand durchgeschnitten / mit Trägerrand entgittert / nicht entgittert / Sammelbogen) | Bereits abbildbar (wie Green Stick, PRODUKTBEISPIELE). Orajet 3551 weiß: 10,00 €/m² + 0,10 €/Stk, Mindestpreis 8,50 € (EK). **Keine Breitengrenze im Konfigurator** (5.000 × 1.500 mm wird angenommen) – Teilung macht Comdatek selbst, Rollenbreiten (F1–F3) betreffen nur die eigene Produktion |
| Plottfolien (2114/2111) | Material Oracal 621 / 631 / 751C, **Folienfarbe aus 62 Farben**, 0/0 unbedruckt, Konturschnitt, Tapen, **Entgitterung** als Positiv / Negativ / beides / nicht | Farbe = Optionsgruppe mit vielen Werten; **Farbfeld-Darstellung** fehlt (F15) |
| Fahrzeugdruckfolien (2114) | Materialfilter nach **Anwendung**: Fenster, Fahrzeug-Teilbeklebung 2D, Vollbeklebung 3D (Cast) | Anwendungsfälle gibt es in Mensura (v0.4.0), aber **kein Filter im Konfigurator** (F14) |
| Etiketten/Sticker auf Rolle & Sammelbogen (2112) | wie Kat. 62 (PRODUKTBEISPIELE, „Option ersetzt die Preisbasis“) | ✅ bereits abgebildet |

## 2. Entscheidungen (29.11.2026, Benutzer)

**E-F0 Grundsatz: keine Sonderbereiche, einheitliche Werkzeuge.** Für Folien entsteht **kein eigener Bereich** in
Mensura. Erweitert werden nur der Konfigurator und die bestehenden Pflegemasken im Backend (Kalkulation, Material,
Optionsgruppe/-wert, Produktprofil). Jedes Produkt – Platten, Folien, Banner – wird mit denselben Werkzeugen
konfiguriert. Alle Funktionen unten sind deshalb **allgemein** formuliert (z. B. „Rohformat“ statt „Folienbreite“).

**E-F0a Teilung als eigenes Modul.** Die Teilung wird als **eigenes Mensura-Modul** gebaut (Service in der Engine plus
Pflegefelder in den vorhandenen Masken). Sie gilt für **Rollenware** (Folie, Banner: feste Breite, Länge frei) und für
**Plattenware** (große Schilder: Teilung nach dem möglichen Plattenformat, z. B. 1.500 × 3.050 mm, Stoß ohne
Überlappung). Die Folienregeln unten sind der erste Anwendungsfall.

**E-F1 Leitbild: Comdatek-Konfigurator.** Folienprodukte der Lohndruckerei werden genauso konfiguriert wie die
Comdatek-Produkte (4 Schritte Material → Endformat → Auflage → Druck & Weiterverarbeitung, gleiche Optionsgruppen).
Der Comdatek-Konfigurator ist maßgeblich; die Lohndruckerei-Produkte werden später nach diesem Vorbild eingebunden.

**E-F2 Fertigung: ein Material/Produkt, mehrere Quellen.** Dasselbe Material kann in der eigenen Produktion oder bei
Comdatek (bzw. weiteren Lieferanten) gefertigt werden. Wer fertigt, entscheidet Ordo bzw. ein Mitarbeiter je Auftrag.

**E-F3 Rollenbreiten und Ränder.**
- Je Material werden die **möglichen Rollenbreiten** gepflegt, z. B. 1.060 / 1.370 / 1.520 / 1.600 mm.
- Je Schnittart gibt es einen **nicht bedruckbaren Rand**: Durchschneiden bzw. Schnitt auf Endformat −100 mm
  (Schnittmarken), nicht schneiden auf Rolle −30 mm. Das **Netto-Maß** (Rollenbreite − Rand) ist die Grundlage der Teilung.
- Rollenbreiten und Ränder sind **je Material im Backend konfigurierbar**.

**E-F4 Teilung in Bahnen.**
- Die Optionsgruppe „Teilung“ **erscheint nur, wenn das gewünschte Format in keines der möglichen Rohformate passt**
  (Rolle: Netto-Breite; Platte: Netto-Breite × Netto-Höhe), geprüft in beiden Ausrichtungen. Passt es, entfällt die Gruppe
  samt Pauschale. Ändert der Kunde das Format so, dass es wieder passt, verschwindet die Gruppe wieder.
- Die **Formatgrenze der Kalkulation** (`widthMax`/`heightMax`) bleibt das absolute Maximum (z. B. 20.000 mm); bei
  Materialien mit Rohformaten darf das Format bis dahin über dem Rohformat liegen, dann mit Teilung.
- Werte mit **eigener Pauschale je Position**, im Backend pflegbar, z. B.:
  | Wert | Kunde gibt an | Pauschale |
  |---|---|---|
  | Automatische Teilung | Richtung automatisch / horizontal / vertikal | + 5 € |
  | Teilung nach Kundenwunsch | Anzahl Bahnen und Richtung horizontal / vertikal | + 10 € |
  | Individuelle Teilung | Kommentar; Prüfung durch Mitarbeiter in Proba und Ordo; nur hier horizontal **und** vertikal im selben Motiv | + 15 € |
- **Überlappung** kann der Kunde angeben, Standard 15 mm (Vorgabe je Kalkulation/Material).
- **Automatik = geringster Verschnitt:** Mensura probiert alle Rollenbreiten, alle Bahnen **in derselben Richtung**
  (alle horizontal oder alle vertikal); keine gemischten Richtungen.
- **Preis = Endformat** (Fläche wie bisher) **+ Pauschale** des gewählten Teilungswerts; Überlappung und Verschnitt werden
  nicht berechnet.

**E-F5 Schneiden.**
- **Nicht schneiden (auf Rolle):** ohne Aufpreis.
- **Durchschneiden / Schnitt auf Endformat:** maschinell, kein Handschnitt-Sonderfall. Preis =
  Fläche je Stück × Aufpreis €/m² × Gesamtstückzahl **+ Einrichtepauschale** für die Maschine.
- **Freiform-Konturschnitt:** nur bis zur größten Netto-Breite für das gewählte Format; darüber nur mit Teilung in Bahnen,
  wobei auch **zwischen Formen** geteilt wird. Der Kunde bekommt bei Konturschnitt einen **Hinweis auf die verfügbaren
  Folienbreiten**; nach dem Datenupload weist Proba darauf hin, wenn das Maximalmaß überschritten wird.

**E-F6 Laminat und kurze Produktionszeit.** Keine Einschränkung der Produktionszeit. Die Auslüftzeit steht in der
Artikelbeschreibung. Wählt der Kunde Laminat und eine Produktionszeit unter der empfohlenen Auslüftzeit, bekommt er nur
einen **Hinweis**: „Die empfohlene Auslüftzeit wird unterschritten – auf eigenes Risiko.“

**E-F7 EK bei mehreren Quellen.** Margenanzeige und Testrechner zeigen den EK **je Lieferant bzw. Quelle
auswählbar** (Auswahl der Quelle, z. B. „Eigene Produktion“ / „Comdatek“). Der VK bleibt für alle Quellen gleich.

## 3. Fehlende Funktionen

| # | Funktion | Umsetzung (Vorschlag) | Aufwand |
|---|---|---|---|
| F1 | **Rohformate je Material** (Material-Maske) | Liste von Rohformaten: Rolle = Breite (Länge frei, z. B. 1.060 / 1.370 / 1.520 / 1.600 mm), Platte = Breite × Höhe (ersetzt das bisherige Einzelfeld Rohformat `sheetWidth/sheetHeight`); Standard-Überlappung bzw. Stoß je Material. Materialien ohne Rohformate (z. B. Comdatek) bleiben bei `widthMax/heightMax` ohne Teilung | klein |
| F2 | **Nicht bedruckbarer Rand je Optionswert** (Optionswert-/Zuordnungsmaske) | Optionswert: `printMargin` mm (z. B. Durchschneiden 100, auf Rolle 30), je Kalkulation/Material überschreibbar; wirkt bei jedem Material mit Rohformaten | klein |
| F3 | **Modul Teilung** (`src/Service/Panelization`) | Für jedes Rohformat und beide Richtungen: Bahnen/Platten = ⌈Maß ÷ (Netto − Überlappung)⌉ (Platte: in beiden Achsen), Wahl nach geringstem Verschnitt, alle Teile gleich ausgerichtet; Ergebnis (Rohformat, Richtung, Teile, Teilmaße, Überlappung, Verbrauch) in Rechenweg, Payload, Schnappschuss und an Produktion/Lieferant. Unit-Tests mit Folien- und Schilderbeispielen | mittel |
| F4 | **Bedingt sichtbare Optionsgruppe** | allgemeine Regel an der Optionsgruppe (z. B. „nur bei Übergröße“), hier für die Gruppe „Teilung“ nur bei Übergröße (Regel an der Gruppe, z. B. `visibleWhen: oversize`), sonst entfällt sie samt Pauschale; Engine prüft serverseitig | klein–mittel |
| F5 | **Eingaben am Optionswert** | Werte können Eingabefelder haben: Zahl (Bahnen, Überlappung mm), Auswahl (Richtung), Freitext (Kommentar bei individueller Teilung); Prüfung gegen Netto-Breite, Werte in Konfiguration, Schnappschuss und an Proba/Ordo | mittel |
| F6 | **Konturschnitt bis Netto-Breite** | Formatprüfung je Schnittart: Konturschnitt über der größten Netto-Breite nur mit Teilung; Hinweis mit den verfügbaren Breiten | klein |
| F7 | **Preisanteil auf Endformat-Fläche** | Preisanteil `per_area` wahlweise auf die tatsächliche Fläche (Fläche je Stück × Stück) statt auf die abgerechnete Fläche mit Mindestfläche (Durchschneiden) | klein |
| F8 | **Hinweisregel Laminat + Produktionszeit** | Optionswert (Laminat): empfohlene Mindest-Produktionszeit in Arbeitstagen; darunter Hinweis „auf eigenes Risiko“ im Konfigurator, im Warenkorb und im Schnappschuss | klein |
| F9 | **Mehrere Quellen je Material** | Material: Liste von Quellen (eigene Produktion oder Lieferant) mit eigenen EK-Preisanteilen und Lieferantencodes; VK bleibt eins. Schnappschuss enthält alle Quellen mit EK, Ordo/Mitarbeiter wählt (Ordo-Schnittstelle erweitern); Margenanzeige und Testrechner mit Auswahl der Quelle (E-F7) | mittel |
| F10 | **Mindest-Elementgröße** | Optionswert `minSize` mm (Plott/Kontur: 25 mm) als Hinweis | klein |
| F11 | **Laminat-Breite** | Laminat-Optionswert kann die Netto-Breite begrenzen („1.560 ohne Laminat“) | klein |
| F12 | **Materialgruppen** | Material-Gruppe (übersetzt) oder Merkmal „Haltbarkeit“ als Überschrift in Liste/Kacheln | klein |
| F13 | **Datenblätter je Material** | Material: Dokumente (PDF) mit Titel, im Konfigurator als Link | klein |
| F14 | **Materialfilter-Chips** | Filter über Merkmale/Anwendungsfälle wie bei Comdatek (ablösbar / permanent / Luftkanal; Fenster / 2D / 3D) – Frontend | klein–mittel |
| F15 | **Farbfeld-Darstellung** | Optionsgruppe „Farbfelder“ mit Farbcode/Bild und Suche (Oracal: 62 Farben) – Backend + Frontend | klein |
| F17 | **Teilungsvorschau im Konfigurator** (Frontend) | Maßstäbliche Skizze des Endformats mit Bahnen/Platten, Überlappung (schraffiert), nicht bedruckbarem Rand, Rollenbreite und Maßen; Umschalter horizontal/vertikal, Anzahl Bahnen (+/−), Überlappung; nach dem Upload mit dem Motiv im Hintergrund. Daten liefert das Modul Teilung (F3) über die Store-API, das Frontend zeichnet nur. Vorbild: Photowall „Bahnen anzeigen / Lineal anzeigen“ (gestrichelte Bahnlinien über dem Motiv, Maßlineal) – dort ohne Einstellmöglichkeit | mittel |
| F16 | **Proba-Anschluss** | Max. Druckmaß, Teilung und Schnittart im Payload/Schnappschuss, damit Proba nach dem Upload Übergrößen und Teilung prüfen kann (INTEGRATION.md ergänzen) | klein (Mensura) |

Alle Felder kommen in die **bestehenden Masken** (Material, Optionsgruppe, Optionswert/Zuordnung, Kalkulation, Testrechner);
es gibt keinen Menüpunkt „Folien“. Die Teilung wird zusätzlich in KONZEPT.md als Modul beschrieben.

Reihenfolge (Vorschlag): F1–F3 + F6 + F7 (Rechenkern) → F4 + F5 (Teilung im Konfigurator) → F8, F10, F11 →
F9 (Quellen, mit Ordo abstimmen) → F12–F15 (Darstellung) → F16 (mit Proba).

## 3a. Umsetzungsstand (29.11.2026, Branch `backend/teilung`)

| # | Stand |
|---|---|
| F1 Rohformate | ✅ Material `rawFormats`, `panelization` (Teilung erlaubt), `panelOverlap`; Admin: Material → Reiter Format → Karte „Rohformate & Teilung“ |
| F2 Rand | ✅ Optionswert `printMargin`, Zuordnung Kalkulation × Wert `printMargin` (abweichend) |
| F3 Modul Teilung | ✅ `src/Service/Panelization/Panelizer.php` (Rolle und Platte, Richtung, Kundenwunsch, geringster Verschnitt), Tests `PanelizerTest` |
| F4 Gruppe nur bei Übergröße | ✅ Optionsgruppe `visibleWhen = oversize` (Engine blendet sie sonst samt Pauschale aus) |
| F5 Eingaben | ✅ Backend/Vertrag: `configuration.panelization {direction, panels, overlap, comment}`; Admin-Testrechner mit Eingaben und Skizze. ✅ Shop-Konfigurator (Branch `frontend/teilung`): Eingaben je Teilungsart (auto: Richtung + Überlappung; Kundenwunsch: + Bahnen; individuell: Kommentar), Vorschlag „Auf N Bahnen setzen“, Hinweis mit verfügbaren Breiten |
| F6 Konturschnitt bis Netto-Breite | ✅ über Rand + Teilung; Hinweis mit Plan (`panelization.applied`) |
| F7 `per_area_net` | ✅ Preisanteil „€ je m² Endformat (ohne Mindestfläche)“ |
| F8 Hinweis Produktionszeit | ✅ Optionswert `minDeliveryDays` → Hinweis `delivery.below_recommended` |
| F17 Vorschau im Shop | ✅ (Branch `frontend/teilung`) maßstäbliche Skizze aus `panelization.plan.pieces`: Bahnen gestrichelt, Überlappung schraffiert, Lineal mit Gesamt- und Teilmaßen, Schalter „Bahnen anzeigen / Lineal anzeigen“ – kompakt und geführt. Noch offen: Motiv im Hintergrund nach dem Upload (mit Proba) |
| F9–F16 | offen (Quellen je Material, Mindest-Elementgröße, Laminat-Breite, Materialgruppen, Datenblätter, Filter-Chips, Farbfelder, Proba) |

Musterprodukt: `bin/console mensura:demo:folie` legt „Weiße Folie mit Druck (Muster)“ an (MENSURA-MUSTER-FOLIE, 10 Folien,
Laminate, Schnitt, Teilung, Daten, Produktionszeiten 5–0,5 AT). Bekannte Preise aus dem Shop: 15,70 €/m², ab 5 m² 13,28 €/m²,
min. 1 m², Daten-Check 4,90 €, offene Daten 29,00 €; alles andere sind Testwerte. Vertrags-Beispielfälle `folie-muster-*`.

## 4. Offene Punkte

1. Pflege der Lohndruckerei-Folienpreise (EK eigene Produktion: Material, Tinte, Laminat, Maschine) – Quelle der Werte.
