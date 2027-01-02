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

use CitOmni\Testing\TempDir;
use CitOmni\Testing\TestApp;
use CitOmni\Testing\TestDatabase;

/*
 * Database suite for the times of a notice over HTTP: What is typed in local time is stored in UTC,
 * the management page shows it in local time again, and /notices.json gives it in UTC and says so.
 *
 * The run creates one database, citomni_test_demo_provider_notice_management_{random}, imports
 * sql/citomni_demo-provider.sql into it and drops only that database. Every case starts from an
 * empty demoprov_notices table.
 *
 * Usage:
 *   php tests/notice-management/database.php
 *
 * Notes:
 * - Needs citomni/http, citomni/infrastructure and citomni/kernel in CITOMNI_TEST_VENDOR, and is
 *   skipped without them. Without citomni/testing there, it fails.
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

skipWithout('citomni/http', 'citomni/infrastructure', 'citomni/kernel');
failWithout('citomni/testing');


/** Timezone of the app: one or two hours ahead of UTC. */
const ZONE = 'Europe/Copenhagen';


// -- 1. The app --------------------------------------------------

$database = TestDatabase::create('demo_provider_notice_management');
$database->import((string)\file_get_contents(\dirname(__DIR__, 2) . '/sql/citomni_demo-provider.sql'));
$db = $database->connection;

$app = new TestApp(TempDir::create('demo_provider_notice_management') . '/app', [
	\CitOmni\Infrastructure\Boot\Registry::class,
	\CitOmni\DemoProvider\Boot\Registry::class,
], [
	'locale'        => ['language' => 'en', 'icu_locale' => 'en_US', 'timezone' => ZONE],
	'demo_provider' => ['notices' => ['management_enabled' => true]],
], database: $database);
$server = $app->serve(\dirname(__DIR__) . '/autoload.php');


// -- 2. Helpers --------------------------------------------------

// Sends a request, and fails the case unless the answer has the status and the app has logged no error.
$ask = static function (string $method, string $path, int $status, array $headers = [], string $body = '') use ($app, $server): array {
	$answer = $server->request($method, $path, $headers, $body);
	$errors = $app->errors();

	check($errors === [], $method . ' ' . $path . ' logged ' . \implode(' | ', $errors));
	check($answer['status'] === $status, $method . ' ' . $path . ' was answered with ' . $answer['status']);

	return $answer;
};

// Fills in the form of the page as a browser does, and returns the page that the post leads to.
$schedule = static function (string $startsAt, string $endsAt) use ($ask, $server): string {
	$page = $ask('GET', '/notices/manage.html', 200);
	check(\preg_match('~/notices/schedule">\s*<input type="hidden" name="_csrf" value="([^"]+)">~', $page['body'], $token) === 1, 'The page has no scheduling form');

	$session = ['Cookie' => \explode(';', $page['headers']['set-cookie'], 2)[0]];
	$ask('POST', '/notices/schedule', 303, $session + [
		'Content-Type' => 'application/x-www-form-urlencoded',
		'Origin'       => $server->origin,
	], \http_build_query(['_csrf' => \html_entity_decode($token[1]), 'text' => 'Typed', 'level' => 'info', 'starts_at' => $startsAt, 'ends_at' => $endsAt]));

	return $ask('GET', '/notices/manage.html', 200, $session)['body'];
};


/**
 * Read the stored times past the code under test.
 *
 * @param  \mysqli  $db  Connection to the test database.
 * @return list<array{string,string|null}>  The start and the end of each notice, oldest first.
 */
function times(\mysqli $db): array {
	return $db->query('SELECT starts_at, ends_at FROM demoprov_notices ORDER BY id')->fetch_all();
}


// -- 3. Cases ----------------------------------------------------

test('A notice that is typed in local time is stored in UTC, and the page shows it in local time', function () use ($db, $schedule): void {
	$db->query('TRUNCATE TABLE demoprov_notices');

	// An end must lie ahead. At noon, no clocks change.
	$end = new \DateTimeImmutable('+30 days 12:00', new \DateTimeZone(ZONE));
	$endUtc = \gmdate('Y-m-d H:i:s', $end->getTimestamp());

	$schedule('2026-07-01T08:00', '');
	$page = $schedule('2026-12-24T08:00', $end->format('Y-m-d\TH:i'));

	check(times($db) === [['2026-07-01 06:00:00', null], ['2026-12-24 07:00:00', $endUtc]], 'Stored: ' . \json_encode(times($db)));

	foreach ([
		'<time datetime="2026-07-01 06:00:00Z">1 Jul 2026, 08:00</time>',
		'<time datetime="2026-12-24 07:00:00Z">24 Dec 2026, 08:00</time>',
		'<time datetime="' . $endUtc . 'Z">' . $end->format('j M Y, H:i') . '</time>',
	] as $time) {
		check(\str_contains($page, $time), 'The page lacks ' . $time);
	}
});

test('A start in the hour that comes twice is the first of the two moments, and one in the hour that is skipped is refused at its field', function () use ($db, $schedule): void {
	$db->query('TRUNCATE TABLE demoprov_notices');

	$schedule('2026-10-25T02:30', '');
	check(times($db) === [['2026-10-25 00:30:00', null]], 'Stored: ' . \json_encode(times($db)));

	$page = $schedule('2026-03-29T02:30', '');
	check(\count(times($db)) === 1, 'The skipped time was stored');
	check(\str_contains($page, 'value="2026-03-29T02:30"') && \str_contains($page, '<span class="demoprov-field-error">Enter a valid date and time.</span>'), 'The form lacks the typed time or its error');
});

test('/notices.json gives the times in UTC, and says so', function () use ($ask, $db, $schedule): void {
	$db->query('TRUNCATE TABLE demoprov_notices');

	$end = new \DateTimeImmutable('+30 days 12:00', new \DateTimeZone(ZONE));
	$schedule('2026-07-01T08:00', '');
	$schedule('2026-12-24T08:00', $end->format('Y-m-d\TH:i'));

	$answer = $ask('GET', '/notices.json', 200)['body'];
	check(\json_decode($answer, true) === ['ok' => true, 'result' => [
		['id' => 2, 'level' => 'info', 'text' => 'Typed', 'starts_at' => '2026-12-24T07:00:00Z', 'ends_at' => \gmdate('Y-m-d\TH:i:s\Z', $end->getTimestamp())],
		['id' => 1, 'level' => 'info', 'text' => 'Typed', 'starts_at' => '2026-07-01T06:00:00Z', 'ends_at' => null],
	]], 'The answer: ' . $answer);
});

done();
