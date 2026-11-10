<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Local: the demo personas and data (safe to run again).
     * Elsewhere: only the reference category list, and only into an empty table,
     * because those seeders replace every category (and they belong to user 1).
     */
    public function run(): void
    {
        if (app()->isLocal()) {
            $this->call(DemoSeeder::class);

            return;
        }

        if (DB::table('money_categories')->exists()) {
            $this->command?->warn('Categories already exist, nothing to seed.');

            return;
        }

        $this->call([MoneyCategoriesTableSeeder::class, MoneySubcategoriesTableSeeder::class]);
    }
}
