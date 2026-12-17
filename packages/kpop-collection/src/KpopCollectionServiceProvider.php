<?php

namespace HafizRuslan\KpopCollection;

use HafizRuslan\KpopCollection\Models\KpopItem;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class KpopCollectionServiceProvider extends ServiceProvider
{
    public function boot()
    {
        Relation::morphMap([
            'HafizRuslan\\KpopCollection\\app\\Models\\KpopItem' => KpopItem::class,
        ]);

        $this->loadRoutesFrom(__DIR__.'/routes/api.php');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
    }

    public function register() {}
}
