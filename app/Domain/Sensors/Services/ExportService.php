<?php

namespace App\Domain\Sensors\Services;

use App\Domain\Sensors\Contracts\SensorReadRepository;
use App\Domain\Sensors\DTOs\SensorReading;
use App\Domain\Sensors\Support\HarvestLabels;
use App\Domain\Sensors\Support\XlsxWriter;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportService
{
    /**
     * Export columns, in order. Names match the team's labelled dataset.
     */
    public const COLUMNS = [
        'id',
        'device_id',
        'sample_id',
        'soil_temperature',
        'soil_moisture',
        'soil_ec',
        'soil_ph',
        'nitrogen',
        'phosphorus',
        'potassium',
        'air_temperature',
        'air_humidity',
        'altitude',
        'latitude',
        'longitude',
        'tanggal',
        'waktu',
        'crop',
        'grade',
        'received_at_wib',
    ];

    /**
     * Number of decimals per numeric sensor column (mirrors the PostgreSQL column scale).
     */
    protected const DECIMALS = [
        'soil_temperature' => 2,
        'soil_moisture' => 2,
        'soil_ec' => 0,
        'soil_ph' => 2,
        'nitrogen' => 0,
        'phosphorus' => 0,
        'potassium' => 0,
        'air_temperature' => 2,
        'air_humidity' => 2,
        'altitude' => 2,
        'latitude' => 8,
        'longitude' => 8,
    ];

    public function __construct(
        protected SensorReadRepository $repository
    ) {}

    public function generateFilename(string $range, string $format): string
    {
        $timezone = config('sensors.timezone', 'Asia/Jakarta');
        $timestamp = CarbonImmutable::now($timezone)->format('Ymd-His');

        return sprintf('smartic-agro-%s-%s.%s', $range, $timestamp, $format);
    }

    /**
     * Sanitize string values against spreadsheet formula injection.
     */
    public static function sanitizeCellValue(mixed $value): mixed
    {
        if ($value === null) {
            return '';
        }

        if (is_numeric($value)) {
            // Keep actual numbers unchanged (e.g. -5.356424 is valid negative number)
            return $value;
        }

        $str = (string) $value;
        if ($str === '') {
            return '';
        }

        // If string starts with formula trigger characters, prefix with single quote
        $firstChar = $str[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }

    /**
     * Format a number with a fixed number of decimals, without thousand separators.
     */
    protected static function formatNumber(?float $value, int $decimals): string
    {
        if ($value === null) {
            return '';
        }

        return number_format($value, $decimals, '.', '');
    }

    /**
     * Convert received_at to local (WIB) time, or null when missing/unparseable.
     */
    protected function localReceivedAt(SensorReading $reading): ?CarbonImmutable
    {
        if (empty($reading->received_at)) {
            return null;
        }

        try {
            return CarbonImmutable::parse($reading->received_at)
                ->setTimezone(config('sensors.timezone', 'Asia/Jakarta'));
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Format a SensorReading DTO into an export row array, in COLUMNS order.
     *
     * For CSV, tanggal/waktu are "YYYY-MM-DD" / "HH:MM:SS" strings.
     * For Excel, tanggal is a whole-day serial and waktu a fraction of a day, so that
     * Excel stores them as real date/time values (styled by XlsxWriter).
     * received_at_wib is always "YYYY-MM-DD HH:MM:SS.ffffff" text.
     *
     * @return array<int, mixed>
     */
    public function formatReadingRow(SensorReading $reading, bool $forExcel = false): array
    {
        $row = [
            self::sanitizeCellValue($reading->record_key),
            self::sanitizeCellValue($reading->device_id),
            self::sanitizeCellValue($reading->sample_id),
        ];

        foreach (self::DECIMALS as $field => $decimals) {
            $row[] = self::formatNumber($reading->{$field}, $decimals);
        }

        $local = $this->localReceivedAt($reading);

        if ($local === null) {
            $row[] = '';
            $row[] = '';
        } elseif ($forExcel) {
            $row[] = XlsxWriter::excelDateSerial((int) $local->format('Y'), (int) $local->format('n'), (int) $local->format('j'));
            $row[] = XlsxWriter::excelTimeSerial((int) $local->format('G'), (int) $local->format('i'), (int) $local->format('s'));
        } else {
            $row[] = $local->format('Y-m-d');
            $row[] = $local->format('H:i:s');
        }

        $label = HarvestLabels::for($reading->device_id, $reading->received_at);
        $row[] = self::sanitizeCellValue($label['crop']);
        $row[] = self::sanitizeCellValue($label['grade']);

        // Full WIB timestamp with microseconds, e.g. "2026-11-09 23:25:49.691029".
        // Kept as text (also in Excel) so the microseconds are preserved exactly.
        $row[] = $local === null ? '' : $local->format('Y-m-d H:i:s.u');

        return $row;
    }

    /**
     * Excel display format per column index (see XlsxWriter styles).
     *
     * @return array<int, string>
     */
    protected function excelColumnFormats(): array
    {
        $formats = [];
        foreach (self::COLUMNS as $index => $column) {
            $decimals = array_key_exists($column, self::DECIMALS) ? self::DECIMALS[$column] : null;

            if ($column === 'tanggal') {
                $formats[$index] = XlsxWriter::FORMAT_DATE;
            } elseif ($column === 'waktu') {
                $formats[$index] = XlsxWriter::FORMAT_TIME;
            } elseif ($decimals === 2) {
                $formats[$index] = XlsxWriter::FORMAT_2DP;
            } elseif ($decimals === 8) {
                $formats[$index] = XlsxWriter::FORMAT_8DP;
            }
        }

        return $formats;
    }

    public function streamCsv(string $range = 'all', ?string $query = null): StreamedResponse
    {
        $filename = $this->generateFilename($range, 'csv');

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => sprintf('attachment; filename="%s"', $filename),
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->streamDownload(function () use ($range, $query) {
            $output = fopen('php://output', 'w');

            // No BOM: the header must start exactly with "id" so tools like pandas
            // read the first column name correctly.
            fputcsv($output, self::COLUMNS, ',', '"', '\\', "\n");

            foreach ($this->repository->streamForExport($range, $query) as $reading) {
                fputcsv($output, $this->formatReadingRow($reading), ',', '"', '\\', "\n");
            }

            fclose($output);
        }, $filename, $headers);
    }

    public function generateXlsxResponse(string $range = 'all', ?string $query = null): StreamedResponse
    {
        $maxLimit = config('sensors.export.max_xlsx_rows', 50000);
        $count = $this->repository->countForExport($range, $query);

        if ($count > $maxLimit) {
            abort(422, 'Jumlah data ('.number_format($count, 0, ',', '.').' baris) melebihi batas ekspor Excel ('.number_format($maxLimit, 0, ',', '.').' baris). Silakan gunakan format CSV.');
        }

        $filename = $this->generateFilename($range, 'xlsx');
        $tempPath = sys_get_temp_dir().'/'.bin2hex(random_bytes(10)).'.xlsx';

        $rowGenerator = function () use ($range, $query) {
            foreach ($this->repository->streamForExport($range, $query) as $reading) {
                yield $this->formatReadingRow($reading, true);
            }
        };

        XlsxWriter::writeToFile($tempPath, self::COLUMNS, $rowGenerator(), $this->excelColumnFormats());

        $headers = [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => sprintf('attachment; filename="%s"', $filename),
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->streamDownload(function () use ($tempPath) {
            $handle = fopen($tempPath, 'rb');
            while (! feof($handle)) {
                echo fread($handle, 65536);
                flush();
            }
            fclose($handle);
            @unlink($tempPath);
        }, $filename, $headers);
    }
}
