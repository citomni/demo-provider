# Notice management suite

Checks for `\CitOmni\DemoProvider\Controller\NoticeManagementController` and `\CitOmni\DemoProvider\Controller\NoticeController`: the ids that the first takes from its routes, and the times of a notice from the form to the table, the page and `/notices.json`. The cases send requests over HTTP to an app with the real `App` and the real Registries. The suite has two entry points, which `tests/run.php` runs as separate executions.

| Entry point | Needs |
|---|---|
| `run.php` | citomni/http, citomni/infrastructure and citomni/kernel. The app has no database. |
| `database.php` | The same, and a MySQL/MariaDB server. |

Both also need citomni/testing. The packages load from the directory in `CITOMNI_TEST_VENDOR`, as [`tests/README.md`](../README.md#other-packages) describes.

## Run

```
php tests/notice-management/run.php
php tests/notice-management/database.php
```

Expected results, in that order:

```
1 passed, 0 failed
3 passed, 0 failed
```

An entry point whose packages are not in `CITOMNI_TEST_VENDOR` prints one `SKIP` line and ends with `0 passed, 0 failed, 1 skipped`. Without citomni/testing there, it fails.

## Database

`database.php` connects as `citomni_test` to `127.0.0.1:3306` over TCP, with the password from `CITOMNI_TEST_PASSWORD`, as described in [`tests/README.md`](../README.md#database-suites). Each run creates its own `citomni_test_demo_provider_notice_management_<random>` database, imports `sql/citomni_demo-provider.sql` and drops only that database when it ends. Every check starts from an empty `demoprov_notices` table.

## How it works

[`TestApp`](https://github.com/citomni/testing#testapp) makes an app of citomni/infrastructure and this package, turns the management pages on in its cfg and serves it with PHP's built-in web server.

No request of `run.php` gets as far as the database: `expire()` checks the id and then the CSRF token, and a post without a token goes back to the page. A 303 therefore shows that the id has passed its check. With `(int)$id` in place of `PositiveInt::parse($id)`, the check fails: `07` gets the 303 of notice 7.

The app of `database.php` is in Europe/Copenhagen. Its cases get the page, post its form with the token and the session that came with it, and read the table on the connection of the test database, past the code under test. Every request also fails the case when the app logs an error. The start of a notice may lie in the past, so the starts are fixed dates, in winter, in summer and where the clocks change. An end must lie ahead, so the one that is used is 30 days from now.

## Checks

| Check | Covers |
|---|---|
| A post to end a notice answers 404 when its id is no positive int, before it checks the CSRF token | `expire()` with 0, a leading zero and two numbers above `PHP_INT_MAX`; 7 and `PHP_INT_MAX` pass; nothing is logged as an error |
| A notice that is typed in local time is stored in UTC, and the page shows it in local time | `schedule()` and `page()`: 08:00 in July and in December, an end, and the `datetime` attribute of each time |
| A start in the hour that comes twice is the first of the two moments, and one in the hour that is skipped is refused at its field | 02:30 on the two days on which the clocks change; the refused form keeps the typed time |
| /notices.json gives the times in UTC, and says so | `activeJson()`: the `Z`, a null end, and the fields and their order |

What ending a notice changes is covered by the [notices suite](../notices/README.md). Not covered: the refusals of the scheduling rules over HTTP, a rejected CSRF token, and the page while it is turned off.

`php tests/run.php` runs every suite of the package.
