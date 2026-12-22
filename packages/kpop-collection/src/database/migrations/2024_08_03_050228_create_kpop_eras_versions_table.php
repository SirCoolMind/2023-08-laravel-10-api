<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('kpop_eras_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kpop_era_id');
            $table->string('name');
            $table->unsignedBigInteger('project_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpop_eras_versions');
    }
};
