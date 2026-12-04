"""Erzeugt sortiment-mini.xlsx: kleines Artikel-Template für ImportXlsxTest (gleicher Aufbau wie das echte Template:
Zeile 1 Spaltenname, Zeile 2 Zielfeld, Daten ab Zeile 3). Ohne Fremdbibliothek.

    python3 -I tests/Backend/fixtures/import/erzeugen.py
"""
import os, zipfile
from xml.sax.saxutils import escape

B, E = 'bestätigt', 'Entwurf'
SHEETS = {
    'Anleitung': [['Mini-Template für den Test'], ['–']],
    'Kategorien': [['Kategorie-Pfad', 'Name', 'Status'], ['category', 'category.name', '–'], ['Test', 'Test', B]],
    'Artikel': [
        ['Artikelnummer', 'Status', 'Name', 'Profil-Art', 'Darstellung', 'Kalkulationen', 'Materialien', 'Breite min mm', 'Mindestmenge', 'Mengenstufen', 'Vorgabe Format', 'Optionsregeln'],
        ['product.productNumber', '–', 'product.name', 'type', 'layout', 'calculationId', 'materialId', 'widthMin', 'minQuantity', 'quantitySteps', 'defaults', 'options'],
        ['SW-T1', B, 'Testfolie', 'general', 'guided', 'folie-test', 'mat-a;mat-b', 100, 1, '1;5;10', '', 'laminat=restrict:matt, kein-laminat; laminat@mat-a=fixed:matt'],
        ['SW-T2', B, 'fehlt im Shop', 'general', 'compact', 'folie-test', '', '', '', '', '', ''],
        ['SW-T3', E, 'Entwurf', 'general', 'compact', 'folie-test', '', '', '', '', '', ''],
    ],
    'Kalkulationen': [
        ['Technischer Name', 'Name', 'Lieferant', 'Lieferantencode', 'Einheit', 'Formatmodus', 'Breite min', 'Breite max', 'Drehen erlaubt', 'Mindestfläche m²', 'Staffelbasis', 'Einrichten VK', 'Grundpreis/Stk EK', 'Grundpreis/Stk VK', 'Mengenstufen', 'Optionsgruppen (Start-Set)', 'Bemerkung', 'Versandklasse', 'Startbreite', 'Starthöhe', 'Status'],
        ['technicalName', 'name', 'supplierId', 'supplierCodes', 'unit', 'formatMode', 'widthMin', 'widthMax', 'allowRotation', 'minArea', 'tierBasis', 'setupPriceSale', 'per_piece EK', 'per_piece VK', 'quantitySteps', 'optionSetId', '–', 'shippingClass', 'startWidth', 'startHeight', '–'],
        ['folie-test', 'Testfolie', 'TESTLIEF', 'K-7', 'area', 'free', 20, 1370, 'ja', 1, 'total_area', '', 0.5, '1,25', '1;2;5', 'laminat', 'nur Test', 'roll', 1000, 700, B],
        ['folie-entwurf', 'Entwurf', '', '', 'area', 'free', 20, 1370, 'ja', 1, 'none', '', '', '', '', '', '', '', '', '', E],
    ],
    'Materialien': [
        ['Technischer Name', 'Kalkulationen', 'Name', 'Name EN', 'Kürzel', 'Gruppe', 'EK je Einheit', 'VK je Einheit', 'VK Gewerbe je Einheit', 'Mindestfläche m²', 'Rollenbreiten mm', 'Teilung erlaubt', 'Gewicht g/m²', 'Eigenschaften', 'Badges', 'Kundentext', 'Versandklasse', 'Abholung', 'Layout', 'Status'],
        ['technicalName', 'calculation_material', 'name', 'name en', 'code', 'properties.group', 'pricePurchase', 'priceSale', 'priceSale[Gewerbe]', 'minArea', 'rawFormats', 'panelization', 'weightPerSqm', 'feature', 'badges', 'description', 'shippingClass', 'pickupAllowed', 'layout', '–'],
        ['mat-a', 'folie-test', 'Material A', 'Material A EN', 'MA', 'monomer', 5, 10, 12, 1, '1330;1500x3050', 'ja', 380, 'Haltbarkeit: 3J', 'innen;außen', 'Text A', 'roll', 'ja', 'simple', B],
        ['mat-b', 'folie-test', 'Material B', '', '', '', 6, 11, '', '', '', 'nein', '', 'Haltbarkeit: 1 - 3 J; Einsatz: außen, innen', '', '', '', 'nein', '', B],
        ['mat-c', 'folie-test', 'Material C', '', '', '', 7, 12, '', '', '', '', '', '', '', '', '', '', '', E],
    ],
    'Staffeln': [
        ['Gehört zu', 'Schlüssel', 'Seite', 'Basis', 'ab', 'Preis', 'Rabatt %', 'Status'],
        ['owner', 'key', 'side', 'basis', 'from', 'price', 'discount', '–'],
        ['material', 'mat-a', 'VK', 'total_area', 5, 8, '', B],
        ['material', 'mat-a', 'VK', 'total_area', 0, 10, '', B],
        ['material', 'mat-a', 'EK', 'total_area', 0, 5, '', B],
        ['material', 'mat-a', 'VK Gewerbe', 'total_area', 0, 12, '', B],
        ['material', 'mat-a', 'VK Gewerbe', 'total_area', 5, 9.5, '', B],
        ['calculation', 'folie-test', 'VK', 'quantity', 10, '', 5, B],
        ['material', 'mat-b', 'VK', 'total_area', 0, 99, '', E],
    ],
    'Optionen': [
        ['Gruppe', 'Gruppe Name', 'Typ', 'Darstellung', 'Pflicht', 'Geltung', 'Hilfetext', 'Wert', 'Wert Name', 'Werktage', 'Versandklasse', 'Status'],
        ['technicalName', 'name', 'type', 'displayType', 'required', 'scope', 'helpText', 'value', 'value name', 'deliveryDays', 'shippingClass', '–'],
        ['laminat', 'Laminat', 'standard', 'select', 'ja', 'position', 'Schützt den Druck.', 'kein-laminat', 'Kein Laminat', '', '', B],
        ['laminat', '', '', '', '', '', '', 'matt', 'Laminat matt', '', 'flat', B],
        ['laminat', '', '', '', '', '', '', 'glanz', 'Laminat glanz', '', '', E],
        ['entwurf-gruppe', 'Entwurf', 'standard', 'radio', 'nein', 'position', '', 'x', 'X', '', '', E],
    ],
    'Optionspreise': [
        ['Kalkulation', 'Material', 'Gruppe', 'Wert', 'Aktiv', 'Standard', '€/m² EK', '€/m² VK', '€/Stk EK', '€/Stk VK', 'setzt voraus', 'schließt aus', 'Status'],
        ['calculationId', 'materialId', 'group', 'optionValueId', 'active', 'isDefault', 'per_area', 'per_area', 'per_piece', 'per_piece', 'requires', 'excludes', '–'],
        ['folie-test', '', 'laminat', 'kein-laminat', 'ja', 'ja', '', '', '', '', '', '', B],
        ['folie-test', '', 'laminat', 'matt', 'ja', 'nein', 2.5, 5, '', '', '', 'laminat:kein-laminat', B],
        ['folie-test', 'mat-a', 'laminat', 'matt', 'ja', 'nein', 3, 6, '', '', '', '', E],
    ],
    'Listen': [
        ['status', 'unit', 'formatMode', 'tierBasis', 'groupType', 'displayType', 'scope', 'profileType', 'layout'],
        [E, 'area', 'free', 'none', 'standard', 'select', 'position', 'general', 'compact'],
        [B, 'piece', 'fixed', 'quantity', 'delivery', 'radio', 'supplier', 'special', 'guided'],
        ['gestrichen', 'length', 'both', 'total_area', '', 'tiles', '', '', ''],
    ],
}

