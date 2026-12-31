# sql/

Database schema files of the package for MySQL and MariaDB. The package's Repositories own every query that runs against these tables; this folder holds only the definitions. The app imports them into its own database, next to its own tables and those of other packages.

## Layout

- `sql/<package>.sql`: the complete schema, executable on an empty database and named after the package: the vendor, an underscore and the package name, like `citomni_demo-provider.sql`. A fresh install imports only this file.
- `sql/migrations/YYYYMMDD_NN_<name>.sql`: one migration per change to the schema of an existing database, applied in name order by the apps that have the package's tables.

## Changing a schema

- SQL for an existing database is always a migration file, also before the first release, because the development database and the apps that use the package have the tables already. The migration, the complete schema file with the same change and the code that needs it are one commit and one patch. SQL is never delivered beside the patch, as a loose file or as text. Only the first version of a schema has no migration.
- The complete schema file is a dump of the development database. Write a change to it in the form of the dump, so that the next dump gives the same text.
- The comment at the top of a migration says which databases need it, what it requires of the stored rows, which values it changes or loses, and how it relates to the deployment of the code: before it, after it or in any order, and with requests and workers paused when that is needed.
- Never edit a committed migration, because a database may have run it; a mistake gets a migration of its own. The file stays as long as a database may lack it.

## Rules

- InnoDB and `utf8mb4`, with `utf8mb4_unicode_ci` for text.
- Machine values compare byte by byte, apart from trailing spaces: Hex hashes, tokens and UUIDs are `CHARACTER SET ascii COLLATE ascii_bin`, like `jobrun_jobs.worker_token_hash`, and `ascii_bin` is a PAD SPACE collation, so `'abc '` equals `'abc'` in a comparison. JSON is `longtext` with `utf8mb4_bin` and a `json_valid()` check, like `jobrun_jobs.payload_json`.
- A status or other code is preferably text: `varchar` in `ascii_bin`, with a check constraint that compares the bytes with the cases of a string-backed enum, `CHECK (CAST(level AS BINARY) IN ('info', 'warning'))`, like `demoprov_notices.level` and `NoticeLevel`. The stored value then means the same in SQL, dumps and logs as in code. Without the `CAST`, a value with a trailing space passes the check; a MariaDB dump writes the expression as `cast(level as char charset binary)`, which MySQL reads too. A numeric code is allowed, as `tinyint unsigned` with a check constraint and an int-backed enum, for example for a flag that never gets a third state or to match an existing schema. Either way, a code is compared with named cases, never with a range such as `status > 0`.
- snake_case names. Every table carries the package prefix, so it never collides with the app or another package; this package uses `demoprov_`.
- `bigint unsigned` surrogate ids when a surrogate key fits; natural keys are allowed.
- Name every index, unique key, foreign key and check constraint explicitly, with its kind and table first: `ix_demoprov_notices_window`, `chk_demoprov_notices_level`, `uq_jobrun_jobs_job_uuid`, `fk_auth_audit_identity`.
- No foreign keys to tables of the app or of another package unless that package is a requirement and documents the table as stable.
- A table whose rows are entities or events carries `created_at datetime NOT NULL DEFAULT current_timestamp()`, also when no code reads it yet, because the moment a row was created cannot be recovered later.
- Design only the requested schema. Constraints, foreign keys, unique keys, indexes, other timestamps and lifecycle fields only when the requirements justify them. No invented tables, columns, audit fields, soft deletion or denormalization.
- Existing schemas are compatibility context, not templates to copy. Match their conventions where compatibility matters.
- No seed data unless the task asks for it.
- When a material domain rule or relationship is unclear, stop and ask instead of guessing.

## Example

[`citomni_demo-provider.sql`](citomni_demo-provider.sql): the `demoprov_notices` table of the site notices feature. One check constraint limits `level` to exactly the cases of `NoticeLevel`, another keeps `ends_at` from lying before `starts_at`. `ended_at` records that someone ended a notice, and when. It is a column of its own because the scheduled times cannot tell: Whether a local time has passed depends on the clock and the UTC offset of the session, but whether a column is null does not. The index on `ended_at`, `ends_at` and `starts_at` serves the queries of `NoticeRepository`, which all filter on notices that have not ended. `created_at` records when a notice was scheduled.

[`migrations/20261020_01_notices_level_check.sql`](migrations/20261020_01_notices_level_check.sql) brings a database from release v1.0.0.1 to the byte comparison of the level check. [`migrations/20261231_01_notices_ended_at.sql`](migrations/20261231_01_notices_ended_at.sql) adds a column that the code needs, so it runs before the code, and its comment says what the stored rows lack and how to go back.
