<?php

namespace App\Http\Controllers\Api;

use App\Domain\Sensors\Contracts\SensorReadRepository;
use App\Http\Requests\MeasurementIndexRequest;
use Illuminate\Http\JsonResponse;

class MeasurementController extends ApiController
{
    public function __construct(
        protected SensorReadRepository $repository
    ) {}

    public function index(MeasurementIndexRequest $request): JsonResponse
    {
        try {
            $paginated = $this->repository->paginate(
                page: $request->getPage(),
                perPage: $request->getPerPage(),
                query: $request->getSearchQuery(),
                range: $request->getRange()
            );

            $data = array_map(fn ($item) => $item->toArray(), $paginated['data']);

            return $this->success($data, $paginated['meta']);
        } catch (\Throwable $e) {
            report($e);

            return $this->error('DATA_SOURCE_UNAVAILABLE', 'Daftar data sementara tidak dapat dimuat.', 503);
        }
    }

    public function show(string $record_key): JsonResponse
    {
        // Sanitize route parameter to avoid arbitrary injection
        if (! preg_match('/^[a-zA-Z0-9_\-]+$/', $record_key)) {
            return $this->error('INVALID_KEY', 'Kunci rekaman tidak valid.', 400);
        }

        try {
            $reading = $this->repository->findByRecordKey($record_key);

            if (! $reading) {
                return $this->error('MEASUREMENT_NOT_FOUND', 'Data pengukuran tidak ditemukan.', 404);
            }

            return $this->success($reading->toArray());
        } catch (\Throwable $e) {
            report($e);

            return $this->error('DATA_SOURCE_UNAVAILABLE', 'Gagal memuat detail pengukuran.', 503);
        }
    }
}
