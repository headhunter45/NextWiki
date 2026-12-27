<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Util;

use OCA\NextWiki\Db\Revision;

/**
 * Decides whether a write should update the latest revision instead of adding
 * a new one. Obsidian autosaves every couple of seconds, so a burst of writes
 * from the same person through sync becomes one revision. Editor saves,
 * restores and pinned (published) revisions are never folded together.
 */
class Coalescer {
	public const DEFAULT_WINDOW = 600;

	public static function shouldCoalesce(?Revision $head, ?string $author, string $source, int $now, int $window = self::DEFAULT_WINDOW): bool {
		if ($head === null || $head->isPinned()) {
			return false;
		}
		if ($source !== Revision::SOURCE_SYNC || $head->getSource() !== Revision::SOURCE_SYNC) {
			return false;
		}
		if ($head->getAuthorId() !== $author) {
			return false;
		}
		return ($now - $head->getUpdatedAt()) <= $window;
	}
}
