<?php
declare(strict_types=1);
/*
 * This file is part of the CitOmni framework.
 * Low overhead, high performance, ready for anything.
 *
 * For more information, visit https://github.com/citomni
 *
 * Copyright (c) 2012-present Lars Grove Mortensen
 * SPDX-License-Identifier: MIT
 *
 * For full copyright, trademark, and license information,
 * please see the LICENSE file distributed with this source code.
 */

namespace CitOmni\DemoProvider\Tests;

use CitOmni\DemoProvider\Boot\Registry;
use CitOmni\DemoProvider\Enum\NoticeLevel;
use CitOmni\DemoProvider\Operation\ScheduleNotice;
use CitOmni\DemoProvider\Repository\NoticeRepository;
use CitOmni\Infrastructure\Boot\Registry as InfrastructureRegistry;
use CitOmni\Kernel\App;
use CitOmni\Testing\TempDir;
use CitOmni\Testing\TestApp;
use CitOmni\Testing\TestDatabase;

/*
 * Database suite for site notices against a real MySQL/MariaDB server: the SQL of
 * NoticeRepository on the schema in sql/citomni_demo-provider.sql, the notices
 * service, and ScheduleNotice end to end, through the real Db service of
 * citomni/infrastructure.
 *
 * The run creates one database, citomni_test_demo_provider_notices_{random}, imports
 * sql/citomni_demo-provider.sql into it and drops only that database. Every case starts
 * from an empty demoprov_notices table.
 *
 * Usage:
 *   php tests/notices/database.php
 *
 * Notes:
 * - Needs citomni/http, citomni/infrastructure and citomni/kernel in CITOMNI_TEST_VENDOR, and is
 *   skipped without them. Without citomni/testing there, it fails.
 * - Needs the test database server and its user citomni_test, which the README of citomni/testing
 *   describes.
 * - Sets PHP's timezone to the cfg timezone, as an app does at boot. It assumes that the Db
 *   service derives the session time zone from it, so NOW() in SQL and the times of the
 *   cases agree.
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\mysqli_report(\MYSQLI_REPORT_ERROR | \MYSQLI_REPORT_STRICT);

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	// Respects @, as the error handler of an app does.
	if ((\error_reporting() & $errno) === 0) {
		return false;
	}

	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/autoload.php';
require \dirname(__DIR__) . '/Support/cases.php';

skipWithout('citomni/http', 'citomni/infrastructure', 'citomni/kernel');
failWithout('citomni/testing');


/** Timezone of the cases, set as PHP's timezone and as cfg locale.timezone. */
const ZONE = 'Europe/Copenhagen';

/** Notices on a page in the cases' cfg. */
const MAX_VISIBLE = 2;

\date_default_timezone_set(ZONE);


// -- 1. The app --------------------------------------------------

$database = TestDatabase::create('demo_provider_notices');
$database->import((string)\file_get_contents(\dirname(__DIR__, 2) . '/sql/citomni_demo-provider.sql'));
$db = $database->connection;

$testApp = new TestApp(TempDir::create('demo_provider_notices') . '/app', [InfrastructureRegistry::class, Registry::class], [
	'locale'        => ['timezone' => ZONE],
	'demo_provider' => ['notices' => ['max_visible' => MAX_VISIBLE]],
], database: $database);


// -- 2. Helpers --------------------------------------------------

/**
 * Empty demoprov_notices and restart its ids at 1.
 *
 * @param  \mysqli  $db  Connection to the test database.
 * @return void
 */
function emptyTable(\mysqli $db): void {
	$db->query('TRUNCATE TABLE demoprov_notices');
}


/**
 * Create a time relative to now, in PHP's timezone.
 *
 * @param  string  $modifier  Relative time, like '-1 hour'.
 * @return \DateTimeImmutable
 */
function at(string $modifier): \DateTimeImmutable {
	return new \DateTimeImmutable($modifier);
}


/**
 * Insert a notice past the code under test.
 *
 * @param  \mysqli  $db  Connection to the test database.
 * @param  string  $text
 * @param  \DateTimeImmutable  $startsAt
 * @param  \DateTimeImmutable|null  $endsAt  End, or null for no end.
 * @param  string  $level  Not checked, so a case can test the schema with it.
 * @return int  New notice id.
 */
function fixture(\mysqli $db, string $text, \DateTimeImmutable $startsAt, ?\DateTimeImmutable $endsAt, string $level = 'info'): int {
	$db->execute_query(
		'INSERT INTO demoprov_notices (level, text, starts_at, ends_at) VALUES (?, ?, ?, ?)',
		[$level, $text, $startsAt->format('Y-m-d H:i:s'), $endsAt?->format('Y-m-d H:i:s')]
	);

	return (int)$db->insert_id;
}


