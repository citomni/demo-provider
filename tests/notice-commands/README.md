# Notice commands suite

Checks for the times in `\CitOmni\DemoProvider\Command\ScheduleNoticeCommand` and `\CitOmni\DemoProvider\Command\ListNoticesCommand`: what is typed in local time, what the table then holds, and what the text and the JSON show. The commands run in an app with the real `App` and the real Registries, on a MySQL/MariaDB server.

```
php tests/notice-commands/database.php
```

Expected: `4 passed, 0 failed`

The suite loads citomni/cli, citomni/http, citomni/infrastructure and citomni/kernel from the directory in `CITOMNI_TEST_VENDOR`, as [`tests/README.md`](../README.md#other-packages) describes. Without one of them, it prints one `SKIP` line and ends with `0 passed, 0 failed, 1 skipped`. Without citomni/testing there, it fails.

## Database

The suite connects as `citomni_test` to `127.0.0.1:3306` over TCP, with the password from `CITOMNI_TEST_PASSWORD`, as described in [`tests/README.md`](../README.md#database-suites). Each run creates its own `citomni_test_demo_provider_notice_commands_<random>` database, imports `sql/citomni_demo-provider.sql` and drops only that database when it ends. Every check starts from an empty `demoprov_notices` table.

## How it works

[`TestApp`](https://github.com/citomni/testing#testapp) makes the app, which is in Europe/Copenhagen. It writes the cfg of a suite for HTTP alone, so the suite puts what a command needs in `config/citomni_cfg.php` of the app.

`worker.php` runs one command as `bin/citomni` of an app does, in a process of its own: `\CitOmni\Cli\Kernel::run()` takes over the error handler and ends the process with the exit code of the command. A command that ends with another exit code than the expected one fails the case. The suite reads and writes the table on the connection of the test database, past the code under test.

## Checks

| Check | Covers |
|---|---|
| notice:schedule stores typed local times in UTC | `--starts` with a space and with a `T`, in July and in December, and `--ends` |
| notice:schedule takes the first moment of a time that comes twice, and refuses a skipped one as a usage error | 02:30 on the two days on which the clocks change; exit code 2, and nothing stored |
| notice:list shows the times in local time, and with --json in UTC with a Z | Both forms of the output, with and without an end |
| notice:schedule --dry-run shows the times in local time, and with --json in UTC with a Z, and stores nothing | Both forms of the report |

Not covered: `notice:expire`, whose update the [notices suite](../notices/README.md) covers, the other options, and the refusals of the scheduling rules.

`php tests/run.php` runs every suite of the package.
