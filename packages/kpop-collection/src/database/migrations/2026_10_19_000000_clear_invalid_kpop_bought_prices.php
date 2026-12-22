<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class() extends Migration
{
    public function up(): void
    {
        DB::table('kpop_items')->whereIn('bought_price', [0, 1])->update(['bought_price' => null]);
    }

    public function down(): void
    {
        // The original values carried no amount, so there is nothing to restore.
    }
};
