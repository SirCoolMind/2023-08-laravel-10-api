<?php

use HafizRuslan\UploadedFiles\Http\Controllers\UploadedFileController;

// Public
Route::get('files/download/{id}/{filename?}', [UploadedFileController::class, 'download'])->name('files.download');
