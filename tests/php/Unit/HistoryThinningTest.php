<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Db\Revision;
use OCA\NextWiki\Util\HistoryThinning;
use PHPUnit\Framework\TestCase;

/**
 * Thinning keeps the last week whole, one version a day for a month and
 * one a week after that, and never drops pinned, first or current versions.
 */
class HistoryThinningTest extends TestCase {
	private const DAY = 86400;
	private int $now = 1_800_000_000;

	private function rev(int $id, float $daysAgo, bool $pinned = false): Revision {
		$revision = new Revision();
		$revision->setId($id);
		$at = (int)($this->now - $daysAgo * self::DAY);
		$revision->setCreatedAt($at);
		$revision->setUpdatedAt($at);
		$revision->setPinned($pinned ? 1 : 0);
		return $revision;
	}

	public function testKeepsTheLastWeekWhole(): void {
		$revisions = [$this->rev(1, 6.9), $this->rev(2, 6.8), $this->rev(3, 1), $this->rev(4, 0.1)];
		$this->assertSame([], HistoryThinning::toDelete($revisions, 4, $this->now));
	}

	public function testKeepsTheLastVersionOfEachDayThenEachWeek(): void {
		// Day 10: two versions an hour apart. Around day 100: three in one week.
		$first = $this->rev(1, 400);
		$dayOld = $this->rev(2, 10.05);
		$dayNew = $this->rev(3, 10.01);
		$weekA = $this->rev(4, 100.0);
		$weekB = $this->rev(5, 100.1);
		$head = $this->rev(6, 0);
		$ids = HistoryThinning::toDelete([$first, $dayOld, $dayNew, $weekA, $weekB, $head], 6, $this->now);
		sort($ids);
		$this->assertSame([2, 5], $ids);
	}

	public function testNeverDropsPinnedFirstOrCurrentVersions(): void {
		$revisions = [$this->rev(1, 300), $this->rev(2, 200.0, true), $this->rev(3, 200.01), $this->rev(4, 200.02)];
		// 2, 3 and 4 share a week: 2 is pinned and 4 is current, so only 3 goes.
		$this->assertSame([3], HistoryThinning::toDelete($revisions, 4, $this->now));
	}
}