/**
 * Read one row of demoprov_notices past the code under test.
 *
 * @param  \mysqli  $db  Connection to the test database.
 * @param  int  $id  Notice id.
 * @return array<string,mixed>|null  Row, or null when it does not exist.
 */
function row(\mysqli $db, int $id): ?array {
	return $db->execute_query('SELECT id, level, text, starts_at, ends_at, ended_at FROM demoprov_notices WHERE id = ?', [$id])->fetch_assoc();
}


/**
 * List the texts of the notices, in list order.
 *
 * @param  list<array{text:string}>  $notices
 * @return list<string>
 */
function texts(array $notices): array {
	return \array_column($notices, 'text');
}


/**
 * Stop the clock of an app's database session at a chosen time.
 *
 * NOW() returns that time in every later statement of the session, in the UTC offset of the
 * time, as in a session that the Db service has opened with that offset.
 *
 * @param  App  $app  App whose db service gets the time.
 * @param  string  $time  Local time with its offset, like '2026-10-25 02:45:00 +02:00'.
 * @return void
 */
function setClock(App $app, string $time): void {
	$now = new \DateTimeImmutable($time);

	$app->db->execute('SET SESSION time_zone = ?', [$now->format('P')]);
	$app->db->execute('SET SESSION timestamp = ?', [$now->getTimestamp()]);
}


// -- 3. NoticeRepository -----------------------------------------

test('insert() stores a trimmed notice with local times and returns its id', function () use ($db, $testApp): void {
	emptyTable($db);

	// A start given in UTC is stored as the local time in PHP's timezone.
	$startsAt = new \DateTimeImmutable('2026-12-24 07:00:00', new \DateTimeZone('UTC'));
	$id = (new NoticeRepository($testApp->app()))->insert("  Closed for Christmas.  ", NoticeLevel::Warning, $startsAt, null);
	$row = row($db, $id);

	check($id === 1, 'Unexpected id: ' . $id);
	check($row['text'] === 'Closed for Christmas.', 'Text not trimmed: ' . \var_export($row['text'], true));
	check($row['level'] === 'warning', 'Wrong level: ' . $row['level']);
	check($row['starts_at'] === '2026-12-24 08:00:00', 'Not stored as local time: ' . $row['starts_at']);
	check($row['ends_at'] === null, 'An end was stored');
});

test('insert() stores a text of exactly 500 characters intact', function () use ($db, $testApp): void {
	emptyTable($db);

	$text = \str_repeat('æ', NoticeRepository::TEXT_MAX_LENGTH);
	$id = (new NoticeRepository($testApp->app()))->insert($text, NoticeLevel::Info, at('now'), null);

	check(row($db, $id)['text'] === $text, 'The text was changed or cut');
});

test('listActive() returns only current notices, newest start first, within the limit', function () use ($db, $testApp): void {
	emptyTable($db);

	fixture($db, 'ended', at('-3 hours'), at('-1 hour'));
	fixture($db, 'upcoming', at('+1 hour'), null);
	fixture($db, 'older', at('-2 hours'), at('+1 hour'));
	$openStart = at('-1 hour');
	$openId = fixture($db, 'open-ended', $openStart, null, 'warning');
	$tie = at('-30 minutes');
	fixture($db, 'tie-low-id', $tie, at('+1 hour'));
	fixture($db, 'tie-high-id', $tie, at('+1 hour'));

	$notices = (new NoticeRepository($testApp->app()))->listActive(10);

	check(texts($notices) === ['tie-high-id', 'tie-low-id', 'open-ended', 'older'], 'Got: ' . \implode(', ', texts($notices)));
	check(texts((new NoticeRepository($testApp->app()))->listActive(2)) === ['tie-high-id', 'tie-low-id'], 'The limit was not applied in order');
	check($notices[2] === [
		'id'        => $openId,
		'level'     => 'warning',
		'text'      => 'open-ended',
		'starts_at' => $openStart->format('Y-m-d H:i:s'),
		'ends_at'   => null,
	], 'Wrong row shape or types: ' . \json_encode($notices[2]));
});

