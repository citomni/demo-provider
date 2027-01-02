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
use CitOmni\DemoProvider\Exception\NoticeConfigException;
use CitOmni\DemoProvider\Operation\ScheduleNotice;
use CitOmni\DemoProvider\Policy\SchedulingPolicy;
use CitOmni\DemoProvider\Repository\NoticeRepository;
use CitOmni\DemoProvider\Util\Moment;
use CitOmni\Testing\TempDir;
use CitOmni\Testing\TestApp;

/*
 * Isolated suite for site notices: Moment, the decisions of SchedulingPolicy,
 * the cfg checks of the notices service, the argument guards of NoticeRepository,
 * and ScheduleNotice up to the point where it would write.
 *
 * The app has this package as its only provider, so it has no db service. Code that
 * reached the database would throw "Unknown app component: app->db" instead of the
 * expected result, so these cases also prove that refused input never reaches
 * persistence. See tests/notices/database.php for the cases against a real database.
 *
 * Usage:
 *   php tests/notices/run.php
 *
 * Notes:
 * - Needs citomni/http and citomni/kernel in CITOMNI_TEST_VENDOR, and is skipped without them.
 *   Without citomni/testing there, it fails.
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	// Respects @, as the error handler of an app does.
	if ((\error_reporting() & $errno) === 0) {
		return false;
	}

	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/autoload.php';
require \dirname(__DIR__) . '/Support/cases.php';

skipWithout('citomni/http', 'citomni/kernel');
failWithout('citomni/testing');


/** Timezone of the app, which is never that of PHP: one or two hours ahead of UTC. */
const ZONE = 'Europe/Copenhagen';

/** Lead limit of the cases. */
const LEAD_DAYS = 30;


$testApp = new TestApp(TempDir::create('demo_provider_notices') . '/app', [Registry::class], [
	'locale'        => ['timezone' => ZONE],
	'demo_provider' => ['notices' => ['max_lead_days' => LEAD_DAYS]],
]);


/**
 * Create a local time in the app's timezone.
 *
 * @param  string  $time  'Y-m-d H:i', or a relative time.
 * @return \DateTimeImmutable
 */
function at(string $time): \DateTimeImmutable {
	return new \DateTimeImmutable($time, new \DateTimeZone(ZONE));
}


// -- 1. Moment ---------------------------------------------------

test('Moment::iso() writes a stored moment with the Z of UTC, and null as null', function (): void {
	check(Moment::iso('2026-12-24 07:00:00') === '2026-12-24T07:00:00Z', 'Got: ' . Moment::iso('2026-12-24 07:00:00'));
	check(Moment::iso(null) === null, 'null became a time');
});

test('Moment::iso() refuses a text that is no stored moment', function (): void {
	// PHP reads the first two as now and as midnight, and the last three as a time on another day.
	foreach (['', '2026-12-24', '2026-12-24T07:00:00Z', '2026-02-30 07:00:00', '2026-12-24 24:00:00', '0000-00-00 00:00:00'] as $text) {
		throws(\InvalidArgumentException::class, static fn() => Moment::iso($text));
	}
});


// -- 2. SchedulingPolicy -----------------------------------------
// The reason codes are compared as strings on purpose: They are public values, so a renamed
// code must fail here.

test('SchedulingPolicy allows a notice with or without an end', function () use ($testApp): void {
	$policy = new SchedulingPolicy($testApp->app());
	$now = at('2026-06-01 12:00');

	check($policy->refusalReasons('Maintenance tonight.', $now, null, $now) === [], 'A notice without an end was refused');
	check($policy->refusalReasons('Maintenance tonight.', at('2026-06-01 22:00'), at('2026-06-01 23:00'), $now) === [], 'A notice with an end was refused');
	check($policy->refusalReasons('Started an hour ago.', at('2026-06-01 11:00'), at('2026-06-01 13:00'), $now) === [], 'A start in the past was refused');
});

test('SchedulingPolicy refuses an empty or too long text', function () use ($testApp): void {
	$policy = new SchedulingPolicy($testApp->app());
	$now = at('2026-06-01 12:00');

	check($policy->refusalReasons(" \t\n", $now, null, $now) === ['text_empty'], 'Whitespace was not text_empty');

	// The limit counts characters, not bytes: 500 two-byte characters are allowed.
	check($policy->refusalReasons(\str_repeat('æ', NoticeRepository::TEXT_MAX_LENGTH), $now, null, $now) === [], 'A text at the limit was refused');
	check($policy->refusalReasons(\str_repeat('æ', NoticeRepository::TEXT_MAX_LENGTH + 1), $now, null, $now) === ['text_too_long'], 'A text above the limit was not text_too_long');
});

test('SchedulingPolicy refuses a start beyond max_lead_days with starts_too_late', function () use ($testApp): void {
	$policy = new SchedulingPolicy($testApp->app());
	$now = at('2026-06-01 12:00');
	$limit = $now->modify('+' . LEAD_DAYS . ' days');

	check($policy->refusalReasons('Text', $limit, null, $now) === [], 'A start at exactly the lead limit was refused');
	check($policy->refusalReasons('Text', $limit->modify('+1 minute'), null, $now) === ['starts_too_late'], 'A start after the lead limit was not starts_too_late');
});

