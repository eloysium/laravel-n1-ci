<?php

namespace Eloysium\N1Ci\Tests;

use Eloysium\N1Ci\Collector;
use Eloysium\N1Ci\Tests\Fixtures\Post;

class DetectionTest extends TestCase
{
    public function test_lazy_loading_inside_a_loop_is_recorded_with_its_location(): void
    {
        $this->seedPosts(3);

        $line = __LINE__ + 1;
        foreach (Post::all() as $post) { $post->comments->count(); }

        $this->assertSame([[
            'file' => 'tests/DetectionTest.php',
            'line' => $line,
            'model' => Post::class,
            'relation' => 'comments',
            'count' => 3,
            'test' => self::class.'::test_lazy_loading_inside_a_loop_is_recorded_with_its_location',
        ]], Collector::violations());
    }

    public function test_the_relation_still_loads_after_a_violation_is_recorded(): void
    {
        $this->seedPosts(2);

        $counts = Post::all()->map(fn (Post $post) => $post->comments->count())->all();

        $this->assertSame([2, 2], $counts);
        $this->assertCount(1, Collector::violations());
        $this->assertSame(2, Collector::violations()[0]['count']);
    }

    public function test_different_relations_and_lines_are_recorded_separately(): void
    {
        $this->seedPosts(2);
        $posts = Post::all();

        foreach ($posts as $post) { $post->comments; }
        foreach ($posts as $post) { $post->user; }

        $this->assertSame(['comments', 'user'], array_column(Collector::violations(), 'relation'));
    }

    public function test_eager_loading_records_nothing(): void
    {
        $this->seedPosts(3);

        foreach (Post::with(['comments', 'user'])->get() as $post) {
            $post->comments->count();
            $post->user->name;
        }

        Post::all()->load('comments')->each(fn (Post $post) => $post->comments->count());

        $this->assertSame([], Collector::violations());
    }

    public function test_lazy_loading_a_single_model_records_nothing(): void
    {
        $this->seedPosts(3);

        Post::first()->comments->count();
        Post::find(2)->user->name;

        $this->assertSame([], Collector::violations());
    }
}
