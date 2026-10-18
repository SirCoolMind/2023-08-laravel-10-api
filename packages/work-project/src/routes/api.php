<?php

use HafizRuslan\WorkProject\app\Http\Controllers\MeetingNoteController;
use HafizRuslan\WorkProject\app\Http\Controllers\ProjectController;
use HafizRuslan\WorkProject\app\Http\Controllers\ProjectMemberController;
use Illuminate\Support\Facades\Route;

Route::group([
    'prefix'     => 'api/work-project/v1/admin',
    'middleware' => ['api', 'auth:api'],
    'as'         => 'work-project.v1.admin.',
], function () {
    Route::apiResource('projects', ProjectController::class);

    Route::get('notes/search', [MeetingNoteController::class, 'search'])->name('notes.search');

    Route::prefix('projects/{project}')->group(function () {
        Route::post('members', [ProjectMemberController::class, 'store'])->name('members.store');
        Route::delete('members/{member}', [ProjectMemberController::class, 'destroy'])->name('members.destroy');

        Route::get('notes', [MeetingNoteController::class, 'index'])->name('notes.index');
        Route::post('notes', [MeetingNoteController::class, 'store'])->name('notes.store');
        Route::get('notes/{note}', [MeetingNoteController::class, 'show'])->name('notes.show');
        Route::get('notes/{note}/download', [MeetingNoteController::class, 'download'])->name('notes.download');
        Route::post('notes/{note}/summarize', [MeetingNoteController::class, 'summarize'])->name('notes.summarize');
        Route::delete('notes/{note}', [MeetingNoteController::class, 'destroy'])->name('notes.destroy');
    });
});
