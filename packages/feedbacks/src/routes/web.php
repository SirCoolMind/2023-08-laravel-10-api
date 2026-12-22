<?php

use HafizRuslan\Feedbacks\Http\Controllers\HostedFormController;
use Illuminate\Support\Facades\Route;

Route::get('feedback/{key}', HostedFormController::class)->name('feedbacks.hosted');
