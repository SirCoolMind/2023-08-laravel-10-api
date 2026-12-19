<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('make')->nullable();
            $table->string('model')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('plate_no', 30)->nullable();
            $table->unsignedInteger('current_mileage')->default(0);
            $table->string('model_key', 40)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('vehicle_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('slot_key', 40)->nullable();
            $table->unsignedInteger('interval_km')->nullable();
            $table->unsignedSmallInteger('interval_months')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['vehicle_id', 'slot_key']);
        });

        Schema::create('vehicle_part_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_part_id')->constrained('vehicle_parts')->cascadeOnDelete();
            $table->date('changed_at');
            $table->unsignedInteger('mileage');
            $table->string('brand')->nullable();
            $table->string('part_number')->nullable();
            $table->string('store')->nullable();
            $table->decimal('cost', 10, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['vehicle_part_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_part_changes');
        Schema::dropIfExists('vehicle_parts');
        Schema::dropIfExists('vehicles');
    }
};
