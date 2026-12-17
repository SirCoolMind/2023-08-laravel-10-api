<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        Schema::table('money_transactions', function (Blueprint $table) {
            $table->foreignId('money_account_id')->after('id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('money_transactions', function (Blueprint $table) {
            $table->dropColumn('money_account_id');
        });
    }
};
