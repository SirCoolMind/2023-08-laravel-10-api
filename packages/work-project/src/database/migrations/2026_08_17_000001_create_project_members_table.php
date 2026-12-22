<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up()
    {
        Schema::create('wproject_project_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('wproject_projects')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('role', ['admin', 'manager', 'staff'])->default('staff');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('wproject_project_members');
    }
};
