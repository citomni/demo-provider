# sql/

Database schema files of the package for MySQL and MariaDB. The package's Repositories own every query that runs against these tables; this folder holds only the definitions. The app imports them into its own database, next to its own tables and those of other packages.

## Layout

- `sql/<package>.sql`: the complete schema, executable on an empty database and named after the package: the vendor, an underscore and the package name, like `citomni_demo-provider.sql`. A fresh install imports only this file.
- `sql/migrations/YYYYMMDD_NN_<name>.sql`: one step of a change to an existing database, which changes either the structure or rows, as [Structure or rows](#structure-or-rows) says. The apps that have the package's tables apply the files in name order.

## Changing a schema

- SQL for an existing database is always a migration file, also before the first release, because the development database and the apps that use the package have the tables already. The migration, the complete schema file with the same change and the code that needs it are one commit and one patch. SQL is never delivered beside the patch, as a loose file or as text. Only the first version of a schema has no migration.
- The complete schema file is a dump of the development database. Write a change to it in the form of the dump, so that the next dump gives the same text.
- The comment at the top of a migration says which databases need it, what it requires of the stored rows, which values it changes or loses, and how it relates to the deployment of the code: before it, after it or in any order, and with requests and workers paused when that is needed.
- Never edit a committed migration, because a database may have run it; a mistake gets a migration of its own. The file stays as long as a database may lack it.

### Structure or rows

- A migration changes either the structure or rows, never both. MariaDB and MySQL commit a change of the structure at once, so a file with both can stop halfway, and then it cannot be run again and has to be finished by hand. A change that needs both gets a file for each step, such as a column that may be `NULL`, then its values, then `NOT NULL`. A migration that changes rows leaves the complete schema file as it is.
- All changes of rows in a file are in one transaction, so a run that stops on the way changes none of them, and the file can be run again.
- The tables show whether a column is there, but not whether rows were changed. So a migration that changes rows puts itself on record, in the same transaction. A second run then fails at the record with error 1062, before it changes anything:

```sql
CREATE TABLE IF NOT EXISTS citomni_migrations (
	package varchar(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	file varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
	method varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
	git_sha char(40) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
	recorded_at datetime NOT NULL,
	PRIMARY KEY (package, file)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

START TRANSACTION;

INSERT INTO citomni_migrations (package, file, method, recorded_at)
VALUES ('acme/shop', 'sql/migrations/20270102_01_prices.sql', 'executed', UTC_TIMESTAMP());

UPDATE acme_prices SET amount = amount * 100;

COMMIT;
```

- Copy the table as it stands. `package` is the Composer name of the package, and `file` the path of the migration in its repository. The table is the record of the database and not of a package: Whichever migration needs it first makes it, and no schema file has it. It is the one change of the structure that stands beside rows, because it can be run again.
- The record keeps a file from running twice, but it does not know what the rows hold before the first run. Where a value does not show which form it has, such as a `datetime` without its zone, a row that the new code has written already is changed as well, without an error. So the comment at the top says what every row must hold, and the file runs after the last write of the old code and before the first of the new.
- By hand, run such a file with a client that stops at the first error and ends its session, so that the server rolls the transaction back. `mariadb` and `mysql` do that when they get the file on their standard input. With `--force` or the command `source`, they can go on to the `COMMIT`: A second run then changes the rows again, and a run that failed is on record without its changes. In a program that keeps its session open after an error, run `ROLLBACK` before anything else.
- Such a client runs in the zone of the server and not in UTC. So a migration takes the present moment from `UTC_TIMESTAMP()`, never from `NOW()`, and its `INSERT` names a column with `DEFAULT current_timestamp()` as well.
- An `UPDATE` also sets a column with `ON UPDATE current_timestamp()`. Name that column in the `SET`, with the value that it is to have, such as `updated_at = updated_at`.

## Rules

- InnoDB and `utf8mb4`, with `utf8mb4_unicode_ci` for text.
- Machine values compare byte by byte, apart from trailing spaces: Hex hashes, tokens and UUIDs are `CHARACTER SET ascii COLLATE ascii_bin`, like `jobrun_jobs.worker_token_hash`, and `ascii_bin` is a PAD SPACE collation, so `'abc '` equals `'abc'` in a comparison. JSON is `longtext` with `utf8mb4_bin` and a `json_valid()` check, like `jobrun_jobs.payload_json`.
- A status or other code is preferably text: `varchar` in `ascii_bin`, with a check constraint that compares the bytes with the cases of a string-backed enum, `CHECK (CAST(level AS BINARY) IN ('info', 'warning'))`, like `demoprov_notices.level` and `NoticeLevel`. The stored value then means the same in SQL, dumps and logs as in code. Without the `CAST`, a value with a trailing space passes the check; a MariaDB dump writes the expression as `cast(level as char charset binary)`, which MySQL reads too. A numeric code is allowed, as `tinyint unsigned` with a check constraint and an int-backed enum, for example for a flag that never gets a third state or to match an existing schema. Either way, a code is compared with named cases, never with a range such as `status > 0`.
- snake_case names. Every table carries the package prefix, so it never collides with the app or another package; this package uses `demoprov_`.
- `bigint unsigned` surrogate ids when a surrogate key fits; natural keys are allowed.
- Name every index, unique key, foreign key and check constraint explicitly, with its kind and table first: `ix_demoprov_notices_window`, `chk_demoprov_notices_level`, `uq_jobrun_jobs_job_uuid`, `fk_auth_audit_identity`.
- No foreign keys to tables of the app or of another package unless that package is a requirement and documents the table as stable.
- The type and the name of a column say which kind of time it holds. A `datetime` is a moment in UTC, such as `created_at`, also when a person types it, such as `starts_at` of a notice. A `datetime` whose name ends in `_local`, such as `start_local` of a concert, is a local time as it was typed, which nothing converts: The concert begins at 19:00 whatever the rules for daylight saving time become. A `date` is a day. [ADR 0007](https://github.com/citomni/docs/blob/main/decisions/0007-moments-in-utc.md) has the reasons, and why no column is a `timestamp`.
- A table whose rows are entities or events carries `created_at datetime NOT NULL DEFAULT current_timestamp()`, also when no code reads it yet, because the moment a row was created cannot be recovered later.
- Design only the requested schema. Constraints, foreign keys, unique keys, indexes, other timestamps and lifecycle fields only when the requirements justify them. No invented tables, columns, audit fields, soft deletion or denormalization.
- Existing schemas are compatibility context, not templates to copy. Match their conventions where compatibility matters.
- No seed data unless the task asks for it.
- When a material domain rule or relationship is unclear, stop and ask instead of guessing.

## Example

[`citomni_demo-provider.sql`](citomni_demo-provider.sql): the `demoprov_notices` table of the site notices feature. One check constraint limits `level` to exactly the cases of `NoticeLevel`, another keeps `ends_at` from lying before `starts_at`. `ended_at` records that someone ended a notice, and when. It is a column of its own so that the scheduled times stay as they were, and so that an ending is final: Whether a time has passed depends on the clock that a statement reads, but whether a column is null does not. The index on `ended_at`, `ends_at` and `starts_at` serves the queries of `NoticeRepository`, which all filter on notices that have not ended. `created_at` records when a notice was scheduled.

[`migrations/20261020_01_notices_level_check.sql`](migrations/20261020_01_notices_level_check.sql) brings a database from release v1.0.0.1 to the byte comparison of the level check. [`migrations/20261231_01_notices_ended_at.sql`](migrations/20261231_01_notices_ended_at.sql) adds a column that the code needs, so it runs before the code, and its comment says what the stored rows lack and how to go back. [`migrations/20270102_01_notices_in_utc.sql`](migrations/20270102_01_notices_in_utc.sql) changes rows and puts itself on record: It gives the times of the stored notices in UTC, and its comment says for which timezone. [`tests/migrations/`](../tests/migrations/README.md) runs it on notices from before it.
