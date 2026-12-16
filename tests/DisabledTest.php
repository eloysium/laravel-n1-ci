<?php

namespace Eloysium\N1Ci\Tests;

use Eloysium\N1Ci\Collector;
use Eloysium\N1Ci\Tests\Fixtures\Post;
use Illuminate\Database\Eloquent\Model;

class DisabledTest extends TestCase
{
    protected bool $detectionEnabled = false;

    public function test_nothing_is_recorded_when_disabled(): void
    {
        $this->seedPosts(3);

        foreach (Post::all() as $post) {
            $post->comments->count();
        }

        $this->assertFalse(Model::preventsLazyLoading());
        $this->assertSame([], Collector::violations());
    }
}
