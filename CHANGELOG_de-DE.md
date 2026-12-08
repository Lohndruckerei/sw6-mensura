# Änderungen

## 0.5.0 (08.12.2026)
Stand seit 0.4.0 (07.11.2026). Alle Punkte sind im Testshop LD-DEV geprüft.

**Konfigurator (Shop)**
- Darstellungen „Kompakt“, „Geführt“, „Einfach“ und „Kacheln“ (eine Frage je Schritt, Preis auf jeder Kachel), wählbar
  je Produktprofil und Material; Kacheln mit Preisen je Wahl (`alternatives`)
- Bohrungen (Bohrbilder, Durchmesser nach ISO 273, Randabstand, Zählung je Motiv aus Proba, Bestellsperre ohne Zählung)
- Wiederholauftrag (`repeatOf`, Bestellnummer + Position), Hinweis bei doppelter Konfiguration
- Startformat je Kalkulation, „ab“-Preis am Produkt, SEO-Zusammenfassung, Piktogramme, schnellere Ladezeit

**Kalkulation**
- Eigene VK-Staffel je Kundengruppe (vorläufig, KONZEPT 2c) und Assistent „Gewerbe = Wiederverkäufer + %“
- Logistikanteil, Versandklasse und Abholung
- Margenschutz (KONZEPT 3.5a): Zielmarge 30 % / Mindestmarge 25 % als Einstellung, je Kalkulation überschreibbar;
  Margen-Ampel an Material, Staffelstufen und Optionen; Warnung beim Speichern; VK-Vorschlag mit Sammelfunktion;
  Stufen angleichen; Untergrenze für Gruppenpreise (schaltbar, vorerst aus)
- Testrechner mit EK, Deckungsbeitrag und Marge (nur mit EK-Recht)

**Schnittstellen für andere Plugins**
- Payload `ldMensura.print` (Druckangaben), `ldMensura.hints` (Hinweise), Versandklasse, Annahmeschluss-Standard
- Vokabular-Dienst für Opus, Lieferanten und Materialcodes aus dem LieferLotse (lose gekoppelt)

**Sortiment-Import** (`mensura:import:xlsx`)
- Import aus der Excel-Vorlage mit Probelauf; Optionsregeln, Merkmale, Versandklasse, Aufräumen (`mensura:import:cleanup`)
- Leere Zellen ändern nichts; Positionen verschieben sich nicht mehr bei Teildateien
- Neue Spalten: Rundungen und Grenzen der Kalkulation, Preisfaktor, Kundengruppen-Aufschlag, Staffeln EK/VK je Material
  und Kalkulation, Optionswerte (Name EN, Badges, Zugabe, Verfügbarkeit, Bild, Lieferantencode), Bohr-Einstellungen

**Administration**
- Admin-Design 1.8.2 (gemeinsames Design der Lohndruckerei-Plugins), Lückenliste, Kennzahlen in Kopfkarten

Offen für später: Import von Zubehör, Anwendungsfällen und Logistikanteil; Mindestformat, Stanzungen, freie Eingabe;
Angebot als PDF.