test('listNotEnded() returns current and upcoming notices by start, with the current flag', function () use ($db, $testApp): void {
	emptyTable($db);

	fixture($db, 'ended', at('-3 hours'), at('-1 hour'));
	fixture($db, 'later', at('+2 hours'), null);
	fixture($db, 'current', at('-1 hour'), at('+1 hour'));
	fixture($db, 'soon', at('+1 hour'), at('+3 hours'));

	$notices = (new NoticeRepository($testApp->app()))->listNotEnded(10);

	check(texts($notices) === ['current', 'soon', 'later'], 'Got: ' . \implode(', ', texts($notices)));
	check(\array_column($notices, 'current') === [true, false, false], 'Wrong current flags: ' . \json_encode(\array_column($notices, 'current')));
	check(\count((new NoticeRepository($testApp->app()))->listNotEnded(1)) === 1, 'The limit was not applied');
});

test('expire() ends a current notice once', function () use ($db, $testApp): void {
	emptyTable($db);

	$id = fixture($db, 'current', at('-2 hours'), null);
	$notices = new NoticeRepository($testApp->app());

	check($notices->expire($id) === true, 'The first call did not end the notice');
	check(row($db, $id)['ended_at'] !== null, 'ended_at was not set');
	check($notices->listActive(10) === [], 'The ended notice is still current');

	// Move ended_at an hour back, so a second write would change the row. Without
	// the guard, a write in the same second would leave it unchanged and report 0 rows.
	$endedAt = at('-1 hour')->format('Y-m-d H:i:s');
	$db->execute_query('UPDATE demoprov_notices SET ended_at = ? WHERE id = ?', [$endedAt, $id]);

	check($notices->expire($id) === false, 'The second call ended it again');
	check(row($db, $id)['ended_at'] === $endedAt, 'The second call changed ended_at');
	check($notices->expire(999) === false, 'A missing notice was reported as ended');
});

test('expire() leaves a notice whose scheduled end has passed unchanged', function () use ($db, $testApp): void {
	emptyTable($db);

	$id = fixture($db, 'over', at('-2 hours'), at('-1 hour'));

	check((new NoticeRepository($testApp->app()))->expire($id) === false, 'The notice was ended again');
	check(row($db, $id)['ended_at'] === null, 'ended_at was set');
});

test('expire() of an upcoming notice keeps its scheduled times, and it is not shown when they come', function () use ($db, $testApp): void {
	emptyTable($db);

	$id = fixture($db, 'upcoming', new \DateTimeImmutable('2026-06-01 12:00:00'), new \DateTimeImmutable('2026-06-01 14:00:00'));
	$app = $testApp->app();
	$notices = new NoticeRepository($app);

	setClock($app, '2026-06-01 11:00:00 +02:00');
	check($notices->expire($id) === true, 'The upcoming notice was not ended');
	check($notices->listNotEnded(10) === [], 'The ended notice is still upcoming');

	$row = row($db, $id);
	check($row['ended_at'] === '2026-06-01 11:00:00', 'ended_at is not now: ' . \json_encode($row['ended_at']));
	check($row['starts_at'] === '2026-06-01 12:00:00' && $row['ends_at'] === '2026-06-01 14:00:00', 'The scheduled times changed: ' . $row['starts_at'] . ' to ' . $row['ends_at']);

	setClock($app, '2026-06-01 13:00:00 +02:00');
	check($notices->listActive(10) === [], 'The ended notice became current');
	check($notices->expire($id) === false, 'The second call ended it again');
});

test('An ended notice stays ended in the hour that repeats when daylight saving time ends', function () use ($db, $testApp): void {
	emptyTable($db);

	$current = fixture($db, 'current', new \DateTimeImmutable('2026-10-25 01:00:00'), null);
	$upcoming = fixture($db, 'upcoming', new \DateTimeImmutable('2026-10-25 12:00:00'), null);
	$app = $testApp->app();
	$notices = new NoticeRepository($app);

	setClock($app, '2026-10-25 02:45:00 +02:00');
	check($notices->expire($current) === true && $notices->expire($upcoming) === true, 'The first calls did not end the notices');

	// 25 minutes later, and by the local time 35 minutes earlier.
	setClock($app, '2026-10-25 02:10:00 +01:00');
	check($notices->listActive(10) === [], 'Current again: ' . \implode(', ', texts($notices->listActive(10))));
	check($notices->listNotEnded(10) === [], 'Not ended any more: ' . \implode(', ', texts($notices->listNotEnded(10))));
	check($notices->expire($current) === false && $notices->expire($upcoming) === false, 'A second call ended a notice again');
});

