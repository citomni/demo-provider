# CitOmni Demo Provider

Reference implementation of a CitOmni provider package, and the guide tree with the binding rules for the files of such a package.

`citomni/demo-provider` serves two purposes. As a guide tree, it says how each kind of file in a provider package is written. As a package, it implements one feature, site notices, through every layer that the feature needs, so that a rule can be read next to tested code that follows it.

A developer or an AI assistant who writes a provider package starts at [The guide tree](#the-guide-tree). A developer who wants site notices in an app starts at [What this package is](#what-this-package-is) and needs none of the guides.

---

## The guide tree

Every folder that holds a kind of file has a `README.md` with the rules for that kind of file in a provider package. The tree mirrors a provider package, so the path of the file you are about to write is also the path of its guide. The code under `src/` is written the way production code is written, and is meant to be copied. Where the site notices feature has no file of a kind, the guide shows a pattern with placeholder names.

A new package starts from [citomni/provider-skeleton](https://github.com/citomni/provider-skeleton) and follows the guides here. Code that only one app needs stays in that app and follows the guide tree in [citomni/demo-app](https://github.com/citomni/demo-app), which also installs this package and shows the side of the host app.

### Guides

| Writing | Read |
|---|---|
| Any PHP file in `src/` | [`src/README.md`](src/README.md), then the guide of its folder |
| Registry | [`src/Boot/`](src/Boot/README.md) |
| Controller | [`src/Controller/`](src/Controller/README.md), with admin and member variants |
| CLI command | [`src/Command/`](src/Command/README.md), with a test command variant |
| Operation | [`src/Operation/`](src/Operation/README.md) |
| Repository | [`src/Repository/`](src/Repository/README.md) |
| Service | [`src/Service/`](src/Service/README.md) |
| Support, Policy, State | [`src/Support/`](src/Support/README.md), [`src/Policy/`](src/Policy/README.md), [`src/State/`](src/State/README.md) |
| Util, Enum, Exception | [`src/Util/`](src/Util/README.md), [`src/Enum/`](src/Enum/README.md), [`src/Exception/`](src/Exception/README.md) |
| Constant, Contract | [`src/Constant/`](src/Constant/README.md), [`src/Contract/`](src/Contract/README.md) |
| Job handler | [`src/JobRunner/`](src/JobRunner/README.md), with token/push and trusted/pull jobs |
| Findability provider | [`src/Findability/`](src/Findability/README.md) |
| Template | [`templates/`](templates/README.md) |
| Language file | [`language/`](language/README.md) |
| Database schema | [`sql/`](sql/README.md) |
| Test suite | [`tests/`](tests/README.md) |
| `composer.json` | [Package metadata](#package-metadata) below |
| `README.md` in the root | [`README.md.guide.md`](README.md.guide.md) |

### Looking up a guide

1. Take the path of the file you will write, relative to the package root.
2. Read the `README.md` of every folder from the top folder down to the file's folder. For `src/Service/Mailer.php` that is `src/README.md` and `src/Service/README.md`. A folder without a README adds no rules.
3. Variants are separate files, linked from the folder README.
4. When a guide links example files of this package, read them too. They are the pattern for a new file of that kind.
5. Two files in the root have a guide: `composer.json` and `README.md`, as the table says. This README is no guide for the files below it.

### Precedence

- The guides are binding for all code you write or change, also in an existing file. [New code and existing code](src/README.md#new-code-and-existing-code) says how much of an existing file a change aligns.
- When a guide and the framework source disagree, the source shows what happens today. Report the conflict so one of them gets fixed.

### For AI assistants

Give the assistant read access to this repository and add this to its instructions:

```text
Before writing or changing a file in a CitOmni provider package, read the README.md guides for its path in citomni/demo-provider, from the top folder down to the file's folder, in one batch (for src/Service/Mailer.php: src/README.md and src/Service/README.md). The Registry: src/Boot/README.md. composer.json: the Package metadata section of README.md. The README.md in the root: README.md.guide.md. A missing README adds no rules. When a guide links example files, read them too. The guides are binding for all code you write or change, also in an existing file. Never assume an existing contract, such as an API, a service, a cfg key, a route, a table or the template syntax: read it from its source, and stop and ask when it cannot be read. Never continue a style that deviates from the guides because the file already has it: align the whole method, constant or block that you change, and the rest of the file too, unless that would drown the change. Before delivery, check every changed file against its guides again, and say what still deviates. Report a conflict between a guide and the source instead of silently picking one. Code in an app follows citomni/demo-app instead.
```

### Package metadata

- `"type": "library"`, `"license"` matching `LICENSE`, and PSR-4 autoloading of the package namespace from `src/` and of its tests from `tests/` (`autoload-dev`).
- `require` holds PHP, the extensions and the packages that the code needs in every mode, directly or through another required package. A runtime package that only one mode needs, such as citomni/http or citomni/cli, goes in `suggest`, with its minimum version in `conflict`, so an app without that mode does not have to install it.
- Constraints with a caret on the lowest release that has what the code uses.
- `scripts.test` runs `tests/run.php`. The branch alias of `main` names the next release line.
- No `composer.lock`: the app that installs the package locks its dependencies.
- Tests and repository metadata are `export-ignore` in `.gitattributes`, so they stay out of the installed package.

---

## What this package is

A **site notice** is a short message to every visitor of an app, such as an announcement of planned maintenance. It consists of a plain text of 1 to 500 characters, a level, which is `info` or `warning`, a start, and optionally an end. At any moment, a notice is in exactly one of three states:

- **Upcoming:** before its start.
- **Current:** from its start up to, but not including, its end. Without an end, it stays current until someone ends it.
- **Ended:** from its end on.

To **schedule** a notice is to store it, provided that none of the [scheduling rules](#scheduling-rules) refuses it. To **end** a notice is to set its end to the present moment. An upcoming notice that is ended gets that moment as its start too, so it is never shown.

The state is not stored. Every read derives it from the start, the end and the clock of the database, so a notice appears and disappears without a scheduled job.

Notices are scheduled and ended from the command line or from a management page. Both schedule through the same Operation, so they refuse the same notices for the same reasons.

---

## What this package provides

| Contribution | Name | Purpose |
|---|---|---|
| Service, HTTP and CLI | `notices` | The current notices, for PHP code |
| Operation | `ScheduleNotice` | Scheduling, for PHP code |
| Template variable | `$site_notices` | The current notices, for templates |
| Template layer | `citomni/demo-provider` | `partials/notices.html` for the layout of the app, `partials/manage_notices.html` for a management page of its own, and the page and layout in `public/` |
| Route | `GET /notices.json` | The current notices, for scripts |
| Routes | `GET /notices/manage.html`, `POST /notices/schedule`, `POST /notice/{id}/expire` | The management page and its two forms, off by default |
| Commands | `notice:schedule`, `notice:expire`, `notice:list` | Scheduling, ending and listing from the command line |
| Cfg root | `demo_provider` | Two limits, and the switch of the management page |
| Texts | `notices`, in English and Danish | The texts of the templates and the form messages |
| Table | `demoprov_notices` | The notices |

[`src/Boot/Registry.php`](src/Boot/Registry.php) declares the service, the template variable, the template layer, the routes, the commands and the cfg. Each of these is a default, which the app can override in its own config files.

---

## What this package owns

- **The state of a notice**, and the order in which notices are listed. `NoticeRepository` holds both in SQL, and every part of the package reads through it.
- **Whether a notice may be scheduled.** `SchedulingPolicy` holds the rules and the codes of the reasons.
- **The levels.** `NoticeLevel` names them, and a check constraint in the schema admits no other value.
- **Ending a notice.** One guarded `UPDATE` changes a notice only while the clock of the database says that it has not ended. A call for a notice that has ended changes nothing, and reports that.
- **The table `demoprov_notices`**, with its schema and its migrations.

---

## What this package does not own

- **Access to the management page.** The page has no login. The app decides who can reach it; see [Security](#security).
- **Where notices stand on a page, and how they look.** The layout of the app includes the partial, and its stylesheet styles the classes. Only the management page has a layout and styles of its own, until the app replaces them.
- **The database connection, secrets and the lookup of texts.** They belong to citomni/infrastructure.
- **Routing, rendering, CSRF tokens and flash messages.** They belong to citomni/http, and the dispatch of commands to citomni/cli.
- **Running the SQL files.** The package creates no table. The app, or its deployment, imports the schema and applies the migrations.

---

## Relationship to other CitOmni packages

The package requires citomni/infrastructure, whose `db` service stores the notices and whose `txt` service reads the texts. It suggests citomni/http and citomni/cli, because each of them serves one mode, and an app may have only one:

| The app has | Available |
|---|---|
| citomni/http and citomni/cli | Everything |
| citomni/http only | Everything but the commands |
| citomni/cli only | The commands, the service and the Operation; no routes, templates or template variable |

`conflict` in `composer.json` names the releases of both that are too old, so Composer refuses them.

---

## Requirements

- PHP, `ext-mbstring` and `citomni/infrastructure`, in the versions that `composer.json` requires
- `citomni/http`, `citomni/cli`, or both, for the modes in which the app uses notices
- MySQL 8.0.16+ or MariaDB 10.6+. Older releases of MySQL parse the check constraints of the schema and ignore them.

---

## Installation

1. Install the package, and create the files that citomni/infrastructure needs in the app and the app lacks, such as those for its secrets:

   ```bash
   composer require citomni/demo-provider
   composer citomni:sync
   ```

2. Enable two Registries in `config/providers.php`, because Composer installs packages and registers no provider, not even that of a required package:

   ```php
   \CitOmni\Infrastructure\Boot\Registry::class,
   \CitOmni\DemoProvider\Boot\Registry::class,
   ```

3. Give the app a database: cfg `db` names the host, the database and the user, and the secret `db.password` holds the password. [Database service](https://github.com/citomni/infrastructure#database-service) and [Application secrets](https://github.com/citomni/infrastructure#application-secrets) in citomni/infrastructure describe both. On its table, the package needs the privileges `SELECT`, `INSERT` and `UPDATE`.

4. Import the schema into that database, which is named `citomni` here:

   ```bash
   mysql -u root -p citomni < vendor/citomni/demo-provider/sql/citomni_demo-provider.sql
   ```

   A database that has the table already takes the migrations that it lacks from `vendor/citomni/demo-provider/sql/migrations/` instead, in name order.

[citomni/demo-app](https://github.com/citomni/demo-app) has every step in place.

---

## Quick start

Schedule a notice that starts at once, and list the notices that have not ended:

```bash
php bin/citomni notice:schedule "Planned maintenance tonight 22-23." --level=warning
php bin/citomni notice:list
```

```text
Notice 1 scheduled.
    1  current   warning  2026-12-30 21:07:30 -> until ended          Planned maintenance tonight 22-23.
```

Include the notices in a layout of the app, and every page with that layout shows the notice:

```html
{% include "partials/notices.html@citomni/demo-provider" %}
```

End the notice by its id:

```bash
php bin/citomni notice:expire 1
```

An app without citomni/cli uses the [management page](#the-management-page) instead of the commands.

---

## Notices on the pages

`partials/notices.html` renders `$site_notices` as one `section` with a paragraph per notice, newest start first, and renders nothing when there is no current notice. The app styles these classes:

| Class | Element |
|---|---|
| `demoprov-notices` | The section |
| `demoprov-notice` | Each notice |
| `demoprov-notice-info`, `demoprov-notice-warning` | Each notice, by its level |

At most `demo_provider.notices.max_visible` notices are shown; the rest stay current and move up when one ends.

The entry `view.vars.site_notices` decides which pages get the variable. By default, `include` is `['*']`, which covers every page. An app that wants notices on some pages sets its own list, which replaces the default because lists do not merge:

```php
'view' => [
	'vars' => [
		'site_notices' => [
			'include' => ['/', '/shop/*'],
		],
	],
],
```

An empty `include` covers every page, not none. To turn the variable off, set `exclude` to `['*']`. [Path-scoped view variables](https://github.com/citomni/http#path-scoped-view-variables) in citomni/http has the patterns.

---

## Scheduling and ending notices

### Scheduling rules

A notice is refused when at least one of these rules applies. The refusal lists every rule that applies, in this order, and nothing is stored:

| Code | Applies when |
|---|---|
| `text_empty` | The text is empty after `\trim()` |
| `text_too_long` | The text has more than 500 characters after `\trim()` |
| `starts_too_late` | The start lies more than `demo_provider.notices.max_lead_days` days ahead |
| `ends_not_after_start` | The end is not after the start |
| `ends_in_past` | The end is not after the present moment |

A start in the past is no error: The notice is current at once. The text is stored as `\trim()` returns it, and otherwise as it was typed.

### Commands

`--starts` and `--ends` take a local time in the time zone of cfg `locale.timezone`: `YYYY-MM-DD HH:MM` or `YYYY-MM-DD HH:MM:SS`, with a space or a `T` between the date and the time. Everything else is a usage error, including an offset such as `Z`, an impossible date, and a time that the change to daylight saving time skips. Without `--starts`, a notice starts at once; without `--ends`, it has no end. `--dry-run` applies the rules and stores nothing. `--help` after a command lists its options.

| Command | Exit code 0 | Exit code 1 | Exit code 2 |
|---|---|---|---|
| `notice:schedule <text>` | The notice is scheduled, or would be with `--dry-run` | A rule refuses the notice | Invalid usage |
| `notice:expire <id>` | This run ended the notice | The notice does not exist or has already ended | Invalid usage |
| `notice:list` | The list is printed, also when it is empty | - | Invalid usage |

An uncaught exception, such as that of a failed database connection, ends a command with exit code 1 as well. `notice:schedule` and `notice:list` take `--json`, which separates the two: A refusal writes one JSON document to stdout, and an exception writes none.

### The management page

`/notices/manage.html` lists the current and upcoming notices, and schedules and ends them. The page and its two form routes answer 404 until the app sets `management_enabled` to `true`. Read [Security](#security) first. For a local development machine, the setting belongs in `config/citomni_http_cfg.dev.php`:

```php
'demo_provider' => [
	'notices' => [
		'management_enabled' => true,
	],
],
```

To show the page in the layout of the app, give the route a template of the app in `config/citomni_http_routes.php`, and include `partials/manage_notices.html@citomni/demo-provider` in that template. The comment at the top of the partial names the classes to style. The entry merges into the route of the package, so the Controller stays:

```php
'/notices/manage.html' => [
	'template_file'  => 'public/notices.html',
	'template_layer' => 'app',
],
```

---

## Public API

### Reading the current notices

```php
$notices = $this->app->notices->active();
```

The result is a list with the newest start first, of at most `max_visible` rows:

```php
[
	[
		'id'        => 1,
		'level'     => 'warning',
		'text'      => 'Planned maintenance tonight 22-23.',
		'starts_at' => '2026-12-30 21:07:30',
		'ends_at'   => null,
	],
]
```

`GET /notices.json` answers with the same rows as `{"ok":true,"result":[...]}`. Every call reads the database, so a change shows in the next call.

### Scheduling a notice

```php
use CitOmni\DemoProvider\Enum\NoticeLevel;
use CitOmni\DemoProvider\Operation\ScheduleNotice;

$result = (new ScheduleNotice($this->app))->execute(
	'Planned maintenance tonight 22-23.',
	NoticeLevel::Warning,
	new \DateTimeImmutable('+1 day'),
	new \DateTimeImmutable('+1 day +3 hours')
);
```

A refusal is a result and not an exception:

```php
['status' => 'scheduled', 'notice_id' => 8, 'reasons' => []]
['status' => 'refused', 'notice_id' => null, 'reasons' => ['text_empty']]
```

`preflight()` takes the same arguments and reports what `execute()` would do. It reserves nothing: `execute()` reads the clock again, and can refuse what `preflight()` allowed a moment earlier.

---

## Two clocks

The scheduling rules use the clock of PHP, and the state of a notice the clock of the database. When the two run on different machines, a notice that starts at once becomes current when the clock of the database reaches its start.

Times are stored as local times without an offset, in the time zone of cfg `locale.timezone`. They compare correctly with the clock of the database only when the database session uses the same zone. By default, citomni/infrastructure gives the session the UTC offset that this zone has when the connection opens; [Limitations](#limitations) says what follows from that. An app that sets cfg `db.timezone` must set it to the zone of `locale.timezone`; otherwise every scheduled notice starts and ends too early or too late, by the difference between the two zones.

---

## Configuration

The baseline in [`src/Boot/Registry.php`](src/Boot/Registry.php) has the meaning, unit and default of each key under `demo_provider`. The app overrides a key in its cfg files:

```php
'demo_provider' => [
	'notices' => [
		'max_visible' => 2,
	],
],
```

`max_visible` limits what visitors see and not what can be scheduled. With `max_lead_days` at `0`, no notice can be scheduled ahead of its start. A value of the wrong type or below its minimum throws `NoticeConfigException`; see [Errors and exceptions](#errors-and-exceptions). `management_enabled` counts as off for every value but `true`.

---

## Errors and exceptions

| Failure | How it shows |
|---|---|
| A scheduling rule refuses a notice | A result with the status `refused`, never an exception |
| `max_visible` is no integer of at least 1, or `max_lead_days` none of at least 0 | `NoticeConfigException`, a `\RuntimeException` that names the cfg path, the requirement and the value |
| The database cannot be reached, or refuses a statement | The exception of the `db` service, unchanged |

The package catches none of these exceptions, so they reach the error handler of the app. Each write is one SQL statement, so a failure leaves a notice either changed as a whole or not at all.

A template variable is computed for every page that its entry covers, also when the template of the page does not include the partial. With the default `include`, a database that cannot be reached, or an invalid `max_visible`, therefore makes every page that TemplateEngine renders answer 500. The package does not fall back to an empty list, because an empty list would say that there is nothing to announce. An app with pages that must survive a failure of the database leaves those pages out of `include`, or names them in `exclude`.

---

## Security

- **The management page authorizes nobody.** It has no login and checks no role. Whoever can reach it can publish a text to every visitor. Enable it only where every client that reaches the app may do that, such as on a local development machine. The CSRF tokens of its forms stop another site from posting through the browser of a user; they do not identify the user.
- **The text of a notice is escaped where it is rendered, and not before.** The templates of the package escape it. The service and `/notices.json` deliver it unescaped, so a template of the app escapes it, and a script inserts it as text, such as with `textContent`, and never as HTML.
- **`/notices.json` is public.** It answers every client with the current notices, also those that no page shows because `include` is narrower. Upcoming notices are never in it. An app that has no use for the route removes it with `'/notices.json' => null` in `config/citomni_http_routes.php`.

---

## Performance

Every page that `view.vars.site_notices` covers costs one `SELECT`, and a database connection when the page has not opened one already. An app lowers the cost by covering fewer pages.

The index `ix_demoprov_notices_window` starts with the end of a notice. A query that uses it reads one entry per notice that has not ended, and passes over the ended ones, which add only to the depth of the index. Whether the query uses it is the choice of the optimizer, which depends on the size of the table and on the distribution of its values. Measured on MariaDB 10.11.14, after `ANALYZE TABLE`:

| Ended notices | Current notices | Read through | Entries or rows read |
|---:|---:|---|---:|
| 1,000 | 20 | The index | 20 |
| 1,000,000 | 20 | The index | 20 |
| 200,000 | 2,000 | The index | 2,000 |
| 0 | 2,000 | The whole table | 2,001 |

The last column is `Handler_read_next` for the index and `Handler_read_rnd_next` for the whole table.

---

## Limitations

- **A scheduled notice cannot be changed.** End it and schedule another.
- **Ended notices are kept.** The package deletes none, so the table grows by one row per scheduled notice.
- **Every visitor sees the same notices.** `include` selects the pages that show notices, not the notices that a page shows.
- **A text is plain and in one language.** It holds no links or markup, and the language of the app does not change it.
- **Nothing records who scheduled or ended a notice.**
- **The hour that repeats when daylight saving time ends is ambiguous.** A stored time in it denotes two moments, and takes effect at both. A notice that is ended at 02:45 in the first pass of that hour is current again from 02:00 to 02:45 in the second.
- **A connection keeps the UTC offset that it opened with.** A process that keeps its connection across a change of daylight saving time, such as a CLI command that runs for days, judges notices by the earlier offset until it connects again. This holds while cfg `db.timezone` is unset. A session with a named zone there, such as `Europe/Copenhagen`, follows the change, but the database server must have its time zone tables loaded, or the connection fails.

---

## Troubleshooting

| Symptom | Cause and remedy |
|---|---|
| `Unknown app component: app->db` | The Registry of citomni/infrastructure is missing in `config/providers.php`. |
| `notice:schedule` succeeds, but `notice:list` shows the notice as `upcoming`, and no page shows it | cfg `db.timezone` differs from `locale.timezone`; see [Two clocks](#two-clocks). |
| `notice:list` shows a notice as `current`, but a page does not show it | The layout lacks the partial, `view.vars.site_notices` does not cover the page, or at least `max_visible` notices with a later start are current. |
| A change in `config/` or an update of the package has no effect | The app runs on compiled caches. Run `php bin/citomni cache:warm` again; [Cache](src/Boot/README.md#cache) has the reason. |

---

## Testing

```bash
php tests/run.php
```

The suites run in the root of the package, which has no `vendor/`. They load the other packages, citomni/kernel and citomni/testing included, from the directory in the environment variable `CITOMNI_TEST_VENDOR`, such as the `vendor/` of an app. The database suite also needs a local MySQL or MariaDB server with the user `citomni_test`, and the password of that user in `CITOMNI_TEST_PASSWORD`. It creates and drops a database of its own. [`tests/README.md`](tests/README.md) has the details, and says what is skipped and what fails when something is missing.

In an app that installs the package from a source checkout, `php tests/run.php citomni/demo-provider` runs the same suites with the packages of the app, and sets `CITOMNI_TEST_VENDOR` itself.

To try a change in an app before it is released, add the working copy to the app as a Composer path repository, such as `"repositories": [{"type": "path", "url": "../demo-provider"}]`, and require its branch:

```bash
composer require "citomni/demo-provider:dev-main"
```

---

## Internal structure

The feature runs through every layer that it needs, so it is also the worked example of the guide tree:

| Part | Files |
|---|---|
| Boot | `src/Boot/Registry.php`: the service, the cfg baseline, the template layer, the `$site_notices` template variable, the routes and the commands |
| HTTP | `src/Controller/NoticeController.php` (`/notices.json`) and `src/Controller/NoticeManagementController.php` (the management page and its two forms) |
| CLI | `src/Command/ScheduleNoticeCommand.php`, `ExpireNoticeCommand.php` and `ListNoticesCommand.php` |
| Read API | `src/Service/Notices.php`, the `notices` service |
| Workflow | `src/Operation/ScheduleNotice.php`, `src/Policy/SchedulingPolicy.php` |
| Persistence | `src/Repository/NoticeRepository.php`, `sql/citomni_demo-provider.sql` |
| Values and helpers | `src/Enum/NoticeLevel.php`, `src/Support/LocalTime.php`, `src/Exception/NoticeConfigException.php` |
| Presentation | `templates/partials/` for host layouts, `templates/public/` for the package's own page, `language/da/notices.php`, `language/en/notices.php` |
| Tests | `tests/notices/`, `tests/notice-management/` |

`ScheduleNotice` asks `SchedulingPolicy` for the reasons to refuse and stores the notice through `NoticeRepository`. The command and the management page call it and turn its result into output of their own: a line of text or JSON with an exit code, or a flash message and field errors with a redirect. Ending a notice is one guarded update without a decision before it, so both adapters call `NoticeRepository::expire()` directly, and no Operation stands in between.

---

## Coding & Documentation Conventions

The package follows the [CitOmni Coding & Documentation Conventions](https://github.com/citomni/docs/blob/main/contribute/CONVENTIONS.md) and [its own guide tree](#the-guide-tree), which would otherwise have some explaining to do.

---

## License

**CitOmni Demo Provider** is open source under the **MIT License**. See [LICENSE](LICENSE) and [NOTICE](NOTICE).

---

## Trademarks

"CitOmni" and the CitOmni logo are trademarks of **Lars Grove Mortensen**. [TRADEMARKS.md](TRADEMARKS.md) names the policy for their use.

---

## Author

Developed by Lars Grove Mortensen. Copyright (c) 2026-present Lars Grove Mortensen.

---

CitOmni - low overhead, high performance, ready for anything.
