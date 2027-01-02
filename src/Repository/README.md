# Repository

A Repository is the persistence boundary. It owns the SQL and datastore IO for one focused persistence area, and nothing else.

## Contract

- `class NoticeRepository extends \CitOmni\Kernel\Repository\BaseRepository`. Name: `<Entity>Repository`.
- Constructor contract: `new NoticeRepository(App $app)`, inherited. Callers instantiate it explicitly with `new NoticeRepository($this->app)`.
- Never registered in a service map and never reached through `$this->app->serviceId`.

## Rules

- All SQL goes through `$this->app->db`, the Db service of citomni/infrastructure. Never open a driver connection yourself. The API is in `src/Service/Db.php` of citomni/infrastructure; the usual calls are `fetchValue()`, `fetchRow()`, `fetchAll()`, `exists()`, `insert()`, `insertBatch()`, `update()`, `delete()`, `execute()` and `transaction()`.
- No transport or cross-cutting work: no request, session, cookie, csrf, flash, response or tplEngine, no mail, no translated text (txt), no general logging, no workflow decisions.
- `valueToSql` only when the Repository deliberately accepts form or UI input that must be normalized at the persistence boundary. `valueFromSql` only when it deliberately returns values shaped for edit forms. Neither is business validation or presentation formatting. Their methods for a date with a time of day change the format and never the zone, so they are for a `_local` column.
- Only the package's own tables, with its prefix, as defined in `sql/`. Tables of the app or of another package only through that owner's documented Repository or Service.
- Validate persistence-relevant input early and cheaply.
- Return stable, documented scalars or array shapes (`@return array{id:int,text:string}|null`). Cast raw row values before returning them.
- A `datetime` column holds a moment in UTC. The session of the Db service runs in UTC, as PHP does, so `NOW()` and `DEFAULT current_timestamp()` in SQL and `\date('Y-m-d H:i:s')` in PHP all give the present moment as a column holds it.
- A method that takes a `\DateTimeImmutable` converts it to UTC before it formats it: `$time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')`. `format()` writes an object in its own zone, and one from `LocalTime` has that of the app.
- A `datetime` column whose name ends in `_local` holds a local time as it was typed. The Repository stores and returns it unchanged, and compares it with a local now that the caller passes as a parameter, from `LocalTime::nowLocal()`. `NOW()` is wrong there, and so is `CURRENT_DATE` for a `date` column, whose now is `LocalTime::today()`.
- A Repository-local transaction is fine for a sequence this Repository owns. A transaction that spans a workflow belongs to the Operation. Db does not nest transactions (`beginTransaction()` throws while one is active), so a method that opens its own transaction cannot run inside an Operation's transaction; say so in its PHPDoc.
- Keep methods small, boring and reviewable.

## Failures

- Let `DbConnectException`, `DbQueryException`, `ValueToSqlException` and `ValueFromSqlException` bubble. Callers rely on their type, code, previous exception and classifiers such as `DbQueryException::isDuplicateEntry()` and `isDeadlock()`.
- `\InvalidArgumentException` for invalid method input.
- A custom exception only when the public contract needs a persistence-specific failure that differs from the lower-layer one. Translate only then, and keep the original as previous.

## Changing an existing Repository

- Keep public method names, signatures, return shapes and exception behavior unless the task changes them.
- Change only what the task needs, and align what you change as [New code and existing code](../README.md#new-code-and-existing-code) says.

## Example

[`NoticeRepository.php`](NoticeRepository.php):

- `insert()` checks the text against the column size before it inserts, and converts the `\DateTimeImmutable` times to UTC.
- `listActive()` and `listNotEnded()` compare with `NOW()` in SQL, so "current" means the same in every caller. Both order with `id` as tie-breaker and take a limit. `listNotEnded()` adds the computed `current` flag.
- `expire()` is a guarded state change: the UPDATE only matches a notice that has not ended and sets `ended_at`, so at most one call reports that it ended the notice, also under concurrency. The guard tests that `ended_at` is null and does not compare it with `NOW()`: a statement that waited for the row still has the `NOW()` from before it waited, which can lie before the `ended_at` that it finds. The scheduled times stay as they are.
- The level reaches SQL as a parameter from `NoticeLevel`, never as a literal.

Tests: [`tests/notices/database.php`](../../tests/notices/database.php), against the real schema through the real Db service.
