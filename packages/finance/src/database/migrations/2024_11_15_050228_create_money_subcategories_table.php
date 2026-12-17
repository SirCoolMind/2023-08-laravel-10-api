<?php

use HafizRuslan\Finance\app\Models\MoneyCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('money_subcategories', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(MoneyCategory::class);
            $table->string('name');
            $table->text('description');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('money_subcategories');
    }
};
