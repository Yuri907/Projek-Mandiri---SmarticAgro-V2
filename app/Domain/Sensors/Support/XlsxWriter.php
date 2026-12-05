<?php

namespace App\Domain\Sensors\Support;

use ZipArchive;

class XlsxWriter
{
    /** Display formats that can be assigned to a column via $columnFormats. */
    public const FORMAT_DATE = 'date';      // yyyy-mm-dd

    public const FORMAT_TIME = 'time';      // hh:mm:ss

    public const FORMAT_2DP = 'decimal2';   // 0.00

    public const FORMAT_8DP = 'decimal8';   // 0.00000000

    /** Style index (cellXfs position in styles.xml) for each display format. */
    protected const STYLE_INDEX = [
        self::FORMAT_DATE => 2,
        self::FORMAT_TIME => 3,
        self::FORMAT_2DP => 4,
        self::FORMAT_8DP => 5,
    ];

    /**
     * Excel serial number for a calendar date (whole days since 1899-12-30).
     */
    public static function excelDateSerial(int $year, int $month, int $day): int
    {
        $timestamp = gmmktime(0, 0, 0, $month, $day, $year);

        return intdiv($timestamp, 86400) + 25569;
    }

    /**
     * Excel serial number for a time of day (fraction of a day).
     */
    public static function excelTimeSerial(int $hour, int $minute, int $second): float
    {
        return ($hour * 3600 + $minute * 60 + $second) / 86400;
    }

