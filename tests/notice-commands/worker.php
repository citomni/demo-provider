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
 * Worker of the notice commands suite, not a suite of its own: Runs one command of the app that the
 * suite has made, as bin/citomni of an app does. The Kernel takes over the error handler and ends
 * the process with the exit code of the command, so each command gets a process of its own.
 *
 * Usage:
 *   php tests/notice-commands/worker.php <app root> <command> [arguments]
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

require \dirname(__DIR__) . '/autoload.php';

[$script, $root] = $argv;

\define('CITOMNI_ENVIRONMENT', 'dev');
\define('CITOMNI_APP_PATH', $root);

\CitOmni\Cli\Kernel::run($root . '/config', [$script, ...\array_slice($argv, 2)]);
