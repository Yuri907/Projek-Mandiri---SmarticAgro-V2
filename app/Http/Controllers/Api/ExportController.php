<?php

namespace App\Http\Controllers\Api;

use App\Domain\Sensors\Services\ExportService;
use App\Http\Requests\ExportRequest;
use Symfony\Component\HttpFoundation\Response;

class ExportController extends ApiController
{
    public function __construct(
        protected ExportService $exportService
    ) {}

    public function __invoke(ExportRequest $request): Response
    {
        $range = $request->getRange();
        $format = $request->getExportFormat();
        $query = $request->getSearchQuery();

        if ($format === 'xlsx') {
            return $this->exportService->generateXlsxResponse($range, $query);
        }

        return $this->exportService->streamCsv($range, $query);
    }
}
