<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    /**
     * Projects get an owner so each user only sees their own projects (and those they are a member of).
     */
    public function up(): void
    {
        Schema::table('wproject_projects', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->after('id')->index();
        });

        // Existing projects were created before ownership existed: give them to the first user.
        $firstUserId = DB::table('users')->min('id');
        if ($firstUserId) {
            DB::table('wproject_projects')->whereNull('user_id')->update(['user_id' => $firstUserId]);
        }
    }

    public function down(): void
    {
        Schema::table('wproject_projects', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
            $table->dropColumn('user_id');
        });
    }
};
