<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('wproject_meeting_notes', function (Blueprint $table) {
            $table->string('summary_status', 20)->nullable()->after('ai_summary');
        });

        DB::table('wproject_meeting_notes')->whereNotNull('ai_summary')->update(['summary_status' => 'done']);
    }

    public function down(): void
    {
        Schema::table('wproject_meeting_notes', function (Blueprint $table) {
            $table->dropColumn('summary_status');
        });
    }
};
