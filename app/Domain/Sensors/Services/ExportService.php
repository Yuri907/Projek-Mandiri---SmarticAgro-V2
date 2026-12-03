<?php

namespace App\Domain\Sensors\Services;

use App\Domain\Sensors\Contracts\SensorReadRepository;
use App\Domain\Sensors\DTOs\SensorReading;
use App\Domain\Sensors\Support\XlsxWriter;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportService
{
    public const COLUMNS = [
        'received_at' => 'Waktu Diterima',
        'device_id' => 'Device ID',
        'sample_id' => 'Sample ID',
        'soil_temperature' => 'Suhu Tanah (°C)',
        'soil_moisture' => 'Kelembapan Tanah',
        'soil_ec' => 'EC Tanah',
        'soil_ph' => 'pH Tanah',
        'nitrogen' => 'Nitrogen (N)',
        'phosphorus' => 'Fosfor (P)',
        'potassium' => 'Kalium (K)',
        'air_temperature' => 'Suhu Udara (°C)',
        'air_humidity' => 'Kelembapan Udara (%)',
        'altitude' => 'Ketinggian (m)',
        'latitude' => 'Latitude',
        'longitude' => 'Longitude',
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
     * Format a SensorReading DTO into an export row array.
     *
     * @return array<int, mixed>
     */
    public function formatReadingRow(SensorReading $reading): array
    {
        $timezone = config('sensors.timezone', 'Asia/Jakarta');
        $timeStr = '';

        if (! empty($reading->received_at)) {
            try {
                $timeStr = Carbon::parse($reading->received_at)
                    ->setTimezone($timezone)
                    ->toIso8601String();
            } catch (\Throwable) {
                $timeStr = $reading->received_at;
            }
        } else {
            $timeStr = 'N/A';
        }

        return [
            $timeStr,
            self::sanitizeCellValue($reading->device_id),
            self::sanitizeCellValue($reading->sample_id),
            $reading->soil_temperature ?? '',
            $reading->soil_moisture ?? '',
            $reading->soil_ec ?? '',
            $reading->soil_ph ?? '',
            $reading->nitrogen ?? '',
            $reading->phosphorus ?? '',
            $reading->potassium ?? '',
            $reading->air_temperature ?? '',
            $reading->air_humidity ?? '',
            $reading->altitude ?? '',
            $reading->latitude ?? '',
            $reading->longitude ?? '',
        ];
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

            // Write UTF-8 BOM for Excel compatibility
            fwrite($output, "\xEF\xBB\xBF");

            // Write Header Row
            fputcsv($output, array_values(self::COLUMNS));

            // Stream readings
            foreach ($this->repository->streamForExport($range, $query) as $reading) {
                fputcsv($output, $this->formatReadingRow($reading));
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
                yield $this->formatReadingRow($reading);
            }
        };

        XlsxWriter::writeToFile($tempPath, array_values(self::COLUMNS), $rowGenerator());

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
