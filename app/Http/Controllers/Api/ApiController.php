<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

abstract class ApiController extends Controller
{
    /**
     * Standard success JSON response.
     */
    protected function success(mixed $data, array $extraMeta = [], int $status = 200): JsonResponse
    {
        $meta = array_merge([
            'source' => config('sensors.source', 'demo'),
            'timezone' => config('sensors.timezone', 'Asia/Jakarta'),
            'generated_at' => CarbonImmutable::now('UTC')->toISOString(),
        ], $extraMeta);

        return response()->json([
            'data' => $data,
            'meta' => $meta,
        ], $status);
    }

    /**
     * Standard error JSON response.
     */
    protected function error(string $code, string $message, int $status = 400): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status);
    }
}