test('SchedulingPolicy refuses an end that is not after the start or not after now', function () use ($testApp): void {
	$policy = new SchedulingPolicy($testApp->app());
	$now = at('2026-06-01 12:00');

	check($policy->refusalReasons('Text', at('2026-06-02 08:00'), at('2026-06-02 08:00'), $now) === ['ends_not_after_start'], 'An end equal to the start was not ends_not_after_start');
	check($policy->refusalReasons('Text', at('2026-06-01 10:00'), $now, $now) === ['ends_in_past'], 'An end equal to now was not ends_in_past');
});

test('SchedulingPolicy lists every reason, in check order', function () use ($testApp): void {
	$reasons = (new SchedulingPolicy($testApp->app()))->refusalReasons('', at('2026-08-01 12:00'), at('2026-05-01 12:00'), at('2026-06-01 12:00'));

	check($reasons === ['text_empty', 'starts_too_late', 'ends_not_after_start', 'ends_in_past'], 'Got: ' . \implode(', ', $reasons));
});

test('SchedulingPolicy reads the lead limit from cfg demo_provider.notices.max_lead_days', function () use ($testApp): void {
	$now = at('2026-06-01 12:00');

	check((new SchedulingPolicy($testApp->app(['demo_provider' => ['notices' => ['max_lead_days' => 0]]])))->refusalReasons('Text', $now->modify('+1 minute'), null, $now) === ['starts_too_late'], 'max_lead_days 0 allowed a later start');
	check((new SchedulingPolicy($testApp->app(['demo_provider' => ['notices' => ['max_lead_days' => 0]]])))->refusalReasons('Text', $now, null, $now) === [], 'max_lead_days 0 refused a start now');

	foreach ([-1, '30', null] as $value) {
		$e = throws(NoticeConfigException::class, fn() => (new SchedulingPolicy($testApp->app(['demo_provider' => ['notices' => ['max_lead_days' => $value]]])))->refusalReasons('Text', $now, null, $now));
		check($e->path === 'demo_provider.notices.max_lead_days', 'Wrong cfg path: ' . $e->path);
	}
});


// -- 3. Notices service ------------------------------------------

test('The notices service rejects an invalid max_visible before it reaches the database', function () use ($testApp): void {
	foreach ([0, '3', null] as $value) {
		$e = throws(NoticeConfigException::class, fn() => $testApp->app(['demo_provider' => ['notices' => ['max_visible' => $value]]])->notices);
		check($e->path === 'demo_provider.notices.max_visible', 'Wrong cfg path: ' . $e->path);
	}
});


// -- 4. NoticeRepository guards ----------------------------------

test('NoticeRepository rejects ids and limits below 1 before it reaches the database', function () use ($testApp): void {
	$notices = new NoticeRepository($testApp->app());

	throws(\InvalidArgumentException::class, fn() => $notices->listActive(0));
	throws(\InvalidArgumentException::class, fn() => $notices->listNotEnded(0));
	throws(\InvalidArgumentException::class, fn() => $notices->expire(0));
	throws(\InvalidArgumentException::class, fn() => $notices->expire(-1));
});

test('NoticeRepository rejects an empty or too long text before it reaches the database', function () use ($testApp): void {
	$notices = new NoticeRepository($testApp->app());
	$now = at('2026-06-01 12:00');

	throws(\InvalidArgumentException::class, fn() => $notices->insert('', NoticeLevel::Info, $now, null));
	throws(\InvalidArgumentException::class, fn() => $notices->insert(" \t ", NoticeLevel::Info, $now, null));
	throws(\InvalidArgumentException::class, fn() => $notices->insert(\str_repeat('æ', NoticeRepository::TEXT_MAX_LENGTH + 1), NoticeLevel::Info, $now, null));
});


// -- 5. ScheduleNotice -------------------------------------------
// The cases use times relative to the real clock, because the Operation reads the clock
// itself.

test('ScheduleNotice::preflight() reports the notice as it would be stored, with its times in UTC', function () use ($testApp): void {
	$startsAt = at('tomorrow 10:00');
	$report = (new ScheduleNotice($testApp->app()))->preflight("  Planned maintenance.  ", NoticeLevel::Warning, $startsAt, $startsAt->modify('+2 hours'));

	check($report['allowed'] === true && $report['reasons'] === [], 'Refused: ' . \implode(', ', $report['reasons']));
	check($report['notice'] === [
		'level'     => 'warning',
		'text'      => 'Planned maintenance.',
		'starts_at' => \gmdate('Y-m-d H:i:s', $startsAt->getTimestamp()),
		'ends_at'   => \gmdate('Y-m-d H:i:s', $startsAt->getTimestamp() + 7200),
	], 'Wrong notice: ' . \json_encode($report['notice']));
});

test('ScheduleNotice::preflight() reports the reasons of SchedulingPolicy', function () use ($testApp): void {
	$now = at('now');
	$report = (new ScheduleNotice($testApp->app()))->preflight('', NoticeLevel::Info, $now, $now->modify('-1 hour'));

	check($report['allowed'] === false, 'A refused notice was allowed');
	check($report['reasons'] === ['text_empty', 'ends_not_after_start', 'ends_in_past'], 'Got: ' . \implode(', ', $report['reasons']));
	check($report['notice']['ends_at'] !== null, 'The report left out the end');
});

test('ScheduleNotice refuses with the reasons of SchedulingPolicy and writes nothing', function () use ($testApp): void {
	$result = (new ScheduleNotice($testApp->app()))->execute('Text', NoticeLevel::Info, at('+' . (LEAD_DAYS + 1) . ' days'), null);

	check($result === ['status' => 'refused', 'notice_id' => null, 'reasons' => ['starts_too_late']], 'Got: ' . \json_encode($result));
});

done();
