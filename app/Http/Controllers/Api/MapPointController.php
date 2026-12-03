<?php

namespace App\Http\Controllers\Api;

use App\Domain\Sensors\Contracts\SensorReadRepository;
use App\Http\Requests\MapPointsRequest;
use Illuminate\Http\JsonResponse;

class MapPointController extends ApiController
{
    public function __construct(
        protected SensorReadRepository $repository
    ) {}

    public function __invoke(MapPointsRequest $request): JsonResponse
    {
        try {
            $bbox = $request->getParsedBbox();
            $limit = $request->getLimit();
            $cursor = $request->query('cursor');

            $result = $this->repository->mapPoints($bbox, $limit, $cursor);

            $pointsData = array_map(fn ($p) => $p->toArray(), $result['points']);

            return $this->success($pointsData, [
                'has_more' => $result['has_more'],
                'next_cursor' => $result['next_cursor'],
                'count_returned' => count($pointsData),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return $this->error('DATA_SOURCE_UNAVAILABLE', 'Data titik peta sementara tidak dapat dimuat.', 503);
        }
    }
}
