<?php

namespace App\Http\Controllers\Api;

use App\Domain\Sensors\Contracts\SensorReadRepository;
use Illuminate\Http\JsonResponse;

class OverviewController extends ApiController
{
    public function __construct(
        protected SensorReadRepository $repository
    ) {}

    public function __invoke(): JsonResponse
    {
        try {
            $overview = $this->repository->overview();

            return $this->success($overview);
        } catch (\Throwable $e) {
            report($e);

            return $this->error('DATA_SOURCE_UNAVAILABLE', 'Data sementara tidak dapat dimuat. Silakan coba lagi.', 503);
        }
    }
}
