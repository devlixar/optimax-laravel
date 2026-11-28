<?php

namespace Devlixar\Optimax;

use Devlixar\Optimax\Console\GenerateSitemapCommand;
use Illuminate\Support\ServiceProvider;

class OptimaxServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/optimax.php', 'optimax');

        $this->app->singleton(OptimaxClient::class, fn ($app) => new OptimaxClient(
            $app['config']->get('optimax.api_key'),
            (string) $app['config']->get('optimax.base_url'),
            (int) $app['config']->get('optimax.timeout', 30),
        ));

        $this->app->singleton(SitemapManager::class, fn ($app) => new SitemapManager(
            $app->make(OptimaxClient::class),
            (array) $app['config']->get('optimax'),
        ));
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/optimax.php' => config_path('optimax.php'),
        ], 'optimax-config');

        if ($this->app->runningInConsole()) {
            $this->commands([GenerateSitemapCommand::class]);
        }

        if (config('optimax.routes.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/optimax.php');
        }
    }
}
