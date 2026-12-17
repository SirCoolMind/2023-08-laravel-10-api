<?php

use HafizRuslan\Feedbacks\Http\Controllers\FeedbackController;
use HafizRuslan\Feedbacks\Http\Controllers\PublicFeedbackController;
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
    Route::patch('feedbacks/{feedback}/read', [FeedbackController::class, 'markRead'])->name('feedbacks.read');
    Route::patch('feedbacks/{feedback}/unread', [FeedbackController::class, 'markUnread'])->name('feedbacks.unread');
    Route::delete('feedbacks/{feedback}', [FeedbackController::class, 'destroy'])->name('feedbacks.destroy');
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
