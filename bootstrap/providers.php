<?php

use App\Providers\AppServiceProvider;
use App\Providers\BrevoMailServiceProvider;
use HafizRuslan\Finance\FinanceServiceProvider;
use HafizRuslan\KpopCollection\KpopCollectionServiceProvider;
use HafizRuslan\UploadedFiles\UploadedFilesServiceProvider;
use HafizRuslan\WorkProject\WorkProjectServiceProvider;

return [
    AppServiceProvider::class,
    BrevoMailServiceProvider::class,

    // Feature packages under packages/*
    FinanceServiceProvider::class,
    KpopCollectionServiceProvider::class,
    UploadedFilesServiceProvider::class,
    WorkProjectServiceProvider::class,
];
