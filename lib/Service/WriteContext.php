<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\Db\Revision;

/**
 * Tells the file listener where a write comes from. The editor sets this
 * around its own writes so the revision is tagged `web` (or `restore`) and
 * gets its message; every other write is `sync`.
 *
 * Static on purpose: the listener and the service may be different
 * instances, but they run in the same request.
 */
class WriteContext {
	private static ?string $source = null;
	private static ?string $message = null;

	public static function run(string $source, ?string $message, callable $fn): mixed {
		$previous = [self::$source, self::$message];
		self::$source = $source;
		self::$message = $message;
		try {
			return $fn();
		} finally {
			[self::$source, self::$message] = $previous;
		}
	}

	public static function source(): string {
		return self::$source ?? Revision::SOURCE_SYNC;
	}

	public static function message(): ?string {
		return self::$message;
	}
}
