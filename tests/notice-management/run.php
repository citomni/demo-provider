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

/*
 * Isolated suite for the ids that NoticeManagementController takes from its routes. The cases send
 * requests over HTTP to an app with the real App, the real Registries and no database.
 *
 * Usage:
 *   php tests/notice-management/run.php
 *
 * Notes:
 * - Needs citomni/http, citomni/infrastructure and citomni/kernel in CITOMNI_TEST_VENDOR, and is
 *   skipped without them. Without citomni/testing there, it fails.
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

skipWithout('citomni/http', 'citomni/infrastructure', 'citomni/kernel');
failWithout('citomni/testing');

$app = new TestApp(TempDir::create('demo_provider_notice_management') . '/app', [
	\CitOmni\Infrastructure\Boot\Registry::class,
	\CitOmni\DemoProvider\Boot\Registry::class,
], [
	'locale'        => ['language' => 'en'],
	'demo_provider' => ['notices' => ['management_enabled' => true]],
]);
$server = $app->serve(\dirname(__DIR__) . '/autoload.php');


test('A post to end a notice answers 404 when its id is no positive int, before it checks the CSRF token', function () use ($app, $server): void {
	foreach (['0', '07', '9223372036854775808', '99999999999999999999'] as $id) {
		$status = $server->request('POST', '/notice/' . $id . '/expire')['status'];
		check($status === 404, $id . ' was answered with ' . $status);
	}

	// A post without a token goes back to the page, so these ids have passed the check.
	foreach (['7', '9223372036854775807'] as $id) {
		$answer = $server->request('POST', '/notice/' . $id . '/expire');
		check($answer['status'] === 303 && \str_ends_with($answer['headers']['location'] ?? '', '/notices/manage.html'), $id . ' was answered with ' . $answer['status'] . ' ' . ($answer['headers']['location'] ?? ''));
	}

	$errors = $app->errors();
	check($errors === [], 'Logged: ' . \implode(' | ', $errors));
});

done();
