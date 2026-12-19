<?php

use App\Providers\AppServiceProvider;
use App\Providers\BrevoMailServiceProvider;
use HafizRuslan\Feedbacks\FeedbacksServiceProvider;
use HafizRuslan\Finance\FinanceServiceProvider;
use HafizRuslan\KpopCollection\KpopCollectionServiceProvider;
use HafizRuslan\UploadedFiles\UploadedFilesServiceProvider;
use HafizRuslan\Vehicles\VehiclesServiceProvider;
use HafizRuslan\WorkProject\WorkProjectServiceProvider;

return [
    AppServiceProvider::class,
    BrevoMailServiceProvider::class,

    // Feature packages under packages/*
    FeedbacksServiceProvider::class,
    VehiclesServiceProvider::class,
    FinanceServiceProvider::class,
    KpopCollectionServiceProvider::class,
    UploadedFilesServiceProvider::class,
    WorkProjectServiceProvider::class,
];
