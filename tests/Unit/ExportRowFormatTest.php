<?php

namespace Tests\Unit;

use App\Domain\Sensors\DTOs\SensorReading;
use App\Domain\Sensors\Services\ExportService;
use App\Domain\Sensors\Support\XlsxWriter;
use Tests\TestCase;
use ZipArchive;

class ExportRowFormatTest extends TestCase
{
    private function sampleReading(): SensorReading
    {
        return SensorReading::fromArray([
            'record_key' => '1',
            'device_id' => 'smartic_agro_01',
            'sample_id' => 1,
            'soil_temperature' => '25.50',
            'soil_moisture' => '60.20',
            'soil_ec' => 1200,
            'soil_ph' => '6.50',
            'nitrogen' => 45,
            'phosphorus' => 30,
            'potassium' => 120,
            'air_temperature' => '28.30',
            'air_humidity' => '65.40',
            'altitude' => '125.50',
            'latitude' => '-6.12345678',
            'longitude' => '106.87654321',
            // 16:25:49 UTC = 23:25:49 WIB
            'received_at' => '2026-11-09 16:25:49.691029+00',
        ]);
    }

    public function test_csv_row_matches_original_dataset_example(): void
    {
        $row = app(ExportService::class)->formatReadingRow($this->sampleReading());

        $this->assertSame(
            '1,smartic_agro_01,1,25.50,60.20,1200,6.50,45,30,120,28.30,65.40,125.50,-6.12345678,106.87654321,2026-11-09,23:25:49,,,2026-11-09 23:25:49.691029',
            implode(',', $row)
        );
    }

    public function test_missing_values_and_time_become_empty_cells(): void
    {
        $reading = SensorReading::fromArray([
            'record_key' => '7',
            'device_id' => 'smartic_agro_01',
            'sample_id' => 3,
            'soil_temperature' => '30.4',
            'nitrogen' => 0,
        ]);

        $row = app(ExportService::class)->formatReadingRow($reading);

        $this->assertSame('30.40', $row[3]);
        $this->assertSame('0', $row[7]);      // zero is kept, not blanked
        $this->assertSame('', $row[12]);      // altitude missing
        $this->assertSame('', $row[13]);      // latitude missing
        $this->assertSame('', $row[15]);      // tanggal
        $this->assertSame('', $row[16]);      // waktu
        $this->assertSame('', $row[17]);      // crop
        $this->assertSame('', $row[18]);      // grade
        $this->assertSame('', $row[19]);      // received_at_wib
    }

    public function test_labelled_reading_gets_crop_and_grade_from_device_and_wib_time(): void
    {
        // 10:54:31 UTC = 17:54:31 WIB, the first row of the labelled dataset
        $reading = SensorReading::fromArray([
            'record_key' => '1',
            'device_id' => 'smartic_agro_01',
            'received_at' => '2026-10-28 10:54:31.5+00',
        ]);

        $row = app(ExportService::class)->formatReadingRow($reading);

        $this->assertSame(['edamame', 'B'], [$row[17], $row[18]]);
        $this->assertSame('edamame', $reading->toArray()['crop']);
        $this->assertSame('B', $reading->toArray()['grade']);
    }

    public function test_excel_row_uses_real_date_and_time_serials(): void
    {
        $row = app(ExportService::class)->formatReadingRow($this->sampleReading(), true);

        // 2026-11-09 as an Excel date serial
        $this->assertSame(XlsxWriter::excelDateSerial(2026, 11, 9), $row[15]);
        $this->assertSame(46335, $row[15]);
        // 23:25:49 as a fraction of a day
        $this->assertEqualsWithDelta((23 * 3600 + 25 * 60 + 49) / 86400, $row[16], 1e-12);
    }

    public function test_excel_file_styles_date_and_time_columns(): void
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'test_xlsx_');
        $row = app(ExportService::class)->formatReadingRow($this->sampleReading(), true);

        XlsxWriter::writeToFile($tempFile, ExportService::COLUMNS, [$row], [
            15 => XlsxWriter::FORMAT_DATE,
            16 => XlsxWriter::FORMAT_TIME,
        ]);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tempFile) === true);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $stylesXml = $zip->getFromName('xl/styles.xml');
        $zip->close();
        @unlink($tempFile);

        // tanggal (column P) and waktu (column Q) are numeric cells with date/time styles
        $this->assertStringContainsString('<c r="P2" s="2"><v>46335</v></c>', $sheetXml);
        $this->assertMatchesRegularExpression('/<c r="Q2" s="3"><v>0\.97626\d*<\/v><\/c>/', $sheetXml);
        $this->assertStringContainsString('formatCode="yyyy\-mm\-dd"', $stylesXml);
        $this->assertStringContainsString('formatCode="hh:mm:ss"', $stylesXml);
    }
}
