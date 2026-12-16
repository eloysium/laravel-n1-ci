<?php

namespace Eloysium\N1Ci\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

/**
 * Mimics an app provider that boots after ours and relaxes strict mode,
 * e.g. Model::shouldBeStrict($this->app->isLocal()).
 */
class LaxAppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::shouldBeStrict(false);
    }
}
