<?php

namespace Eloysium\N1Ci;

use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;

/**
 * Process-wide store of lazy loading violations.
 *
 * Static on purpose: test suites rebuild the application for every test, and the
 * violations have to survive until the process exits and the report is written.
 */
final class Collector
{
    /** @var array<string, array{file: string, line: int, model: string, relation: string, count: int, test: ?string}> */
    private static array $violations = [];

    private static ?string $reportDir = null;

    private static bool $shutdownRegistered = false;

    public static function record(Model $model, string $relation, string $basePath): void
    {
        [$file, $line, $test] = self::locate($basePath);
        $class = $model::class;
        $key = "{$file}:{$line}:{$class}:{$relation}";

        if (isset(self::$violations[$key])) {
            self::$violations[$key]['count']++;

            return;
        }

        self::$violations[$key] = [
            'file' => $file,
            'line' => $line,
            'model' => $class,
            'relation' => $relation,
            'count' => 1,
            'test' => $test,
        ];
    }

    /**
     * @return list<array{file: string, line: int, model: string, relation: string, count: int, test: ?string}>
     */
    public static function violations(): array
    {
        return array_values(self::$violations);
    }

    public static function reset(): void
    {
        self::$violations = [];
    }

    public static function persistTo(string $dir): void
    {
        self::$reportDir = $dir;

        if (! self::$shutdownRegistered) {
            self::$shutdownRegistered = true;
            register_shutdown_function(static fn () => self::write());
        }
    }

    /**
     * Write this process's report. An empty report is still written, so that
     * "ran and found nothing" can be told apart from "never ran".
     */
    public static function write(): ?string
    {
        if (self::$reportDir === null) {
            return null;
        }

        if (! is_dir(self::$reportDir) && ! @mkdir(self::$reportDir, 0777, true) && ! is_dir(self::$reportDir)) {
            fwrite(STDERR, "laravel-n1-ci: could not create report directory ".self::$reportDir.PHP_EOL);

            return null;
        }

        $path = self::$reportDir.DIRECTORY_SEPARATOR.'n1-ci-'.getmypid().'.json';

        file_put_contents($path, json_encode([
            'version' => 1,
            'pid' => getmypid(),
            'violations' => self::violations(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);

        return $path;
    }

    /**
     * Find the first stack frame in application code: outside vendor/ and outside
     * this package. Also picks up the running PHPUnit test, when there is one.
     *
     * @return array{0: string, 1: int, 2: ?string}
     */
    private static function locate(string $basePath): array
    {
        $file = 'unknown';
        $line = 0;
        $test = null;
        $found = false;

        foreach (debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT) as $frame) {
            if (! $found && isset($frame['file']) && self::isApplicationFile($frame['file'])) {
                $file = self::relativePath($frame['file'], $basePath);
                $line = $frame['line'] ?? 0;
                $found = true;
            }

            if (isset($frame['object']) && $frame['object'] instanceof TestCase) {
                $test = $frame['object']::class.'::'.$frame['object']->name();
                break;
            }
        }

        return [$file, $line, $test];
    }

    private static function isApplicationFile(string $file): bool
    {
        $file = str_replace('\\', '/', $file);

        return ! str_contains($file, '/vendor/')
            && ! str_starts_with($file, str_replace('\\', '/', __DIR__).'/');
    }

    private static function relativePath(string $file, string $basePath): string
    {
        $file = str_replace('\\', '/', $file);

        // Fall back to the working directory, which is the repository root in CI
        // (and covers package test suites, where base_path() is inside vendor/).
        foreach ([$basePath, (string) getcwd()] as $root) {
            $root = rtrim(str_replace('\\', '/', $root), '/').'/';

            if ($root !== '/' && str_starts_with($file, $root)) {
                return substr($file, strlen($root));
            }
        }

        return $file;
    }
}
