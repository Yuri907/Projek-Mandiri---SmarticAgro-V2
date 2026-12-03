<?php

namespace App\Providers;

use App\Domain\Sensors\Contracts\SensorReadRepository;
use App\Infrastructure\Sensors\DemoSensorRepository;
use App\Infrastructure\Sensors\PostgresSensorRepository;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SensorReadRepository::class, function () {
            $source = config('sensors.source', 'demo');
            if ($source === 'postgres') {
                return new PostgresSensorRepository;
            }

            return new DemoSensorRepository;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
