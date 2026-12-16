<?php

namespace Eloysium\N1Ci;

use InvalidArgumentException;

/**
 * Merges the per-process JSON reports and renders them for humans and machines.
 */
final class Report
{
    public const MARKER = '<!-- laravel-n1-ci -->';

    /**
     * @param  list<array{file: string, line: int, model: string, relation: string, count: int, test: ?string}>  $violations
     */
    public function __construct(
        public readonly array $violations,
        public readonly int $files,
    ) {}

    /**
     * @throws InvalidArgumentException when the directory is missing or holds no reports
     */
    public static function fromDirectory(string $dir): self
    {
        if (! is_dir($dir)) {
            throw new InvalidArgumentException("Report directory \"{$dir}\" does not exist. Did the test suite run with N1_CI=true?");
        }

        $paths = glob(rtrim($dir, '/\\').DIRECTORY_SEPARATOR.'*.json') ?: [];

        if ($paths === []) {
            throw new InvalidArgumentException("Report directory \"{$dir}\" contains no reports. Did the test suite run with N1_CI=true?");
        }

        $merged = [];

        foreach ($paths as $path) {
            $data = json_decode((string) file_get_contents($path), true);

            if (! is_array($data) || ! is_array($data['violations'] ?? null)) {
                throw new InvalidArgumentException("\"{$path}\" is not a laravel-n1-ci report.");
            }

            foreach ($data['violations'] as $v) {
                $key = "{$v['file']}:{$v['line']}:{$v['model']}:{$v['relation']}";

                if (isset($merged[$key])) {
                    $merged[$key]['count'] += (int) $v['count'];
                    $merged[$key]['test'] ??= $v['test'] ?? null;

                    continue;
                }

                $merged[$key] = [
                    'file' => (string) $v['file'],
                    'line' => (int) $v['line'],
                    'model' => (string) $v['model'],
                    'relation' => (string) $v['relation'],
                    'count' => (int) $v['count'],
                    'test' => $v['test'] ?? null,
                ];
            }
        }

        $violations = array_values($merged);

        usort($violations, fn (array $a, array $b) => [$b['count'], $a['file'], $a['line'], $a['relation']]
            <=> [$a['count'], $b['file'], $b['line'], $b['relation']]);

        return new self($violations, count($paths));
    }

    public function hasViolations(): bool
    {
        return $this->violations !== [];
    }

    public function totalHits(): int
    {
        return array_sum(array_column($this->violations, 'count'));
    }

    /**
     * @param  array<string, string|false|null>  $env  GITHUB_REPOSITORY, N1CI_SHA / GITHUB_SHA, GITHUB_SERVER_URL
     */
    public function toMarkdown(array $env = []): string
    {
        $out = [self::MARKER, '## N+1 query report', ''];

        if (! $this->hasViolations()) {
            $out[] = 'No N+1 queries detected. :white_check_mark:';

            return implode("\n", $out)."\n";
        }

        $out[] = sprintf(
            '**%d** N+1 %s found (%d lazy %s in total). Eager load the relation to fix each one.',
            count($this->violations),
            count($this->violations) === 1 ? 'location' : 'locations',
            $this->totalHits(),
            $this->totalHits() === 1 ? 'load' : 'loads',
        );
        $out[] = '';
        $out[] = '| Location | Model | Relation | Hits | Suggested fix |';
        $out[] = '| --- | --- | --- | ---: | --- |';

        foreach ($this->violations as $v) {
            $location = "{$v['file']}:{$v['line']}";
            $url = $this->sourceUrl($v['file'], $v['line'], $env);
            $relation = self::cell($v['relation']);

            $out[] = sprintf(
                '| %s | `%s` | `%s` | %d | `->with(\'%s\')` on the query, or `->load(\'%s\')` on an existing collection |',
                $url === null ? '`'.self::cell($location).'`' : '[`'.self::cell($location).'`]('.$url.')',
                self::cell($v['model']),
                $relation,
                $v['count'],
                $relation,
                $relation,
            );
        }

        $out[] = '';
        $out[] = '<sub>Reported by laravel-n1-ci from Eloquent lazy loading violations raised during the test suite.</sub>';

        return implode("\n", $out)."\n";
    }

    public function toText(): string
    {
        if (! $this->hasViolations()) {
            return "No N+1 queries detected.\n";
        }

        $out = [sprintf('%d N+1 location(s), %d lazy load(s):', count($this->violations), $this->totalHits()), ''];

        foreach ($this->violations as $v) {
            $out[] = sprintf('  %s:%d', $v['file'], $v['line']);
            $out[] = sprintf('    %s::$%s lazy loaded %d time(s)', $v['model'], $v['relation'], $v['count']);
            $out[] = sprintf("    fix: ->with('%s') on the query, or ->load('%s') on the collection", $v['relation'], $v['relation']);

            if ($v['test'] !== null) {
                $out[] = '    first seen in: '.$v['test'];
            }

            $out[] = '';
        }

        return implode("\n", $out);
    }

    public function toJson(): string
    {
        return json_encode([
            'locations' => count($this->violations),
            'hits' => $this->totalHits(),
            'violations' => $this->violations,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
    }

    /**
     * @param  array<string, string|false|null>  $env
     */
    private function sourceUrl(string $file, int $line, array $env): ?string
    {
        $repository = $env['GITHUB_REPOSITORY'] ?? null;
        $sha = ($env['N1CI_SHA'] ?? null) ?: ($env['GITHUB_SHA'] ?? null);

        if (! $repository || ! $sha || str_starts_with($file, '/') || $file === 'unknown') {
            return null;
        }

        $server = rtrim(($env['GITHUB_SERVER_URL'] ?? null) ?: 'https://github.com', '/');
        $path = implode('/', array_map('rawurlencode', explode('/', $file)));

        return "{$server}/{$repository}/blob/{$sha}/{$path}#L{$line}";
    }

    private static function cell(string $value): string
    {
        return str_replace(['|', '`', "\n"], ['\\|', "'", ' '], $value);
    }
}
