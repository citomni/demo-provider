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

/*
 * Class loading of the suites and of the apps that they serve, not a suite of its own. A suite on
 * the real App requires this file and then tests/Support/cases.php. tests/bootstrap.php does so for
 * the suites with a double of App.
 *
 * Notes:
 * - Other packages load only from the directory in CITOMNI_TEST_VENDOR, which holds them as
 *   <vendor>/<name> like an app's vendor/.
 * - Composer's autoloader is never loaded: A package has no vendor/ to load it from, and it could
 *   load the kernel's App before a double is in place.
 */

\spl_autoload_register(static function (string $class): void {
	static $roots = null;
	if ($roots === null) {
		// Longest prefix first: CitOmni\DemoProvider\Tests\ is also under CitOmni\DemoProvider\.
		$roots = [
			'CitOmni\\DemoProvider\\Tests\\' => __DIR__ . '/',
			'CitOmni\\DemoProvider\\'        => __DIR__ . '/../src/',
		];

		$vendor = (string)\getenv('CITOMNI_TEST_VENDOR');
		if ($vendor !== '') {
			$roots += [
				'CitOmni\\Http\\'           => $vendor . '/citomni/http/src/',
				'CitOmni\\Infrastructure\\' => $vendor . '/citomni/infrastructure/src/',
				'CitOmni\\Kernel\\'         => $vendor . '/citomni/kernel/src/',
				'CitOmni\\Testing\\'        => $vendor . '/citomni/testing/src/',
			];
		}
	}

	foreach ($roots as $prefix => $dir) {
		if (\str_starts_with($class, $prefix)) {
			$file = $dir . \str_replace('\\', '/', \substr($class, \strlen($prefix))) . '.php';
			if (\is_file($file)) {
				require $file;
			}
			return;
		}
	}
});
