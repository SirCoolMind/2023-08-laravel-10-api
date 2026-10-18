<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class() extends Migration
{
    /**
     * The old form saved `price || 0`, so bought_price only ever held 0 or 1 instead of the amount.
     * Prices are cents now; those values would show as RM 0.00 / RM 0.01, so clear them instead.
     */
    public function up(): void
    {
        DB::table('kpop_items')->whereIn('bought_price', [0, 1])->update(['bought_price' => null]);
    }

    public function down(): void
    {
        // The original values carried no amount, so there is nothing to restore.
    }
};
