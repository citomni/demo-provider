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
 * Bootstrap of the suites with a double of App, not a suite of its own. A suite installs its CLI
 * guard and its error handler, then requires this file. A new suite runs on the real App instead,
 * with tests/autoload.php and tests/Support/cases.php.
 *
 * Notes:
 * - Shared by the suites and their worker processes.
 * - A suite whose cases use another package, citomni/kernel included, starts with skipWithout().
 * - App is the only kernel class with a double. Code under test that needs a member of App
 *   that the double lacks fails loudly. Extend the double, never the code under test.
 */


// -- 1. Class loading --------------------------------------------

require __DIR__ . '/autoload.php';


// -- 2. App double -----------------------------------------------
// Under the kernel's own class name, so the real base classes and any instanceof check on
// App accept it. The alias must exist before anything loads the kernel's App.

\class_alias(Support\Kernel\App::class, 'CitOmni\\Kernel\\App');


// -- 3. Case runner ----------------------------------------------

require __DIR__ . '/Support/cases.php';
