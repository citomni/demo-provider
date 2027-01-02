# Migrations suite

Checks for the migration of the package that changes rows: [`sql/migrations/20270102_01_notices_in_utc.sql`](../../sql/migrations/20270102_01_notices_in_utc.sql), which gives the times of the stored notices in UTC. The migrations that only change the structure have no case.

```
php tests/migrations/database.php
```

Expected: `3 passed, 0 failed`

The suite needs citomni/testing in the directory in `CITOMNI_TEST_VENDOR`, as [`tests/README.md`](../README.md#other-packages) describes, and fails without it. It loads no other package and runs no code of this one.

## Database

The suite connects as `citomni_test` to `127.0.0.1:3306` over TCP, with the password from `CITOMNI_TEST_PASSWORD`, as described in [`tests/README.md`](../README.md#database-suites). Each run creates its own `citomni_test_demo_provider_migrations_<random>` database, imports `sql/citomni_demo-provider.sql` and drops only that database when it ends. Every check starts from an empty `demoprov_notices` table and without the table `citomni_migrations`.

## How it works

Each run of the migration has a connection of its own, which the suite closes afterwards. The server stops at the first statement that fails, and rolls the transaction back when the connection ends. That is how a command-line client runs the file when it gets it on its standard input.

The first check compares with what PHP makes of the same local time, because the app showed the times of the stored notices through PHP. It gives the four columns of a row four different times: A column that is converted by the time of its neighbor would otherwise go unnoticed.

The run that fails has a row that no code of the package can store: a start in the hour that is skipped in spring. It ends before it starts when both times are in UTC, which the schema refuses.

## Checks

| Check | Covers |
|---|---|
| The conversion to UTC reads every local time as PHP does, on both sides of each change of the clocks | The four columns, from 1996 to 2045: the seconds before and after each change, the hour that comes twice, the hour that is skipped, and null |
| A second run of the conversion fails on the record and changes nothing | Error 1062, and the rows as the first run left them |
| A run of the conversion that fails leaves the rows and the record as they were, and the next one converts | The record is in the transaction of the rows |

`php tests/run.php` runs every suite of the package.
