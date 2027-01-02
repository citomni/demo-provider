# tests/

Standalone PHP test suites, as defined by the CitOmni testing guide ([`contribute/testing-guide.md`](https://github.com/citomni/docs/blob/main/contribute/testing-guide.md) in citomni/docs). No PHPUnit and no test framework: each suite is a PHP script that runs in its own process.

The suites run in the package root, without an app and without a `vendor/`: only apps have a `vendor/`, so `composer install` never runs in a package. Other packages, citomni/kernel included, load as [Other packages](#other-packages) describes. `.gitattributes` keeps `tests/` out of the installed package.

## Layout

- `tests/run.php` runs every suite: first all `tests/*/run.php`, then all `tests/*/database.php`, each group in alphabetical order. A new suite needs no registration. The file hands over to the [runner of citomni/testing](https://github.com/citomni/testing#runner) and fails without it.
- `tests/<suite>/run.php`: isolated checks, without a database.
- `tests/<suite>/database.php`: checks against a real MySQL or MariaDB server. A suite folder may hold both entry points.
- `tests/<suite>/README.md`: the commands, the expected totals and what the suite covers.
- Helpers of one suite, such as a worker process, sit in its folder. The runner starts only `run.php` and `database.php`.
- `tests/autoload.php` and `tests/Support/cases.php`: the class loading and the case runner that every suite requires. The second also puts PHP in UTC. Not suites.
- `tests/Support/`: classes the suites share, PSR-4 under `CitOmni\DemoProvider\Tests\Support\`. Not a suite.

## Run

```
php tests/run.php
composer test
php tests/notices/run.php
```

The last line of every suite, and of the runner, holds the totals: `N passed, M failed`, with `, K skipped` when something was skipped, and from the runner also when nothing was. The exit code is 1 when a check fails. The runner also fails when no check ran.

In an app that installs the package, `php tests/run.php citomni/demo-provider` in the app root runs the same suites with the app's packages, as [citomni/demo-app](https://github.com/citomni/demo-app/blob/main/tests/README.md) describes.

## Writing a suite

- The script starts with the CLI guard and an error handler that throws `\ErrorException`. A database suite also calls `\mysqli_report(\MYSQLI_REPORT_ERROR | \MYSQLI_REPORT_STRICT)`. Then it requires `\dirname(__DIR__) . '/autoload.php'` and `\dirname(__DIR__) . '/Support/cases.php'`.
- One `test('<name>', function (): void { ... })` per case, with `check()` and `throws()` inside, and `done()` as the last statement. A case name says what must hold, so the `PASS` line reads as a fact.
- Code under test runs unchanged, on the real classes of citomni/kernel: `App`, `Cfg`, `Arr`, `Mode` and the base classes. Never copy or replace one. A double drifts from the kernel, and a suite then passes for code that fails in an app.
- The real `App` comes from [`TestApp`](https://github.com/citomni/testing#testapp) of citomni/testing. The suite gives it the Registries of its providers and the cfg that differs from their baselines, and calls `app()` for an `App` in its own process or `serve()` for the app in a web server.
- A suite runs with PHP in UTC, as the kernel sets it in every app. `tests/Support/cases.php` does that, because `TestApp` does not, and `php.ini` can name any timezone. A case that needs local time sets cfg `locale.timezone` of its app, such as to `Europe/Copenhagen`, and leaves PHP in UTC.
- A case that is about a cfg value gives it to `app()`, as [`notices/run.php`](notices/run.php) does for the limits: `$testApp->app(['demo_provider' => ['notices' => ['max_visible' => 0]]])`. A case that needs a double of a service gives it to `app()` as well, like the [contact suite](https://github.com/citomni/demo-app/blob/main/tests/contact/run.php) of citomni/demo-app.
- Suites never load Composer's autoloader. `tests/autoload.php` loads `CitOmni\DemoProvider\` from `src/`, `CitOmni\DemoProvider\Tests\` from `tests/`, and `CitOmni\Cli\`, `CitOmni\Http\`, `CitOmni\Infrastructure\`, `CitOmni\Kernel\` and `CitOmni\Testing\` from the directory in `CITOMNI_TEST_VENDOR`.
- A suite that loads another package calls `skipWithout()` with the packages' Composer names right after these files, before its first case and before it connects to anything. A suite that uses a tool of citomni/testing then calls `failWithout('citomni/testing')`.
- `skip()` reports a check that did not run. The testing guide says [when a check is skipped](https://github.com/citomni/docs/blob/main/contribute/testing-guide.md#when-a-check-is-skipped); anything else that is missing fails the suite.
- Declare no named class in a suite script: it breaks PSR-4 for `CitOmni\DemoProvider\Tests\`, and Composer warns about it on every install. Use an anonymous class, or a class of its own in `tests/Support/`.

## Other packages

The suites load other packages, citomni/kernel included, only from the directory in `CITOMNI_TEST_VENDOR`, which holds them as `<vendor>/<name>` like an app's `vendor/`.

- An app's `tests/run.php` sets it to the app's `vendor/`. PHP resolves the app's link to the package, so the suites cannot find the app's `vendor/` on their own.
- To run the suites in the package's checkout, set it yourself: to an app's `vendor/`, or to the directory that holds a checkout of each package under `citomni/`.
- A suite whose packages are not there is skipped by `skipWithout()` with one `SKIP` line. A missing package is a limit of where the suite runs; a database server that is down is a fault, and the suite fails. So does a suite that uses a tool of citomni/testing without that package, because the tools are part of the suite.
- Without the variable, `tests/run.php` fails, because it finds the runner in the same directory. A suite that is run directly is skipped and exits with 0. Read the totals: `0 passed` means that nothing was tested.

## What to test where

- Utils: isolated, called directly.
- Policies, Support classes, cfg checks, and argument guards that must fail before persistence: isolated, with an app that has no database, so any access to one fails the case. That is a `TestApp` without citomni/infrastructure among its providers. When a layer below rejects the same input with the same exception, also check where it was thrown, or the case passes without the guard it is about.
- Time: pass the current time to a Policy and choose it in the case. Code that reads the clock itself gets times relative to now. Where a local time is read or shown, use an app in a timezone with daylight saving, a time in winter and one in summer, so that a conversion that is missing, or that has one fixed offset, fails. A case about a certain moment for `NOW()`, such as a change of daylight saving time, sets `timestamp` for the database session of the app, as `setClock()` in `notices/database.php` does.
- Repositories and Operations: database suites with the real Db service, because the SQL and the schema are the contract.
- A race: deterministically, with a competing write at a known point. Real multi-process races are optional checks, run only with `CITOMNI_TEST_PARALLEL=1` and reported as `SKIP` otherwise. [citomni/demo-app](https://github.com/citomni/demo-app) has both kinds.
- A migration that changes rows: on rows from before it, as `migrations/database.php` does. What it makes of them, a second run, and a run that fails.
- Controllers: over HTTP, in a web server that `TestApp` starts, as the suite in `notice-management/` does.
- Commands: each run in a process of its own, as `notice-commands/database.php` does, because the Kernel of citomni/cli takes over the error handler and ends the process.
- Templates and the Registry have no suite of their own here. Try them in an app, such as citomni/demo-app with this package installed from a path repository.

## Database suites

- Connection: `127.0.0.1:3306` over TCP. The password comes only from `CITOMNI_TEST_PASSWORD`; unset means no password. Use a local development server; the suites create and drop databases.
- Each run uses one database of its own. [`TestDatabase`](https://github.com/citomni/testing#testdatabase) of citomni/testing creates `citomni_test_<name>_<random>` as `citomni_test`, a [user](https://github.com/citomni/testing#the-user-of-the-test-databases) whose rights end at such databases, and drops it when the suite ends. The suite imports `sql/citomni_demo-provider.sql`, the current schema, and gives the database to its `TestApp`, whose `db` service then uses it.
- A case prepares and checks its rows on the connection of `TestDatabase`, past the code under test.
- Never put the password on a command line, in a file or in output. Worker processes inherit it through the environment.
- A database suite that runs code of the package needs citomni/infrastructure for the real Db service, so it starts with `skipWithout('citomni/http', 'citomni/infrastructure', 'citomni/kernel')`. One that runs only SQL, such as `migrations/database.php`, needs only citomni/testing. When the server is down, the suite fails; nothing is skipped.

## Rules

- A regression test must fail against the code without the fix it protects. Show that before you rely on it.
- Keep the expected totals in each suite README up to date, also those with `CITOMNI_TEST_PARALLEL=1`.
- The code conventions apply to tests: the license header, tabs, K&R braces, English comments.

## Examples

- [`notice-management/run.php`](notice-management/run.php): the ids that a Controller takes from its routes, over HTTP on the real `App`, without a database.
- [`notice-management/database.php`](notice-management/database.php): a form over HTTP, with its session and its CSRF token, from the typed local time to the moment that the table holds and the page shows.
- [`notice-commands/database.php`](notice-commands/database.php): two Commands, each run in a process of its own through a worker.
- [`notices/run.php`](notices/run.php): a Util, a Policy with a chosen time, cfg checks, argument guards, and an Operation up to the point where it would write, all isolated.
- [`notices/database.php`](notices/database.php): a Repository, a Service and an Operation on the real schema.
- [`migrations/database.php`](migrations/database.php): a migration that changes rows, on rows from before it.