    /**
     * Generate an XLSX file at $destinationPath from a header row and rows generator.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<array<int, mixed>>  $rows
     * @param  array<int, string>  $columnFormats  Column index => one of the FORMAT_* constants.
     *                                             Numeric cells in that column get that display format.
     */
    public static function writeToFile(string $destinationPath, array $headers, iterable $rows, array $columnFormats = []): void
    {
        $tempDir = sys_get_temp_dir().'/xlsx_'.bin2hex(random_bytes(8));
        mkdir($tempDir, 0777, true);
        mkdir($tempDir.'/_rels', 0777, true);
        mkdir($tempDir.'/xl', 0777, true);
        mkdir($tempDir.'/xl/_rels', 0777, true);
        mkdir($tempDir.'/xl/worksheets', 0777, true);

        // 1. [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'.
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'.
            '<Default Extension="xml" ContentType="application/xml"/>'.
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'.
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'.
            '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.
            '</Types>';
        file_put_contents($tempDir.'/[Content_Types].xml', $contentTypes);

        // 2. _rels/.rels
        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'.
            '</Relationships>';
        file_put_contents($tempDir.'/_rels/.rels', $rootRels);

        // 3. xl/_rels/workbook.xml.rels
        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'.
            '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'.
            '</Relationships>';
        file_put_contents($tempDir.'/xl/_rels/workbook.xml.rels', $wbRels);

        // 4. xl/workbook.xml
        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'.
            '<sheets><sheet name="Smartic Agro Data" sheetId="1" r:id="rId1"/></sheets>'.
            '</workbook>';
        file_put_contents($tempDir.'/xl/workbook.xml', $workbookXml);

        // 5. xl/styles.xml (bold header + date/time/decimal number formats)
        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.
            '<numFmts count="3">'.
            '<numFmt numFmtId="164" formatCode="yyyy\-mm\-dd"/>'.
            '<numFmt numFmtId="165" formatCode="hh:mm:ss"/>'.
            '<numFmt numFmtId="166" formatCode="0.00000000"/>'.
            '</numFmts>'.
            '<fonts count="2">'.
            '<font><name val="Calibri"/><sz val="11"/><color theme="1"/></font>'.
            '<font><b/><name val="Calibri"/><sz val="11"/><color theme="1"/></font>'.
            '</fonts>'.
            '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'.
            '<borders count="1"><border><left/><right/><top/><bottom/></border></borders>'.
            '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'.
            '<cellXfs count="6">'.
            '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'.
            '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'.
            '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'.
            '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'.
            '<xf numFmtId="2" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'.
            '<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'.
            '</cellXfs>'.
            '</styleSheet>';
        file_put_contents($tempDir.'/xl/styles.xml', $stylesXml);

        // 6. xl/worksheets/sheet1.xml (streaming write)
        $sheetFile = fopen($tempDir.'/xl/worksheets/sheet1.xml', 'wb');
        fwrite($sheetFile, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n");
        fwrite($sheetFile, '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'."\n");
        fwrite($sheetFile, '<sheetData>'."\n");

        $rowIndex = 1;

        // Write header row
        fwrite($sheetFile, '<row r="'.$rowIndex.'">');
        foreach ($headers as $colIndex => $header) {
            $cellRef = self::colName($colIndex + 1).$rowIndex;
            fwrite($sheetFile, '<c r="'.$cellRef.'" t="inlineStr" s="1"><is><t>'.htmlspecialchars((string) $header, ENT_XML1, 'UTF-8').'</t></is></c>');
        }
        fwrite($sheetFile, '</row>'."\n");

        // Write data rows
        foreach ($rows as $row) {
            $rowIndex++;
            fwrite($sheetFile, '<row r="'.$rowIndex.'">');
            foreach ($row as $colIndex => $val) {
                $cellRef = self::colName($colIndex + 1).$rowIndex;
                if ($val === null || $val === '') {
                    // Empty cell
                    continue;
                } elseif (is_numeric($val)) {
                    $format = $columnFormats[$colIndex] ?? null;
                    $style = ($format !== null && array_key_exists($format, self::STYLE_INDEX))
                        ? ' s="'.self::STYLE_INDEX[$format].'"'
                        : '';
                    fwrite($sheetFile, '<c r="'.$cellRef.'"'.$style.'><v>'.self::numberToXml($val).'</v></c>');
                } else {
                    $escaped = htmlspecialchars((string) $val, ENT_XML1, 'UTF-8');
                    fwrite($sheetFile, '<c r="'.$cellRef.'" t="inlineStr"><is><t>'.$escaped.'</t></is></c>');
                }
            }
            fwrite($sheetFile, '</row>'."\n");
        }

        fwrite($sheetFile, '</sheetData>'."\n");
        fwrite($sheetFile, '</worksheet>');
        fclose($sheetFile);

        // Zip everything
        $zip = new ZipArchive;
        if ($zip->open($destinationPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat arsip XLSX.');
        }

        $files = [
            '[Content_Types].xml' => $tempDir.'/[Content_Types].xml',
            '_rels/.rels' => $tempDir.'/_rels/.rels',
            'xl/_rels/workbook.xml.rels' => $tempDir.'/xl/_rels/workbook.xml.rels',
            'xl/workbook.xml' => $tempDir.'/xl/workbook.xml',
            'xl/styles.xml' => $tempDir.'/xl/styles.xml',
            'xl/worksheets/sheet1.xml' => $tempDir.'/xl/worksheets/sheet1.xml',
        ];

        foreach ($files as $localName => $filePath) {
            $zip->addFile($filePath, $localName);
        }

        $zip->close();

        // Clean up temporary files
        foreach ($files as $filePath) {
            @unlink($filePath);
        }
        @rmdir($tempDir.'/xl/worksheets');
        @rmdir($tempDir.'/xl/_rels');
        @rmdir($tempDir.'/xl');
        @rmdir($tempDir.'/_rels');
        @rmdir($tempDir);
    }

    /**
     * Render a numeric value for a <v> element without scientific notation or locale issues.
     */
    protected static function numberToXml(int|float|string $value): string
    {
        if (is_int($value) || (is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', $value))) {
            return (string) $value;
        }

        // Up to 15 significant digits (Excel's precision), trailing zeros trimmed.
        $str = rtrim(rtrim(sprintf('%.15F', (float) $value), '0'), '.');

        return $str === '-0' ? '0' : $str;
    }

    protected static function colName(int $colIndex): string
    {
        $name = '';
        while ($colIndex > 0) {
            $modulo = ($colIndex - 1) % 26;
            $name = chr(65 + $modulo).$name;
            $colIndex = (int) (($colIndex - $modulo) / 26);
        }

        return $name;
    }
}