def col(i):
    s = ''; i += 1
    while i: i, r = divmod(i - 1, 26); s = chr(65 + r) + s
    return s

def sheet_xml(rows):
    out = ['<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>']
    for r, row in enumerate(rows, 1):
        out.append(f'<row r="{r}">')
        for c, value in enumerate(row):
            ref = f'{col(c)}{r}'
            if value == '' or value is None:
                continue
            if isinstance(value, (int, float)):
                out.append(f'<c r="{ref}"><v>{value}</v></c>')
            else:
                out.append(f'<c r="{ref}" t="inlineStr"><is><t>{escape(str(value))}</t></is></c>')
        out.append('</row>')
    out.append('</sheetData></worksheet>')
    return ''.join(out)

path = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'sortiment-mini.xlsx')
names = list(SHEETS)
with zipfile.ZipFile(path, 'w', zipfile.ZIP_DEFLATED) as z:
    z.writestr('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
               + ''.join(f'<Override PartName="/xl/worksheets/sheet{i}.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' for i in range(1, len(names) + 1)) + '</Types>')
    z.writestr('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>')
    z.writestr('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
               + ''.join(f'<sheet name="{escape(n)}" sheetId="{i}" r:id="rId{i}"/>' for i, n in enumerate(names, 1)) + '</sheets></workbook>')
    z.writestr('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
               + ''.join(f'<Relationship Id="rId{i}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet{i}.xml"/>' for i in range(1, len(names) + 1)) + '</Relationships>')
    for i, n in enumerate(names, 1):
        z.writestr(f'xl/worksheets/sheet{i}.xml', sheet_xml(SHEETS[n]))
print(path)
