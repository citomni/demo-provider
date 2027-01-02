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

use CitOmni\DemoProvider\Tests\Support\CheckFailed;

/*
 * Case runner of the suites, not a suite of its own. A suite installs its CLI guard and its error
 * handler, requires tests/autoload.php and then this file.
 *
 * Notes:
 * - Puts PHP in UTC, as the kernel does when an app boots. TestApp leaves that to the suite, and
 *   php.ini can name any timezone.
 */

\date_default_timezone_set('UTC');

$passed  = 0;
$failed  = 0;
$skipped = 0;


/**
 * Run one case and report it.
 *
 * Behavior:
 * - A PASS line with the case name on stdout when the case returns.
 * - A FAIL line with the case name and the reason on stderr when a check fails or anything
 *   else is thrown. The suite goes on with the next case either way.
 * - Collects garbage after the case, so its database connections are closed before the next
 *   case opens new ones.
 *
 * @param  string  $name  Case name, shown in the report.
 * @param  \Closure  $case  The case.
 * @return void
 */
function test(string $name, \Closure $case): void {
	global $passed, $failed;

	try {
		$case();
		++$passed;
		\fwrite(\STDOUT, "PASS {$name}\n");
	} catch (CheckFailed $e) {
		++$failed;
		\fwrite(\STDERR, "FAIL {$name} - " . oneLine($e->getMessage()) . "\n");
	} catch (\Throwable $e) {
		++$failed;
		\fwrite(\STDERR, "FAIL {$name} - " . oneLine($e::class . ': ' . $e->getMessage() . ' at ' . \basename($e->getFile()) . ':' . $e->getLine()) . "\n");
	} finally {
		// An App and its Db service refer to each other, so only the cycle collector frees them
		// and closes the connection.
		\gc_collect_cycles();
	}
}


/**
 * Report a check that did not run.
 *
 * @param  string  $name  Case name.
 * @param  string  $reason  Why it did not run, with what enables it when anything does.
 * @return void
 */
function skip(string $name, string $reason): void {
	global $skipped;

	++$skipped;
	\fwrite(\STDOUT, "SKIP {$name}: {$reason}\n");
}


/**
 * Print the totals and end the suite.
 *
 * Behavior:
 * - Exit code 0 when no case failed, 1 otherwise.
 *
 * @return never
 */
function done(): never {
	global $passed, $failed, $skipped;

	\fwrite(\STDOUT, "{$passed} passed, {$failed} failed" . ($skipped > 0 ? ", {$skipped} skipped" : '') . "\n");
	exit($failed === 0 ? 0 : 1);
}


/**
 * End the suite as skipped unless every package it loads is in CITOMNI_TEST_VENDOR.
 *
 * A package that is missing where the suite runs is no fault, so the suite reports one skip
 * instead of failing every case. A suite calls this right after it requires this file, before
 * its first case and before it connects to anything.
 *
 * Behavior:
 * - Returns when CITOMNI_TEST_VENDOR holds every package as <vendor>/<name>.
 * - Otherwise reports one SKIP that names the missing packages and says why, prints the
 *   totals and exits 0.
 *
 * @param  string  ...$names  Composer names, such as citomni/infrastructure.
 * @return void
 */
function skipWithout(string ...$names): void {
	// getenv() returns false when the variable is unset; the cast makes that ''.
	$vendor = (string)\getenv('CITOMNI_TEST_VENDOR');

	$missing = [];
	foreach ($names as $name) {
		if ($vendor === '' || !\is_file($vendor . '/' . $name . '/composer.json')) {
			$missing[] = $name;
		}
	}

	if ($missing === []) {
		return;
	}

	$reason = $vendor === ''
		? "set CITOMNI_TEST_VENDOR to a directory that holds the packages as <vendor>/<name>, such as an app's vendor/."
		: 'not found in ' . $vendor . '.';

	skip(suiteName(), 'Needs ' . \implode(', ', $missing) . '; ' . $reason);
	done();
}


/**
 * End the suite as failed unless CITOMNI_TEST_VENDOR holds a package with its test tools.
 *
 * The tools belong to the suite and not to the code under test, so a suite that lacks them fails
 * instead of being skipped. A suite calls this right after skipWithout(), which has checked that
 * the directory is there.
 *
 * @param  string  $name  Composer name, such as citomni/testing.
 * @return void
 */
function failWithout(string $name): void {
	$vendor = (string)\getenv('CITOMNI_TEST_VENDOR');

	if (!\is_file($vendor . '/' . $name . '/composer.json')) {
		test(suiteName(), static fn() => throw new CheckFailed('Needs ' . $name . ' for its test tools; not found in ' . $vendor . '.'));
		done();
	}
}


/**
 * Name the running suite as the runner's heading does.
 *
 * @return string  Such as notices/run.php.
 */
function suiteName(): string {
	// The main script is the suite.
	$script = \get_included_files()[0];

	return \basename(\dirname($script)) . '/' . \basename($script);
}


/**
 * Fail the current case unless the condition holds.
 *
 * @param  bool  $condition  Condition that must hold.
 * @param  string  $message  Reason reported when it does not.
 * @return void
 * @throws \CitOmni\DemoProvider\Tests\Support\CheckFailed  When the condition is false.
 */
function check(bool $condition, string $message): void {
	if (!$condition) {
		throw new CheckFailed($message);
	}
}


/**
 * Fail the current case unless the action throws the expected class.
 *
 * @param  string  $class  Expected exception class.
 * @param  \Closure  $action  Code that must throw.
 * @return \Throwable  The thrown exception, for further checks.
 * @throws \CitOmni\DemoProvider\Tests\Support\CheckFailed  When nothing or something else is thrown.
 */
function throws(string $class, \Closure $action): \Throwable {
	try {
		$action();
	} catch (CheckFailed $e) {
		throw $e;
	} catch (\Throwable $e) {
		check($e instanceof $class, 'Expected ' . $class . ', got ' . $e::class . ': ' . $e->getMessage());

		return $e;
	}

	throw new CheckFailed('Expected ' . $class . ', nothing was thrown');
}


/**
 * Collapse a multi-line message to one line.
 *
 * @param  string  $text
 * @return string
 */
function oneLine(string $text): string {
	return \trim((string)\preg_replace('/\s*\R\s*/', ' | ', $text));
}
