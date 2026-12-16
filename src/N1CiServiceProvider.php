<?php

namespace Eloysium\N1Ci;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class N1CiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/n1-ci.php', 'n1-ci');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/n1-ci.php' => $this->app->configPath('n1-ci.php'),
        ], 'n1-ci-config');

        if (! $this->app['config']->get('n1-ci.enabled')) {
            return;
        }

        $basePath = $this->app->basePath();

        Collector::persistTo($this->resolveReportDir($basePath));

        // Registered once every provider has booted, so an app provider that calls
        // Model::shouldBeStrict() or preventLazyLoading(false) cannot switch us off.
        $this->app->booted(function () use ($basePath) {
            Model::preventLazyLoading();
            Model::handleLazyLoadingViolationUsing(
                fn (Model $model, string $relation) => Collector::record($model, $relation, $basePath)
            );
        });
    }

    private function resolveReportDir(string $basePath): string
    {
        $dir = (string) $this->app['config']->get('n1-ci.report_dir', 'build/n1-ci');

        if (str_starts_with($dir, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $dir)) {
            return $dir;
        }

        return $basePath.DIRECTORY_SEPARATOR.$dir;
    }
}
