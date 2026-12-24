<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    // Ticket rows keep their own copy, like folder: a later edit of the project can't redirect a confirmed deploy.
    private const TABLES = ['feedback_projects', 'feedback_local_folders', 'feedback_ticket_projects'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('repository', 140)->nullable()->after('subfolder'); // GitHub owner/name
                $table->string('local_path')->nullable()->after('repository');     // the repo's folder on the owner's computer
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['repository', 'local_path']));
        }
    }
};
