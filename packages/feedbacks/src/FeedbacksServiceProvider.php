<?php

namespace HafizRuslan\Feedbacks;

use HafizRuslan\Feedbacks\Console\FixerTokenCommand;
use HafizRuslan\Feedbacks\Http\Middleware\PublicFeedbackCors;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class FeedbacksServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes/api.php');
        $this->loadRoutesFrom(__DIR__.'/routes/web.php');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'feedbacks');

        if ($this->app->runningInConsole()) {
            $this->commands([FixerTokenCommand::class]);
        }

        $this->app->make(Kernel::class)->prependMiddleware(PublicFeedbackCors::class);

        RateLimiter::for('feedback-submit', fn (Request $request) => Limit::perMinute(10)
            ->by($request->ip().'|'.$request->route('key')));
    }
}
