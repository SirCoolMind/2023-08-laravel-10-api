<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('website_id')->constrained('feedback_websites')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('priority', 10)->default('normal');
            $table->string('stage', 12)->default('analyze');
            $table->text('analysis')->nullable();
            $table->text('fix_plan')->nullable();
            $table->string('branch')->nullable();
            $table->string('test_status', 10)->nullable();
            $table->text('test_notes')->nullable();
            $table->timestamp('deploy_confirmed_at')->nullable();
            $table->timestamp('deployed_at')->nullable();
            $table->string('deploy_ref')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'stage']);
        });

        Schema::create('feedback_ticket_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('feedback_tickets')->cascadeOnDelete();
            $table->string('actor', 10);
            $table->string('type', 24);
            $table->string('from_stage', 12)->nullable();
            $table->string('to_stage', 12)->nullable();
            $table->text('body')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('feedbacks', function (Blueprint $table) {
            $table->string('status', 10)->default('new')->after('message');
            $table->foreignId('ticket_id')->nullable()->after('website_id')->constrained('feedback_tickets')->nullOnDelete();
            $table->index(['website_id', 'status']);
        });

        DB::table('feedbacks')->whereNotNull('resolved_at')->update(['status' => 'resolved']);
    }

    public function down(): void
    {
        Schema::table('feedbacks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ticket_id');
            $table->dropIndex(['website_id', 'status']);
            $table->dropColumn('status');
        });
        Schema::dropIfExists('feedback_ticket_events');
        Schema::dropIfExists('feedback_tickets');
    }
};
