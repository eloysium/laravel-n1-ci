<?php

namespace Eloysium\N1Ci\Tests;

use PHPUnit\Framework\TestCase;

class ReportCliTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/n1-ci-cli-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
    }

    public function test_it_merges_reports_from_every_process(): void
    {
        $this->writeReport(101, [
            $this->violation('app/Http/Controllers/PostController.php', 21, 'App\Models\Post', 'comments', 3, 'Tests\Feature\PostTest::test_index'),
            $this->violation('app/Http/Controllers/PostController.php', 22, 'App\Models\Post', 'author', 1),
        ]);
        $this->writeReport(102, [
            $this->violation('app/Http/Controllers/PostController.php', 21, 'App\Models\Post', 'comments', 4, 'Tests\Feature\PostTest::test_search'),
        ]);
        $this->writeReport(103, []);

        [$code, $stdout] = $this->runCli('--format=json');

        $this->assertSame(0, $code);
        $this->assertSame([
            'locations' => 2,
            'hits' => 8,
            'violations' => [
                $this->violation('app/Http/Controllers/PostController.php', 21, 'App\Models\Post', 'comments', 7, 'Tests\Feature\PostTest::test_index'),
                $this->violation('app/Http/Controllers/PostController.php', 22, 'App\Models\Post', 'author', 1),
            ],
        ], json_decode($stdout, true));
    }

    public function test_markdown_output_links_to_the_source_on_github(): void
    {
        $this->writeReport(1, [$this->violation('app/Models/Post.php', 40, 'App\Models\Post', 'comments', 5)]);

        [$code, $stdout] = $this->runCli('--format=markdown', [
            'GITHUB_REPOSITORY' => 'acme/shop',
            'GITHUB_SHA' => 'merge-sha',
            'N1CI_SHA' => 'head-sha',
        ]);

        $this->assertSame(0, $code);
        $this->assertStringStartsWith("<!-- laravel-n1-ci -->\n## N+1 query report\n", $stdout);
        $this->assertStringContainsString('**1** N+1 location found (5 lazy loads in total).', $stdout);
        $this->assertStringContainsString('| Location | Model | Relation | Hits | Suggested fix |', $stdout);
        $this->assertStringContainsString(
            "| [`app/Models/Post.php:40`](https://github.com/acme/shop/blob/head-sha/app/Models/Post.php#L40) | `App\Models\Post` | `comments` | 5 | `->with('comments')` on the query, or `->load('comments')` on an existing collection |",
            $stdout,
        );
    }

    public function test_markdown_falls_back_to_github_sha_and_to_plain_locations(): void
    {
        $this->writeReport(1, [$this->violation('app/Models/Post.php', 40, 'App\Models\Post', 'comments', 1)]);

        [, $linked] = $this->runCli('--format=markdown', ['GITHUB_REPOSITORY' => 'acme/shop', 'GITHUB_SHA' => 'merge-sha']);
        [, $plain] = $this->runCli('--format=markdown');

        $this->assertStringContainsString('(https://github.com/acme/shop/blob/merge-sha/app/Models/Post.php#L40)', $linked);
        $this->assertStringContainsString('| `app/Models/Post.php:40` |', $plain);
        $this->assertStringNotContainsString('https://', $plain);
    }

    public function test_markdown_says_so_when_the_run_was_clean(): void
    {
        $this->writeReport(1, []);

        [$code, $stdout] = $this->runCli('--fail-on-violations');

        $this->assertSame(0, $code);
        $this->assertSame("<!-- laravel-n1-ci -->\n## N+1 query report\n\nNo N+1 queries detected. :white_check_mark:\n", $stdout);
    }

    public function test_text_output(): void
    {
        $this->writeReport(1, [$this->violation('app/Models/Post.php', 40, 'App\Models\Post', 'comments', 2, 'Tests\PostTest::test_it')]);

        [$code, $stdout] = $this->runCli('--format=text');

        $this->assertSame(0, $code);
        $this->assertSame(<<<'TXT'
            1 N+1 location(s), 2 lazy load(s):

              app/Models/Post.php:40
                App\Models\Post::$comments lazy loaded 2 time(s)
                fix: ->with('comments') on the query, or ->load('comments') on the collection
                first seen in: Tests\PostTest::test_it

            TXT, $stdout);
    }

    public function test_fail_on_violations_exits_with_1(): void
    {
        $this->writeReport(1, [$this->violation('app/Models/Post.php', 40, 'App\Models\Post', 'comments', 2)]);

        [$code, $stdout] = $this->runCli('--format=text --fail-on-violations');

        $this->assertSame(1, $code);
        $this->assertStringContainsString('app/Models/Post.php:40', $stdout);
        $this->assertSame(0, $this->runCli('--format=text')[0]);
    }

    public function test_a_missing_directory_exits_with_2(): void
    {
        [$code, $stdout, $stderr] = $this->runCli('', [], $this->dir.'/nope');

        $this->assertSame(2, $code);
        $this->assertSame('', $stdout);
        $this->assertStringContainsString('does not exist', $stderr);
    }

    public function test_an_empty_directory_exits_with_2(): void
    {
        [$code, , $stderr] = $this->runCli();

        $this->assertSame(2, $code);
        $this->assertStringContainsString('contains no reports', $stderr);
    }

    public function test_invalid_arguments_exit_with_3(): void
    {
        $this->assertSame(3, $this->runCli('--format=xml')[0]);
        $this->assertSame(3, $this->runCli('--nope')[0]);
    }

    /**
     * @param  array<string, string>  $env
     * @return array{0: int, 1: string, 2: string}
     */
    private function runCli(string $options = '', array $env = [], ?string $dir = null): array
    {
        $command = array_merge(
            [PHP_BINARY, dirname(__DIR__).'/bin/n1-ci', 'report', '--dir='.($dir ?? $this->dir)],
            array_values(array_filter(explode(' ', $options))),
        );

        // Start from a clean environment so the CI runner's own GITHUB_* variables don't leak in.
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env + ['PATH' => (string) getenv('PATH')]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), (string) $stdout, (string) $stderr];
    }

    /**
     * @param  list<array<string, mixed>>  $violations
     */
    private function writeReport(int $pid, array $violations): void
    {
        file_put_contents("{$this->dir}/n1-ci-{$pid}.json", json_encode(['version' => 1, 'pid' => $pid, 'violations' => $violations]));
    }

    /**
     * @return array{file: string, line: int, model: string, relation: string, count: int, test: ?string}
     */
    private function violation(string $file, int $line, string $model, string $relation, int $count, ?string $test = null): array
    {
        return compact('file', 'line', 'model', 'relation', 'count', 'test');
    }
}
