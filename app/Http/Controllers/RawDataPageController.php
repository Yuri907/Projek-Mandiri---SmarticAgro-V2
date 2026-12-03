<?php

namespace App\Http\Controllers;

use App\Domain\Sensors\Contracts\SensorReadRepository;
use App\Http\Requests\MeasurementIndexRequest;
use Illuminate\Contracts\View\View;

class RawDataPageController extends Controller
{
    public function __construct(
        protected SensorReadRepository $repository
    ) {}

    public function __invoke(MeasurementIndexRequest $request): View
    {
        $page = $request->getPage();
        $perPage = $request->getPerPage();
        $search = $request->getSearchQuery();
        $range = $request->getRange();

        $paginated = $this->repository->paginate($page, $perPage, $search, $range);

        return view('pages.raw-data', [
            'paginated' => $paginated,
            'initialPage' => $page,
            'initialPerPage' => $perPage,
            'initialSearch' => $search,
            'initialRange' => $range,
            'isDemo' => config('sensors.source', 'demo') === 'demo',
        ]);
    }
}
