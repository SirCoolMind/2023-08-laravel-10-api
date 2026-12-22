<?php

namespace HafizRuslan\Vehicles;

use HafizRuslan\Vehicles\Models\VehiclePartChange;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class VehiclesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Relation::morphMap([
            'HafizRuslan\\Vehicles\\app\\Models\\VehiclePartChange' => VehiclePartChange::class,
        ]);

        $this->loadRoutesFrom(__DIR__.'/routes/api.php');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
    }

    public function register() {}
}