test('An ended notice stays ended for a session with an earlier UTC offset', function () use ($db, $testApp): void {
	emptyTable($db);

	$id = fixture($db, 'current', new \DateTimeImmutable('2026-03-28 12:00:00'), null);

	// The connection of a long-running process, open since before daylight saving time began.
	$old = $testApp->app();
	setClock($old, '2026-03-30 11:30:00 +01:00');

	$new = $testApp->app();
	setClock($new, '2026-03-30 12:00:00 +02:00');

	check((new NoticeRepository($new))->expire($id) === true, 'The first call did not end the notice');
	check((new NoticeRepository($old))->listActive(10) === [], 'The notice is still current for the other session');
	check((new NoticeRepository($old))->expire($id) === false, 'The other session ended it again');
});

test('Of two calls on either side of a second, one ends the notice, also when the later one gets the row first', function () use ($db, $testApp): void {
	emptyTable($db);

	$id = fixture($db, 'current', new \DateTimeImmutable('2026-06-01 12:00:00'), null);

	// NOW() is fixed when a statement starts, so a call that waits for the row still has the
	// time from before the call that it waits for.
	$waiting = $testApp->app();
	setClock($waiting, '2026-06-02 12:00:00 +02:00');

	$later = $testApp->app();
	setClock($later, '2026-06-02 12:00:01 +02:00');

	check((new NoticeRepository($later))->expire($id) === true, 'The call that got the row first did not end the notice');
	check((new NoticeRepository($waiting))->expire($id) === false, 'The call that waited ended it again');
	check(row($db, $id)['ended_at'] === '2026-06-02 12:00:01', 'The call that waited changed ended_at');
});

test('The schema refuses a level that is not exactly info or warning, and an end before the start', function () use ($db): void {
	emptyTable($db);

	// The collation of the column ignores trailing spaces in comparisons, so only a check that
	// compares bytes refuses them.
	foreach (['urgent', 'info ', 'warning  ', ' info', 'Info', "info\t", ''] as $level) {
		$e = throws(\mysqli_sql_exception::class, fn() => fixture($db, 'Text', at('now'), null, $level));
		check(\str_contains($e->getMessage(), 'chk_demoprov_notices_level'), \json_encode($level) . ': another error: ' . $e->getMessage());
	}

	check(row($db, fixture($db, 'Text', at('now'), null, 'warning'))['level'] === 'warning', 'The exact value was not stored as given');

	$e = throws(\mysqli_sql_exception::class, fn() => fixture($db, 'Text', at('now'), at('-1 minute')));
	check(\str_contains($e->getMessage(), 'chk_demoprov_notices_window'), 'Another error: ' . $e->getMessage());
});


// -- 4. Notices service ------------------------------------------

test('The notices service returns at most max_visible current notices', function () use ($db, $testApp): void {
	emptyTable($db);

	fixture($db, 'first', at('-3 hours'), null);
	fixture($db, 'second', at('-2 hours'), null);
	fixture($db, 'third', at('-1 hour'), null);
	fixture($db, 'upcoming', at('+1 hour'), null);

	$notices = $testApp->app()->notices->active();

	check(texts($notices) === ['third', 'second'], 'Got: ' . \implode(', ', texts($notices)));
});


// -- 5. ScheduleNotice -------------------------------------------

test('ScheduleNotice schedules a notice that SchedulingPolicy allows', function () use ($db, $testApp): void {
	emptyTable($db);

	$startsAt = at('+1 day');
	$result = (new ScheduleNotice($testApp->app()))->execute(' Planned maintenance. ', NoticeLevel::Warning, $startsAt, $startsAt->modify('+1 hour'));
	$row = row($db, 1);

	check($result === ['status' => 'scheduled', 'notice_id' => 1, 'reasons' => []], 'Got: ' . \json_encode($result));
	check($row['text'] === 'Planned maintenance.' && $row['level'] === 'warning', 'Wrong row: ' . \json_encode($row));
	check($row['starts_at'] === $startsAt->format('Y-m-d H:i:s'), 'Wrong start: ' . $row['starts_at']);
	check($row['ends_at'] === $startsAt->modify('+1 hour')->format('Y-m-d H:i:s'), 'Wrong end: ' . $row['ends_at']);
});

test('ScheduleNotice refuses with the reasons of SchedulingPolicy and stores nothing', function () use ($db, $testApp): void {
	emptyTable($db);

	$result = (new ScheduleNotice($testApp->app()))->execute('Text', NoticeLevel::Info, at('now'), at('-1 hour'));

	check($result['status'] === 'refused', 'Got: ' . \json_encode($result));
	check($result['reasons'] === ['ends_not_after_start', 'ends_in_past'], 'Got: ' . \implode(', ', $result['reasons']));
	check((int)$db->query('SELECT COUNT(*) FROM demoprov_notices')->fetch_row()[0] === 0, 'A refused notice was stored');
});

done();
