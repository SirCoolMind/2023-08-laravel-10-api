<?php

use App\Providers\AppServiceProvider;
use App\Providers\BrevoMailServiceProvider;
use HafizRuslan\Finance\FinanceServiceProvider;
use HafizRuslan\KpopCollection\KpopCollectionServiceProvider;
use HafizRuslan\WorkProject\WorkProjectServiceProvider;
use SirCoolMind\UploadedFiles\UploadedFilesServiceProvider;

return [
    AppServiceProvider::class,
    BrevoMailServiceProvider::class,

    // Feature packages under packages/*
    FinanceServiceProvider::class,
    KpopCollectionServiceProvider::class,
    UploadedFilesServiceProvider::class,
    WorkProjectServiceProvider::class,
];
