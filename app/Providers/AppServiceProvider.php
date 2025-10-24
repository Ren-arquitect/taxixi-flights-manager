<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Services\AenaFetcher;
use App\Services\AenaFetcherScraper;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
{
    $this->app->bind(AenaFetcher::class, AenaFetcherScraper::class);
}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
