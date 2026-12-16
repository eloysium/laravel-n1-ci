<?php

namespace Eloysium\N1Ci\Tests;

use Eloysium\N1Ci\Collector;
use Eloysium\N1Ci\Tests\Fixtures\Post;

class CollectorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/n1-ci-collector-'.uniqid();
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*.json') ?: []);
        @rmdir($this->dir);

        parent::tearDown();
    }

    public function test_it_writes_an_empty_report_when_there_are_no_violations(): void
    {
        Collector::persistTo($this->dir);

        $path = Collector::write();

        $this->assertSame($this->dir.'/n1-ci-'.getmypid().'.json', $path);
        $this->assertSame(
            ['version' => 1, 'pid' => getmypid(), 'violations' => []],
            json_decode((string) file_get_contents($path), true),
        );
    }

    public function test_it_writes_recorded_violations(): void
    {
        $this->seedPosts(2);
        Post::all()->each(fn (Post $post) => $post->comments);

        Collector::persistTo($this->dir);
        $report = json_decode((string) file_get_contents((string) Collector::write()), true);

        $this->assertCount(1, $report['violations']);
        $this->assertSame('tests/CollectorTest.php', $report['violations'][0]['file']);
        $this->assertSame(2, $report['violations'][0]['count']);
    }

    public function test_each_process_writes_its_own_report_when_it_exits(): void
    {
        $script = sprintf(
            'require %s; Eloysium\N1Ci\Collector::persistTo(%s); echo getmypid();',
            var_export(dirname(__DIR__).'/vendor/autoload.php', true),
            var_export($this->dir, true),
        );

        $pid = (string) shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($script));

        $this->assertMatchesRegularExpression('/^\d+$/', $pid);
        $this->assertFileExists("{$this->dir}/n1-ci-{$pid}.json");
    }
}
