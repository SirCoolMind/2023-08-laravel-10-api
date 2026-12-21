<?php

use HafizRuslan\Feedbacks\Http\Controllers\FeedbackController;
use HafizRuslan\Feedbacks\Http\Controllers\PublicFeedbackController;
use HafizRuslan\Feedbacks\Http\Controllers\TicketController;
use HafizRuslan\Feedbacks\Http\Controllers\WebsiteController;
use Illuminate\Support\Facades\Route;

Route::group([
    'prefix'     => 'api/feedbacks/v1/admin',
    'middleware' => ['api', 'auth:api'],
    'as'         => 'feedbacks.v1.admin.',
], function () {
    Route::apiResource('websites', WebsiteController::class);
    Route::post('websites/{website}/regenerate-key', [WebsiteController::class, 'regenerateKey'])->name('websites.regenerate-key');

    Route::get('websites/{website}/feedbacks', [FeedbackController::class, 'index'])->name('feedbacks.index');
    Route::get('feedbacks', [FeedbackController::class, 'all'])->name('feedbacks.all');
    Route::get('feedbacks/{feedback}', [FeedbackController::class, 'show'])->name('feedbacks.show');
    Route::patch('feedbacks/{feedback}/resolve', [FeedbackController::class, 'resolve'])->name('feedbacks.resolve');
    Route::patch('feedbacks/{feedback}/status', [FeedbackController::class, 'setStatus'])->name('feedbacks.status');
    Route::patch('feedbacks/{feedback}/unresolve', [FeedbackController::class, 'unresolve'])->name('feedbacks.unresolve');
    Route::patch('feedbacks/{feedback}/read', [FeedbackController::class, 'markRead'])->name('feedbacks.read');
    Route::patch('feedbacks/{feedback}/unread', [FeedbackController::class, 'markUnread'])->name('feedbacks.unread');
    Route::delete('feedbacks/{feedback}', [FeedbackController::class, 'destroy'])->name('feedbacks.destroy');

    Route::apiResource('tickets', TicketController::class);
    Route::post('tickets/{ticket}/stage', [TicketController::class, 'stage'])->name('tickets.stage');
    Route::post('tickets/{ticket}/confirm-deploy', [TicketController::class, 'confirmDeploy'])->name('tickets.confirm-deploy');
    Route::post('tickets/{ticket}/revoke-deploy', [TicketController::class, 'revokeDeploy'])->name('tickets.revoke-deploy');
    Route::post('tickets/{ticket}/notes', [TicketController::class, 'note'])->name('tickets.notes');
    Route::post('tickets/{ticket}/feedbacks', [TicketController::class, 'attach'])->name('tickets.feedbacks.attach');
    Route::delete('tickets/{ticket}/feedbacks/{feedback}', [TicketController::class, 'detach'])->name('tickets.feedbacks.detach');
});

Route::group([
    'prefix' => 'api/feedbacks/v1/public',
    'as'     => 'feedbacks.v1.public.',
], function () {
    Route::get('{key}/config', [PublicFeedbackController::class, 'config'])->name('config');
    Route::post('{key}', [PublicFeedbackController::class, 'store'])
        ->middleware('throttle:feedback-submit')
        ->name('store');
});
