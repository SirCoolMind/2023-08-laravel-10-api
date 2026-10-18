<?php

use HafizRuslan\WorkProject\app\Http\Controllers\ProjectController;
use HafizRuslan\WorkProject\app\Http\Controllers\ProjectMemberController;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'api/work-project/v1/admin', 'middleware' => ['api', 'auth:api'], 'name' => 'work-project.v1.admin.'], function () {
    Route::apiResource('projects', ProjectController::class);
    
    // Notes Search
    Route::get('notes/search', [\HafizRuslan\WorkProject\app\Http\Controllers\MeetingNoteController::class, 'search'])->name('notes.search');

    Route::prefix('projects/{project}')->group(function () {
        Route::post('members', [ProjectMemberController::class, 'store'])->name('members.store');
        Route::delete('members/{member}', [ProjectMemberController::class, 'destroy'])->name('members.destroy');

        Route::get('notes', [\HafizRuslan\WorkProject\app\Http\Controllers\MeetingNoteController::class, 'index'])->name('notes.index');
        Route::post('notes', [\HafizRuslan\WorkProject\app\Http\Controllers\MeetingNoteController::class, 'store'])->name('notes.store');
        Route::delete('notes/{note}', [\HafizRuslan\WorkProject\app\Http\Controllers\MeetingNoteController::class, 'destroy'])->name('notes.destroy');
    });
});
