# laravel-n1-ci

Catch Eloquent N+1 queries while your Laravel test suite runs in CI, and get a pull request comment with the file, the line and the `with()` that fixes each one.

[![Tests](https://github.com/eloysium/laravel-n1-ci/actions/workflows/tests.yml/badge.svg)](https://github.com/eloysium/laravel-n1-ci/actions/workflows/tests.yml)

## Why

N+1 queries rarely show up in review. The loop looks innocent, the page is fast with ten rows of seed data, and the problem only appears in production with ten thousand. Tools like `beyondcode/laravel-query-detector` and `Model::preventLazyLoading()` help, but only while someone is running the app locally and looking at the output.

Your test suite already exercises most of those code paths. This package listens to Eloquent while the tests run in CI, collects every N+1 it sees, and reports them on the pull request where the code is being reviewed. It never throws, so it does not break existing tests: you can adopt it on a large codebase and fix findings over time, or turn on `fail-on-violations` once you are clean.

## Install

```bash
composer require --dev eloysium/laravel-n1-ci
```

The service provider is registered through package auto-discovery. Detection is off until `N1_CI=true` is set. To change the defaults, publish the config:

```bash
php artisan vendor:publish --tag=n1-ci-config
```

| Key | Env | Default |
| --- | --- | --- |
| `enabled` | `N1_CI` | `false` |
| `report_dir` | `N1_CI_REPORT_DIR` | `build/n1-ci` (relative to the base path) |

Add `/build/` (or your report directory) to `.gitignore`.

## Usage

Run your tests with `N1_CI=true`, then add the action. This is [`examples/workflow.yml`](examples/workflow.yml):

```yaml
name: Tests

on:
  push:
    branches: [main]
  pull_request:

jobs:
  tests:
    runs-on: ubuntu-latest

    permissions:
      contents: read
      pull-requests: write

    steps:
      - uses: actions/checkout@v4

      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.4'
          coverage: none

      - run: composer install --no-interaction --prefer-dist --no-progress

      - run: cp .env.example .env && php artisan key:generate

      - name: Run tests
        run: php artisan test
        env:
          N1_CI: true

      - name: Report N+1 queries
        if: always()
        uses: eloysium/laravel-n1-ci@v1
        with:
          fail-on-violations: false
```

`if: always()` makes the report run even when a test fails. Parallel testing (`php artisan test --parallel`, paratest) works: each process writes its own file and the report merges them.

### Action inputs

| Input | Default | Description |
| --- | --- | --- |
| `report-dir` | `build/n1-ci` | Where the test suite wrote its reports. |
| `comment` | `true` | Create or update a comment on the pull request. |
| `fail-on-violations` | `false` | Fail the job when any N+1 was found. |
| `github-token` | `${{ github.token }}` | Token used to comment. Needs `pull-requests: write`. |

The report is also written to the job summary, so pushes to `main` get it too. On pull requests the action keeps a single comment up to date instead of adding a new one on every push.

### Running the report yourself

The CLI does not need artisan, so you can use it locally or in another CI system:

```bash
N1_CI=true php artisan test
vendor/bin/n1-ci report --format=text
```

```
n1-ci report [--dir=build/n1-ci] [--format=markdown|text|json] [--fail-on-violations]
```

| Exit code | Meaning |
| --- | --- |
| `0` | Report rendered. |
| `1` | Violations found and `--fail-on-violations` was given. |
| `2` | The report directory is missing or empty (the tests did not run with `N1_CI=true`). |
| `3` | Invalid arguments. |

In markdown output, locations link to `https://github.com/$GITHUB_REPOSITORY/blob/$SHA/path#Lline` when `GITHUB_REPOSITORY` and `N1CI_SHA` (or `GITHUB_SHA`) are set.

## Sample PR comment

> ## N+1 query report
>
> **3** N+1 locations found (28 lazy loads in total). Eager load the relation to fix each one.
>
> | Location | Model | Relation | Hits | Suggested fix |
> | --- | --- | --- | ---: | --- |
> | [`app/Http/Controllers/PostController.php:24`](#) | `App\Models\Post` | `comments` | 12 | `->with('comments')` on the query, or `->load('comments')` on an existing collection |
> | [`app/Http/Resources/PostResource.php:19`](#) | `App\Models\Post` | `author` | 12 | `->with('author')` on the query, or `->load('author')` on an existing collection |
> | [`app/Jobs/SendDigest.php:31`](#) | `App\Models\User` | `subscriptions` | 4 | `->with('subscriptions')` on the query, or `->load('subscriptions')` on an existing collection |

When the run is clean, the comment says "No N+1 queries detected".

## How it works

1. **Detection uses Eloquent's own hook.** When enabled, the provider calls `Model::preventLazyLoading()` and `Model::handleLazyLoadingViolationUsing()` with a handler that records instead of throwing. The relation still loads, so your tests behave exactly as before.
2. **Only real N+1s are flagged.** Eloquent marks a model as "prevents lazy loading" only when it was hydrated as part of a result with more than one row (`Builder::hydrate()` checks `count($items) > 1`). `Post::find(1)->comments` is fine; `foreach (Post::all() as $post) $post->comments` is the N+1.
3. **Location.** The handler walks the backtrace and keeps the first frame outside `vendor/` and outside this package, stored relative to `base_path()`. Identical file, line, model and relation are merged and counted. The first PHPUnit test that triggered it is kept for the text and JSON output.
4. **Reports.** A shutdown function in each PHP process writes `n1-ci-<pid>.json` to the report directory, even when nothing was found, so "ran clean" can be told apart from "didn't run".
5. **The action** renders the merged report as markdown, writes it to the job summary, finds an existing comment by the hidden `<!-- laravel-n1-ci -->` marker and updates it (or creates one), then optionally fails the job.

## Limitations

- **One violation handler.** Eloquent keeps a single global handler. This package registers its handler in an `app->booted()` callback, so it runs after your service providers and also survives `Model::shouldBeStrict(false)` in `AppServiceProvider`. If something registers its own `handleLazyLoadingViolationUsing()` after that, for example in a test's `setUp()`, whichever registers last wins.
- **Only what your tests execute.** Code paths without tests are not checked.
- **Lazy loads only.** Repeated queries that are not relation lazy loads (a `User::find()` inside a loop, for example) are not detected.
- **Automatic eager loading hides N+1s.** With `Model::automaticallyEagerLoadRelationships()` enabled, Eloquent resolves the relation before the violation check, so nothing is reported (which is fine, since nothing is lazy loaded one by one).
- **Blade views** point at the compiled file in `storage/framework/views`, not the `.blade.php` source.
- **`cursor()`** marks every model, so a lazy load inside a `cursor()` loop is reported even for a single row.
- **Paths** are relative to `base_path()`. If the Laravel app lives in a subdirectory of the repository, the GitHub links will be missing that prefix.
- **Old reports** are not cleaned up. CI starts from a fresh checkout; locally, delete `build/n1-ci` before a run.
- **Fork pull requests** get a read-only token, so the comment step logs a warning instead of commenting. The job summary still has the report.

## Why I built this

I kept finding N+1 queries in code review, usually after they had been merged and someone noticed a slow page. Laravel already knows when a lazy load is an N+1; the gap was getting that signal in front of the reviewer at the right moment. Running it on the test suite in CI and commenting on the pull request closes that loop without anyone having to remember to turn on a debug tool.

## Requirements

PHP 8.2+ and Laravel 12 or 13 (Laravel 13 needs PHP 8.3+).

## Testing

```bash
composer install
composer test
```

## License

MIT. See [LICENSE](LICENSE).
