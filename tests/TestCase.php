<?php

namespace Eloysium\N1Ci\Tests;

use Eloysium\N1Ci\Collector;
use Eloysium\N1Ci\N1CiServiceProvider;
use Eloysium\N1Ci\Tests\Fixtures\Comment;
use Eloysium\N1Ci\Tests\Fixtures\Post;
use Eloysium\N1Ci\Tests\Fixtures\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected bool $detectionEnabled = true;

    protected function setUp(): void
    {
        // Eloquent's lazy loading switches are static and outlive each test's app.
        Model::preventLazyLoading(false);
        Model::handleLazyLoadingViolationUsing(null);
        Collector::reset();

        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('title');
            $table->timestamps();
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained();
            $table->string('body');
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        Model::preventLazyLoading(false);
        Model::handleLazyLoadingViolationUsing(null);
        Collector::reset();
    }

    protected function getPackageProviders($app): array
    {
        return [N1CiServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('n1-ci.enabled', $this->detectionEnabled);
        // Keep the shutdown report of this test process out of the way.
        $app['config']->set('n1-ci.report_dir', dirname(__DIR__).'/build/test-run');
    }

    protected function seedPosts(int $count = 3): void
    {
        $user = User::create(['name' => 'Ada']);

        for ($i = 1; $i <= $count; $i++) {
            $post = Post::create(['user_id' => $user->id, 'title' => "Post {$i}"]);
            Comment::create(['post_id' => $post->id, 'body' => 'First!']);
            Comment::create(['post_id' => $post->id, 'body' => 'Second!']);
        }
    }
}
