<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        // The code projects behind a registered system: frontend, backend, mobile app...
        Schema::create('feedback_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained('feedback_websites')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('type', 10);
            $table->string('folder', 120);
            $table->string('subfolder', 160)->default('');
            $table->string('stack', 40)->nullable();
            $table->unsignedSmallInteger('deploy_order');
            $table->timestamps();

            $table->unique(['website_id', 'folder', 'subfolder']);
        });

        // Folder names found by the local scan, only used to fill the picker.
        Schema::create('feedback_local_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('folder', 120);
            $table->string('subfolder', 160)->default('');
            $table->string('type', 10);
            $table->string('stack', 40)->nullable();
            $table->timestamp('scanned_at')->nullable();

            $table->unique(['user_id', 'folder', 'subfolder']);
        });

        // One row per project a ticket changes. Name, type and folder are copied so a later edit of the
        // project can't redirect a confirmed deploy.
        Schema::create('feedback_ticket_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('feedback_tickets')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('feedback_projects')->nullOnDelete();
            $table->string('name', 120);
            $table->string('type', 10);
            $table->string('folder', 120);
            $table->string('subfolder', 160)->default('');
            $table->unsignedSmallInteger('deploy_order');
            $table->string('branch')->nullable();
            $table->string('commit_sha', 40)->nullable();
            $table->string('test_status', 10)->nullable();
            $table->text('test_notes')->nullable();
            $table->string('confirmed_sha', 40)->nullable();
            $table->timestamp('deployed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->unique(['ticket_id', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_ticket_projects');
        Schema::dropIfExists('feedback_local_folders');
        Schema::dropIfExists('feedback_projects');
    }
};
