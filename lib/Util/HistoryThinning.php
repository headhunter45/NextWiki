<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Util;

use OCA\NextWiki\Db\Revision;

/**
 * Which old revisions of a page to drop when a wiki thins its history,
 * in the spirit of Nextcloud's file versions:
 *
 * - everything from the last 7 days stays;
 * - from 7 to 30 days back, the last version of each day stays;
 * - older than that, the last version of each week stays.
 *
 * Pinned revisions (published, or named by someone), the page's first
 * revision and its current one always stay.
 */
final class HistoryThinning {
	public const KEEP_ALL_DAYS = 7;
	public const DAILY_DAYS = 30;

	/**
	 * @param list<Revision> $revisions the page's revisions, any order
	 * @return list<int> ids of the revisions to delete
	 */
	public static function toDelete(array $revisions, ?int $headId, int $now): array {
		if (count($revisions) < 3) {
			return [];
		}
		usort($revisions, fn (Revision $a, Revision $b) => [self::when($b), $b->getId()] <=> [self::when($a), $a->getId()]);
		$oldestId = $revisions[count($revisions) - 1]->getId();
		$seen = [];
		$delete = [];
		foreach ($revisions as $revision) {
			$age = $now - self::when($revision);
			$id = $revision->getId();
			if ($age < self::KEEP_ALL_DAYS * 86400) {
				continue;
			}
			// Newest first, so the first one seen in a bucket is its last version.
			$bucket = $age < self::DAILY_DAYS * 86400
				? 'd' . gmdate('Y-m-d', self::when($revision))
				: 'w' . gmdate('o-W', self::when($revision));
			if ($revision->isPinned() || $id === $headId || $id === $oldestId) {
				// Always kept, and it already stands for its day or week.
				$seen[$bucket] = true;
				continue;
			}
			if (isset($seen[$bucket])) {
				$delete[] = $id;
			} else {
				$seen[$bucket] = true;
			}
		}
		return $delete;
	}

	private static function when(Revision $revision): int {
		return max($revision->getUpdatedAt(), $revision->getCreatedAt());
	}
}
