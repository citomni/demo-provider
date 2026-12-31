# Notices suite

Checks for the site notices feature: `\CitOmni\DemoProvider\Support\LocalTime`, `\CitOmni\DemoProvider\Policy\SchedulingPolicy`, `\CitOmni\DemoProvider\Service\Notices`, `\CitOmni\DemoProvider\Repository\NoticeRepository` and `\CitOmni\DemoProvider\Operation\ScheduleNotice`. They run on the real `App`, which [`TestApp`](https://github.com/citomni/testing#testapp) makes with the Registry of this package, and without Composer's autoloader. The suite has two entry points, which `tests/run.php` runs as separate executions.

| Entry point | Needs |
|---|---|
| `run.php` | citomni/http and citomni/kernel. The checks are isolated: The app has no `db` service. |
| `database.php` | The same, citomni/infrastructure for the real Db service, and a MySQL/MariaDB server. |

Both also need citomni/testing. The packages load from the directory in `CITOMNI_TEST_VENDOR`, as [`tests/README.md`](../README.md#other-packages) describes.

The Controllers, the Commands and the templates are not covered here, and of the Registry only its entry for the notices service. The [notice management suite](../notice-management/README.md) sends requests to a Controller.

## Run

```
php tests/notices/run.php
php tests/notices/database.php
```

Expected results, in that order:

```
15 passed, 0 failed
14 passed, 0 failed
```

An entry point whose packages are not in `CITOMNI_TEST_VENDOR` prints one `SKIP` line and ends with `0 passed, 0 failed, 1 skipped`. Without citomni/testing there, it fails.

`PASS` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

## Database

`database.php` connects as `citomni_test` to `127.0.0.1:3306` over TCP, with the password from `CITOMNI_TEST_PASSWORD`, as described in [`tests/README.md`](../README.md#database-suites). Each run creates its own `citomni_test_demo_provider_notices_<random>` database, imports `sql/citomni_demo-provider.sql` and drops only that database when it ends. Every check starts from an empty `demoprov_notices` table. If a run is interrupted, remove any leftover `citomni_test_demo_provider_notices_*` database after checking that no run is still going.

## How it works

The app of `run.php` has this package as its only provider. Code that reached the database would fail with "Unknown app component: app->db" instead of the expected result. A case that is about a cfg value gives it to `app()`, on top of the cfg of the suite and the baseline of the Registry.

Both entry points use Europe/Copenhagen, which has daylight saving. `database.php` sets it as PHP's timezone before the Db service connects, as the kernel does from cfg `locale.timezone`, so `NOW()` in SQL and the times of the cases agree. The cases build their times relative to the current time, except those that are about a certain moment. These stop the clock of the app's database session at that moment with `setClock()`, so `NOW()` returns it. The case about two calls on either side of a second gives each call a session of its own: The call that waits for the row has the earlier clock and runs last, as it would when the other call held the row.

`SchedulingPolicy` gets the current time as an argument, so its cases choose the time. `ScheduleNotice` reads the clock through `LocalTime`, so its cases use times relative to now.

Fixtures are inserted on the connection of the test database, past the code under test. The second `expire()` check first moves `ended_at` of the ended notice back: a repeated write within the same second would leave the row unchanged and report 0 rows, so without that step the check would pass without the guard.

## Checks

| Check | Covers |
|---|---|
| LocalTime parses the typed forms as local times in the cfg timezone | The four input forms, surrounding whitespace, the timezone |
| LocalTime rejects impossible dates, other forms and a local time that does not exist | Overflow such as 30 February, other formats, trailing text, a time that daylight saving skips |
| LocalTime::now() uses the cfg timezone and falls back to UTC | `locale.timezone` and its fallback |
| SchedulingPolicy allows a notice with or without an end | No end, a future window, a start in the past |
| SchedulingPolicy refuses an empty or too long text | `text_empty`, `text_too_long`; the limit counts characters |
| SchedulingPolicy refuses a start beyond max_lead_days with starts_too_late | The limit is inclusive |
| SchedulingPolicy refuses an end that is not after the start or not after now | `ends_not_after_start`, `ends_in_past`; both bounds are exclusive |
| SchedulingPolicy lists every reason, in check order | Several reasons at once |
| SchedulingPolicy reads the lead limit from cfg demo_provider.notices.max_lead_days | The cfg key; `NoticeConfigException` with the cfg path for a negative, string or null value |
| The notices service rejects an invalid max_visible before it reaches the database | `NoticeConfigException` with the cfg path for 0, a string and null |
| NoticeRepository rejects ids and limits below 1 before it reaches the database | Argument guards |
| NoticeRepository rejects an empty or too long text before it reaches the database | Text guards |
| ScheduleNotice::preflight() reports the notice as it would be stored, in the app timezone | `allowed`, trimmed text, a UTC input converted to the cfg timezone |
| ScheduleNotice::preflight() reports the reasons of SchedulingPolicy | `allowed` false with the reasons |
| ScheduleNotice refuses with the reasons of SchedulingPolicy and writes nothing | `refused` in an app without a `db` service |
| insert() stores a trimmed notice with local times and returns its id | Insert, trimming, a UTC input stored as local time |
| insert() stores a text of exactly 500 characters intact | Multibyte text at the column size |
| listActive() returns only current notices, newest start first, within the limit | Filter, order with `id` as tie-breaker, limit, row shape and types |
| listNotEnded() returns current and upcoming notices by start, with the current flag | Filter, order, the `current` flag, limit |
| expire() ends a current notice once | Guarded update; a second call and a missing id report false |
| expire() leaves a notice whose scheduled end has passed unchanged | The part of the guard that tests `ends_at` |
| expire() of an upcoming notice keeps its scheduled times, and it is not shown when they come | `ended_at` at the current time, `starts_at` and `ends_at` unchanged; neither listed nor ended again between them |
| An ended notice stays ended in the hour that repeats when daylight saving time ends | Ended at 02:45 +02:00, read and ended again at 02:10 +01:00; a current and an upcoming notice |
| An ended notice stays ended for a session with an earlier UTC offset | A connection from before daylight saving time began reads the notice and ends it again |
| Of two calls on either side of a second, one ends the notice, also when the later one gets the row first | The call with the earlier `NOW()` reports false and leaves `ended_at` |
| The schema refuses a level that is not exactly info or warning, and an end before the start | The two check constraints in `sql/citomni_demo-provider.sql`, by name: an unknown level, trailing and leading spaces, another letter case, a tab and `''`; the exact value is stored |
| The notices service returns at most max_visible current notices | The cfg limit, newest start first |
| ScheduleNotice schedules a notice that SchedulingPolicy allows | `scheduled`, the stored row |
| ScheduleNotice refuses with the reasons of SchedulingPolicy and stores nothing | `refused`, no row |

`php tests/run.php` runs every suite of the package.
