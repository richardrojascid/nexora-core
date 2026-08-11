<?php
declare(strict_types=1);

/**
 * Generador mínimo de XLSX (OOXML) sin dependencias externas.
 * Usa ZipArchive + celdas inlineStr (sin sharedStrings).
 * No incluye gráficos nativos de Excel; la UI web renderiza charts.
 */
class SimpleXlsxWriter
{
    /**
     * @param array<string, list<list<mixed>>> $sheets nombre => filas (cada fila = lista de celdas)
     */
    public static function write(string $filepath, array $sheets): void
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException(
                'La extensión PHP ZipArchive no está disponible. Es necesaria para generar archivos XLSX.'
            );
        }
        if ($sheets === []) {
            throw new InvalidArgumentException('Se requiere al menos una hoja.');
        }

        $sheetNames = array_keys($sheets);
        $sheetFiles = [];
        $i = 1;
        foreach ($sheets as $name => $rows) {
            $safeName = self::sanitizeSheetName((string) $name);
            $sheetFiles[] = [
                'name' => $safeName,
                'path' => 'xl/worksheets/sheet' . $i . '.xml',
                'xml' => self::buildSheetXml(is_array($rows) ? $rows : []),
            ];
            $i++;
        }

        $zip = new ZipArchive();
        $opened = $zip->open($filepath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($opened !== true) {
            throw new RuntimeException('No se pudo crear el archivo XLSX en: ' . $filepath);
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypesXml($sheetFiles));
        $zip->addFromString('_rels/.rels', self::rootRelsXml());
        $zip->addFromString('xl/workbook.xml', self::workbookXml($sheetFiles));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelsXml($sheetFiles));
        $zip->addFromString('xl/styles.xml', self::stylesXml());
        foreach ($sheetFiles as $sheet) {
            $zip->addFromString($sheet['path'], $sheet['xml']);
        }
        $zip->close();
    }

    private static function sanitizeSheetName(string $name): string
    {
        $name = preg_replace('/[\\\\\/\?\*\[\]:]/', '', $name) ?? $name;
        $name = trim($name);
        if ($name === '') {
            $name = 'Hoja';
        }
        if (mb_strlen($name) > 31) {
            $name = mb_substr($name, 0, 31);
        }
        return $name;
    }

    /** @param list<list<mixed>> $rows */
    private static function buildSheetXml(array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>';

        foreach ($rows as $rIdx => $row) {
            if (!is_array($row)) {
                continue;
            }
            $rowNum = $rIdx + 1;
            $xml .= '<row r="' . $rowNum . '">';
            foreach (array_values($row) as $cIdx => $value) {
                $col = self::colLetter($cIdx);
                $ref = $col . $rowNum;
                if (is_int($value) || is_float($value)) {
                    $xml .= '<c r="' . $ref . '"><v>' . self::xmlNumber($value) . '</v></c>';
                } elseif ($value === null || $value === '') {
                    $xml .= '<c r="' . $ref . '"/>';
                } else {
                    $text = self::escapeXml((string) $value);
                    $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">'
                        . $text . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        $xml .= '</sheetData></worksheet>';
        return $xml;
    }

    private static function colLetter(int $index): string
    {
        $index += 1;
        $letters = '';
        while ($index > 0) {
            $index--;
            $letters = chr(65 + ($index % 26)) . $letters;
            $index = intdiv($index, 26);
        }
        return $letters;
    }

    private static function xmlNumber(int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        if (!is_finite($value)) {
            return '0';
        }
        $s = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
        return $s === '' || $s === '-' ? '0' : $s;
    }

    private static function escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @param list<array{name:string,path:string,xml:string}> $sheets */
    private static function contentTypesXml(array $sheets): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        foreach ($sheets as $i => $sheet) {
            $n = $i + 1;
            $xml .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" '
                . 'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        $xml .= '</Types>';
        return $xml;
    }

    private static function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    /** @param list<array{name:string,path:string,xml:string}> $sheets */
    private static function workbookXml(array $sheets): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>';
        foreach ($sheets as $i => $sheet) {
            $n = $i + 1;
            $xml .= '<sheet name="' . self::escapeXml($sheet['name']) . '" sheetId="' . $n
                . '" r:id="rId' . $n . '"/>';
        }
        $xml .= '</sheets></workbook>';
        return $xml;
    }

    /** @param list<array{name:string,path:string,xml:string}> $sheets */
    private static function workbookRelsXml(array $sheets): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($sheets as $i => $_sheet) {
            $n = $i + 1;
            $xml .= '<Relationship Id="rId' . $n . '" '
                . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" '
                . 'Target="worksheets/sheet' . $n . '.xml"/>';
        }
        $xml .= '<Relationship Id="rId' . (count($sheets) + 1) . '" '
            . 'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" '
            . 'Target="styles.xml"/>';
        $xml .= '</Relationships>';
        return $xml;
    }

    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
            . '<borders count="1"><border/></borders>'
            . '<cellStyleXfs count="1"><xf/></cellStyleXfs>'
            . '<cellXfs count="1"><xf/></cellXfs>'
            . '</styleSheet>';
    }
}
