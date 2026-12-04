<?php

declare(strict_types=1);

namespace Lohndruckerei\Mensura\Service\Import;

/**
 * Liest eine xlsx-Datei ohne Fremdbibliothek (ZipArchive + SimpleXML): je Blatt die Zeilen als Liste von Zellwerten.
 * Werte: Texte (geteilt oder inline) als string, Zahlen als string in Punktschreibweise wie in der Datei, Wahrheitswerte
 * als "1"/"0", leere Zellen als "". Formeln liefern ihren gespeicherten Wert. Keine Formatierung, keine Datumswandlung.
 */
final class XlsxReader
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * @return array<string, list<array<int, string>>> Blattname → Zeilen (Zeile 1 zuerst) → Spalte (0-basiert) → Wert
     */
    public static function read(string $path): array
    {
        if (!is_file($path)) {
            throw new \RuntimeException(\sprintf('Datei nicht gefunden: %s', $path));
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException(\sprintf('Keine gültige xlsx-Datei: %s', $path));
        }
        try {
            $shared = [];
            $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($sharedXml !== false) {
                foreach (self::xml($sharedXml)->children(self::NS)->si as $si) {
                    $shared[] = self::text($si);
                }
            }
            $workbook = self::xml((string) $zip->getFromName('xl/workbook.xml'));
            $targets = [];
            foreach (self::xml((string) $zip->getFromName('xl/_rels/workbook.xml.rels'))->children() as $rel) {
                $targets[(string) $rel->attributes()['Id']] = (string) $rel->attributes()['Target'];
            }
            $sheets = [];
            foreach ($workbook->children(self::NS)->sheets->sheet as $sheet) {
                $relId = (string) $sheet->attributes(self::NS_REL)['id'];
                $target = $targets[$relId] ?? null;
                if ($target === null) {
                    continue;
                }
                $file = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . $target;
                $content = $zip->getFromName($file);
                if ($content === false) {
                    continue;
                }
                $sheets[(string) $sheet->attributes()['name']] = self::rows(self::xml($content), $shared);
            }

            return $sheets;
        } finally {
            $zip->close();
        }
    }

    /**
     * @param list<string> $shared
     *
     * @return list<array<int, string>>
     */
    private static function rows(\SimpleXMLElement $sheet, array $shared): array
    {
        $rows = [];
        foreach ($sheet->children(self::NS)->sheetData->row ?? [] as $row) {
            $number = (int) $row->attributes()['r'];
            $cells = [];
            $next = 0;
            foreach ($row->children(self::NS)->c as $cell) {
                $attributes = $cell->attributes();
                $column = isset($attributes['r']) ? self::column((string) $attributes['r']) : $next;
                $next = $column + 1;
                $type = (string) ($attributes['t'] ?? '');
                $value = isset($cell->children(self::NS)->v) ? (string) $cell->children(self::NS)->v : '';
                $cells[$column] = match ($type) {
                    's' => $shared[(int) $value] ?? '',
                    'inlineStr' => self::text($cell->children(self::NS)->is),
                    default => $value,
                };
            }
            // fehlende Zeilen (leer) auffüllen, damit Zeilennummer = Index + 1 bleibt
            while ($number > 0 && \count($rows) < $number - 1) {
                $rows[] = [];
            }
            $rows[] = $cells;
        }

        return $rows;
    }

    private static function column(string $reference): int
    {
        $letters = (string) preg_replace('/[^A-Z]/', '', strtoupper($reference));
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (\ord($letter) - 64);
        }

        return $index - 1;
    }

    private static function text(?\SimpleXMLElement $element): string
    {
        if ($element === null) {
            return '';
        }
        $text = '';
        foreach ($element->xpath('.//*[local-name()="t"]') ?: [] as $node) {
            $text .= (string) $node;
        }

        return $text;
    }

    private static function xml(string $content): \SimpleXMLElement
    {
        $xml = simplexml_load_string($content, \SimpleXMLElement::class, \LIBXML_NONET);
        if ($xml === false) {
            throw new \RuntimeException('xlsx: ungültiges XML');
        }

        return $xml;
    }
}
