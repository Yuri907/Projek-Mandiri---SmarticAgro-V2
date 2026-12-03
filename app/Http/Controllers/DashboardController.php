<?php

namespace App\Http\Controllers;

use App\Domain\Sensors\Contracts\SensorReadRepository;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __construct(
        protected SensorReadRepository $repository
    ) {}

    public function __invoke(): View
    {
        $overview = $this->repository->overview();
        $latest = $this->repository->latest();

        return view('pages.dashboard', [
            'overview' => $overview,
            'latest' => $latest,
            'pollSeconds' => config('sensors.poll_seconds', 10),
            'mapConfig' => config('sensors.map'),
            'isDemo' => config('sensors.source', 'demo') === 'demo',
        ]);
    }
}
