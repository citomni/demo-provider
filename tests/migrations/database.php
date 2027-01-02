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

use CitOmni\Testing\TestDatabase;

/*
 * Database suite for the migration that changes rows, 20270102_01_notices_in_utc.sql: What it makes
 * of the times of a notice, a second run, and a run that fails.
 *
 * The run creates one database, citomni_test_demo_provider_migrations_{random}, imports
 * sql/citomni_demo-provider.sql into it and drops only that database. Every case starts from an
 * empty demoprov_notices table and no record of migrations.
 *
 * Usage:
 *   php tests/migrations/database.php
 *
 * Notes:
 * - Needs only citomni/testing in CITOMNI_TEST_VENDOR, and fails without it.
 * - Needs the test database server and its user citomni_test, which the README of citomni/testing
 *   describes.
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

failWithout('citomni/testing');


/** Timezone whose local times the migration converts. */
const ZONE = 'Europe/Copenhagen';

/** Path of the migration in the package, as it stands in the record. */
const MIGRATION = 'sql/migrations/20270102_01_notices_in_utc.sql';


// -- 1. Test database --------------------------------------------

$database = TestDatabase::create('demo_provider_migrations');
$database->import((string)\file_get_contents(\dirname(__DIR__, 2) . '/sql/citomni_demo-provider.sql'));
$db = $database->connection;


// -- 2. Helpers --------------------------------------------------

/**
 * Run the migration as a client does that stops at the first error and ends its session.
 *
 * @param  string  $database  Name of the test database.
 * @return int  Error number of the statement that failed, or 0.
 */
function migrate(string $database): int {
	$session = TestDatabase::connect($database);

	try {
		$session->multi_query((string)\file_get_contents(\dirname(__DIR__, 2) . '/' . MIGRATION));

		while ($session->more_results()) {
			$session->next_result();
		}

		return 0;
	} catch (\mysqli_sql_exception $e) {
		return $e->getCode();
	} finally {
		$session->close();
	}
}


/**
 * Take the notices and the record of migrations away.
 *
 * @param  \mysqli  $db  Connection to the test database.
 * @return void
 */
function emptyTables(\mysqli $db): void {
	$db->query('TRUNCATE TABLE demoprov_notices');
	$db->query('DROP TABLE IF EXISTS citomni_migrations');
}


/**
 * Insert a notice with its four times as they are given.
 *
 * @param  \mysqli  $db  Connection to the test database.
 * @param  string  $startsAt  'Y-m-d H:i:s'.
 * @param  string|null  $endsAt  Same form, or null for no end.
 * @param  string|null  $endedAt  Same form, or null for a notice that nobody has ended.
 * @param  string  $createdAt  Same form.
 * @return void
 */
function fixture(\mysqli $db, string $startsAt, ?string $endsAt, ?string $endedAt, string $createdAt): void {
	$db->execute_query("INSERT INTO demoprov_notices (text, starts_at, ends_at, ended_at, created_at) VALUES ('Notice', ?, ?, ?, ?)", [$startsAt, $endsAt, $endedAt, $createdAt]);
}


/**
 * Read the times of every notice.
 *
 * @param  \mysqli  $db  Connection to the test database.
 * @return list<array{string,string|null,string|null,string}>  starts_at, ends_at, ended_at and created_at, oldest notice first.
 */
function times(\mysqli $db): array {
	return $db->query('SELECT starts_at, ends_at, ended_at, created_at FROM demoprov_notices ORDER BY id')->fetch_all();
}


/**
 * Count the rows of the record that name the migration.
 *
 * @param  \mysqli  $db  Connection to the test database.
 * @return int
 */
function recorded(\mysqli $db): int {
	return (int)$db->execute_query("SELECT COUNT(*) FROM citomni_migrations WHERE package = 'citomni/demo-provider' AND file = ? AND method = 'executed'", [MIGRATION])->fetch_column();
}


// -- 3. Cases ----------------------------------------------------

test('The conversion to UTC reads every local time as PHP does, on both sides of each change of the clocks', function () use ($database, $db): void {
	emptyTables($db);

	$locals = [];
	$rows = [];

	foreach (\range(1996, 2045) as $year) {
		$spring = \date('Y-m-d', \strtotime('last sunday of march ' . $year));
		$autumn = \date('Y-m-d', \strtotime('last sunday of october ' . $year));
		\array_push($locals, $year . '-01-01 00:00:00', $spring . ' 01:59:59', $spring . ' 03:00:00', $year . '-07-01 12:00:00', $autumn . ' 01:59:59', $autumn . ' 02:00:00', $autumn . ' 02:59:59', $autumn . ' 03:00:00');

		// NOW() gives a time in the skipped hour in a session that is older than the change of the clocks.
		$rows[] = [$spring . ' 01:59:59', null, $spring . ' 02:30:00', $spring . ' 02:30:00'];
	}

	// Each column of a row gets another time, so a column that is converted by the time of its neighbor is wrong.
	$last = \count($locals) - 1;

	foreach ($locals as $i => $local) {
		$rows[] = [$local, $locals[$i + 1] ?? null, $locals[$i + 2] ?? null, $locals[$last - $i]];
	}

	$db->begin_transaction();

	foreach ($rows as $row) {
		fixture($db, ...$row);
	}

	$db->commit();

	$utc = static fn(?string $local): ?string => $local === null ? null : \gmdate('Y-m-d H:i:s', (new \DateTimeImmutable($local, new \DateTimeZone(ZONE)))->getTimestamp());

	check(migrate($database->name) === 0 && recorded($db) === 1, 'The migration failed or is not on record');

	foreach (times($db) as $i => $got) {
		$expected = \array_map($utc, $rows[$i]);
		check($got === $expected, \json_encode($rows[$i]) . ' became ' . \json_encode($got) . ' and not ' . \json_encode($expected));
	}
});

test('A second run of the conversion fails on the record and changes nothing', function () use ($database, $db): void {
	emptyTables($db);
	fixture($db, '2026-07-01 08:00:00', '2026-12-24 08:00:00', null, '2026-06-20 09:00:00');

	check(migrate($database->name) === 0, 'The first run failed');

	$times = times($db);
	$error = migrate($database->name);

	check($error === 1062, 'The second run ended with error ' . $error);
	check($times === [['2026-07-01 06:00:00', '2026-12-24 07:00:00', null, '2026-06-20 07:00:00']] && times($db) === $times, 'The times are ' . \json_encode(times($db)));
});

test('A run of the conversion that fails leaves the rows and the record as they were, and the next one converts', function () use ($database, $db): void {
	emptyTables($db);
	fixture($db, '2026-07-01 08:00:00', null, null, '2026-06-20 09:00:00');

	// Only a hand can store the skipped 02:30. It is read as 03:30, so the end comes before the start, which the schema refuses.
	fixture($db, '2026-03-29 02:30:00', '2026-03-29 03:00:00', null, '2026-03-01 09:00:00');

	$times = times($db);
	$error = migrate($database->name);

	// 4025 in MariaDB, 3819 in MySQL.
	check(\in_array($error, [4025, 3819], true), 'The run ended with error ' . $error);
	check(times($db) === $times && recorded($db) === 0, 'The run left ' . \json_encode(times($db)) . ' and ' . recorded($db) . ' in the record');

	$db->query('DELETE FROM demoprov_notices WHERE id = 2');

	check(migrate($database->name) === 0 && recorded($db) === 1, 'The next run failed or is not on record');
	check(times($db) === [['2026-07-01 06:00:00', null, null, '2026-06-20 07:00:00']], 'The next run left ' . \json_encode(times($db)));
});

done();
