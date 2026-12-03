<?php

namespace Tests\Unit;

use App\Domain\Sensors\Services\ExportService;
use App\Domain\Sensors\Support\XlsxWriter;
use Tests\TestCase;
use ZipArchive;

class XlsxWriterTest extends TestCase
{
    public function test_xlsx_writer_generates_valid_zip_archive(): void
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'test_xlsx_');
        $headers = ['Waktu', 'Perangkat', 'Sampel', 'N', 'P', 'K'];
        $rows = [
            ['15 Nov 2026 14:30 WIB', 'ESP32_AGRO_01', 39, 0, 15, 20],
            ['15 Nov 2026 14:31 WIB', 'ESP32_AGRO_01', 40, 10, 0, 5],
        ];

        XlsxWriter::writeToFile($tempFile, $headers, $rows);

        $this->assertFileExists($tempFile);

        $zip = new ZipArchive;
        $res = $zip->open($tempFile);
        $this->assertTrue($res === true, 'Generated XLSX should be a valid ZIP archive');

        // Check required OpenXML files
        $this->assertNotFalse($zip->locateName('[Content_Types].xml'));
        $this->assertNotFalse($zip->locateName('_rels/.rels'));
        $this->assertNotFalse($zip->locateName('xl/workbook.xml'));
        $this->assertNotFalse($zip->locateName('xl/worksheets/sheet1.xml'));

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        // Clean up temp file
        @unlink($tempFile);

        // Verify XML content includes headers and row values
        $this->assertStringContainsString('ESP32_AGRO_01', $sheetXml);
        $this->assertStringContainsString('Sampel', $sheetXml);
        // Verify 0 values are preserved as numbers in sheet xml
        $this->assertStringContainsString('<v>0</v>', $sheetXml);
    }

    public function test_formula_injection_sanitization(): void
    {
        $this->assertEquals("'=SUM(A1:A10)", ExportService::sanitizeCellValue('=SUM(A1:A10)'));
        $this->assertEquals("'+12345text", ExportService::sanitizeCellValue('+12345text'));
        $this->assertEquals("'-12345text", ExportService::sanitizeCellValue('-12345text'));
        $this->assertEquals("'@cmd", ExportService::sanitizeCellValue('@cmd'));
        $this->assertEquals("'\tcmd", ExportService::sanitizeCellValue("\tcmd"));
        $this->assertEquals("'\rcmd", ExportService::sanitizeCellValue("\rcmd"));

        // Regular safe strings remain untouched
        $this->assertEquals('ESP32_AGRO_01', ExportService::sanitizeCellValue('ESP32_AGRO_01'));
        $this->assertEquals(0, ExportService::sanitizeCellValue(0));
        $this->assertEquals(12.5, ExportService::sanitizeCellValue(12.5));
        // Negative numeric coordinates remain numbers, not quoted
        $this->assertEquals(-6.597629, ExportService::sanitizeCellValue(-6.597629));
    }
}
