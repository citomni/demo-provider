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

namespace CitOmni\DemoProvider\Util;


/**
 * Moment: Util that writes a stored moment for a program.
 *
 * A datetime column returns a moment in UTC without saying so, and a program outside the app
 * cannot know that. Moment gives every JSON answer the same form, which does say so. Showing a
 * moment to a person, in the local time of the app, belongs to the templates and the Commands.
 *
 * Rules:
 * - Pure: Every result depends only on the arguments, never on PHP's timezone.
 */
class Moment {

	/** Format of a datetime column. */
	private const COLUMN_FORMAT = 'Y-m-d H:i:s';


	/**
	 * Write a stored moment in ISO 8601, with the Z that stands for UTC.
	 *
	 * Typical usage:
	 *   $row['ends_at'] = Moment::iso($notice['ends_at']);
	 *
	 * @param  string|null  $stored  Moment in UTC, as a datetime column returns it.
	 * @return string|null  Such as 2026-12-24T07:00:00Z; null for null.
	 * @throws \InvalidArgumentException  When $stored is no datetime.
	 */
	public static function iso(?string $stored): ?string {
		if ($stored === null) {
			return null;
		}

		$moment = \DateTimeImmutable::createFromFormat('!' . self::COLUMN_FORMAT, $stored, new \DateTimeZone('UTC'));

		// PHP makes 2 March of 30 February, and only warns about it.
		if ($moment === false || \DateTimeImmutable::getLastErrors() !== false) {
			throw new \InvalidArgumentException('Not a datetime in UTC, such as 2026-12-24 07:00:00: ' . $stored);
		}

		return $moment->format('Y-m-d\TH:i:s\Z');
	}


}
