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

use CitOmni\Testing\HttpServer;
use CitOmni\Testing\TempDir;
use CitOmni\Testing\TestApp;
use CitOmni\Testing\TestDatabase;

/*
 * Database suite for the times in notice:schedule and notice:list: What is typed in local time is
 * stored in UTC, the text shows it in local time again, and the JSON gives it in UTC and says so.
 *
 * The run creates one database, citomni_test_demo_provider_notice_commands_{random}, imports
 * sql/citomni_demo-provider.sql into it and drops only that database. Every case starts from an
 * empty demoprov_notices table.
 *
 * Usage:
 *   php tests/notice-commands/database.php
 *
 * Notes:
 * - Needs citomni/cli, citomni/http, citomni/infrastructure and citomni/kernel in
 *   CITOMNI_TEST_VENDOR, and is skipped without them. Without citomni/testing there, it fails.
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

skipWithout('citomni/cli', 'citomni/http', 'citomni/infrastructure', 'citomni/kernel');
failWithout('citomni/testing');


/** Timezone of the app: one or two hours ahead of UTC. */
const ZONE = 'Europe/Copenhagen';


// -- 1. The app --------------------------------------------------

$database = TestDatabase::create('demo_provider_notice_commands');
$database->import((string)\file_get_contents(\dirname(__DIR__, 2) . '/sql/citomni_demo-provider.sql'));
$db = $database->connection;

// TestApp writes the cfg of the suite for HTTP alone, so what a command needs is in a file of the app.
$directory = TempDir::create('demo_provider_notice_commands');
\mkdir($directory . '/files/config', 0700, true);
\file_put_contents($directory . '/files/config/citomni_cfg.php', "<?php\nreturn " . \var_export($database->cfg() + ['locale' => ['timezone' => ZONE]], true) . ";\n");

$app = new TestApp($directory . '/app', [
	\CitOmni\Infrastructure\Boot\Registry::class,
	\CitOmni\DemoProvider\Boot\Registry::class,
], database: $database, files: $directory . '/files');


// -- 2. Helpers --------------------------------------------------

/**
 * Run one command of the app in a process of its own.
 *
 * @param  string  $root  Root of the app.
 * @param  int  $exitCode  Expected exit code.
 * @param  string  ...$arguments  Name of the command and its arguments.
 * @return string  What the command wrote to stdout.
 * @throws \CitOmni\DemoProvider\Tests\Support\CheckFailed  When the command ends with another exit code.
 */
function run(string $root, int $exitCode, string ...$arguments): string {
	$process = \proc_open([...HttpServer::phpCommand(), __DIR__ . '/worker.php', $root, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
	[1 => $stdout, 2 => $stderr] = \array_map(\stream_get_contents(...), $pipes);
	$got = \proc_close($process);

	check($got === $exitCode, \implode(' ', $arguments) . ' ended with ' . $got . ': ' . $stdout . $stderr);

	return $stdout;
}


/**
 * Read the stored times past the code under test.
 *
 * @param  \mysqli  $db  Connection to the test database.
 * @return list<array{string,string|null}>  The start and the end of each notice, oldest first.
 */
function times(\mysqli $db): array {
	return $db->query('SELECT starts_at, ends_at FROM demoprov_notices ORDER BY id')->fetch_all();
}


// An end must lie ahead. At noon, no clocks change.
$end = new \DateTimeImmutable('+30 days 12:00', new \DateTimeZone(ZONE));


// -- 3. Cases ----------------------------------------------------

test('notice:schedule stores typed local times in UTC', function () use ($app, $db, $end): void {
	$db->query('TRUNCATE TABLE demoprov_notices');

	run($app->root, 0, 'notice:schedule', 'Summer', '--starts=2026-07-01 08:00');
	run($app->root, 0, 'notice:schedule', 'Winter', '--starts=2026-12-24T08:00', '--ends=' . $end->format('Y-m-d H:i'));

	check(times($db) === [['2026-07-01 06:00:00', null], ['2026-12-24 07:00:00', \gmdate('Y-m-d H:i:s', $end->getTimestamp())]], 'Stored: ' . \json_encode(times($db)));
});

test('notice:schedule takes the first moment of a time that comes twice, and refuses a skipped one as a usage error', function () use ($app, $db): void {
	$db->query('TRUNCATE TABLE demoprov_notices');

	run($app->root, 0, 'notice:schedule', 'Twice', '--starts=2026-10-25 02:30');
	run($app->root, 2, 'notice:schedule', 'Skipped', '--starts=2026-03-29 02:30');

	check(times($db) === [['2026-10-25 00:30:00', null]], 'Stored: ' . \json_encode(times($db)));
});

test('notice:list shows the times in local time, and with --json in UTC with a Z', function () use ($app, $db, $end): void {
	$db->query('TRUNCATE TABLE demoprov_notices');
	$db->execute_query("INSERT INTO demoprov_notices (text, starts_at, ends_at) VALUES ('Summer', '2026-07-01 06:00:00', NULL), ('Winter', '2026-12-24 07:00:00', ?)", [\gmdate('Y-m-d H:i:s', $end->getTimestamp())]);

	$text = run($app->root, 0, 'notice:list');
	check(\str_contains($text, ' 2026-07-01 08:00:00 -> until ended '), 'No local time without an end: ' . $text);
	check(\str_contains($text, ' 2026-12-24 08:00:00 -> ' . $end->format('Y-m-d H:i:s') . ' '), 'No local time with an end: ' . $text);

	$json = run($app->root, 0, 'notice:list', '--json');
	check(\json_decode($json, true) === ['ok' => true, 'result' => [
		['id' => 1, 'level' => 'info', 'text' => 'Summer', 'starts_at' => '2026-07-01T06:00:00Z', 'ends_at' => null, 'current' => true],
		['id' => 2, 'level' => 'info', 'text' => 'Winter', 'starts_at' => '2026-12-24T07:00:00Z', 'ends_at' => \gmdate('Y-m-d\TH:i:s\Z', $end->getTimestamp()), 'current' => true],
	]], 'The JSON: ' . $json);
});

test('notice:schedule --dry-run shows the times in local time, and with --json in UTC with a Z, and stores nothing', function () use ($app, $db, $end): void {
	$db->query('TRUNCATE TABLE demoprov_notices');
	$dryRun = ['notice:schedule', 'Typed', '--starts=2026-12-24 08:00', '--ends=' . $end->format('Y-m-d H:i'), '--dry-run'];

	$text = run($app->root, 0, ...$dryRun);
	check(\str_contains($text, 'info, from 2026-12-24 08:00:00 to ' . $end->format('Y-m-d H:i:s')), 'No local times: ' . $text);

	$notice = \json_decode(run($app->root, 0, ...[...$dryRun, '--json']), true)['result']['notice'];
	check([$notice['starts_at'], $notice['ends_at']] === ['2026-12-24T07:00:00Z', \gmdate('Y-m-d\TH:i:s\Z', $end->getTimestamp())], 'The JSON: ' . \json_encode($notice));
	check(times($db) === [], 'Stored: ' . \json_encode(times($db)));
});

done();
