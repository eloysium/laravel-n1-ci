<?php

namespace Eloysium\N1Ci\Tests;

use Eloysium\N1Ci\Collector;
use Eloysium\N1Ci\Tests\Fixtures\LaxAppServiceProvider;
use Eloysium\N1Ci\Tests\Fixtures\Post;

class ProviderOrderTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), LaxAppServiceProvider::class];
    }

    public function test_detection_survives_an_app_provider_that_disables_strict_mode(): void
    {
        $this->seedPosts(2);

        Post::all()->each(fn (Post $post) => $post->comments);

        $this->assertCount(1, Collector::violations());
    }
}
