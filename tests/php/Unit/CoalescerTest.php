<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Db\Revision;
use OCA\NextWiki\Util\Coalescer;
use PHPUnit\Framework\TestCase;

class CoalescerTest extends TestCase {
	private function head(string $source = Revision::SOURCE_SYNC, ?string $author = 'alice', int $updatedAt = 1000, int $pinned = 0): Revision {
		$rev = new Revision();
		$rev->setSource($source);
		$rev->setAuthorId($author);
		$rev->setUpdatedAt($updatedAt);
		$rev->setPinned($pinned);
		return $rev;
	}

	public function testCoalescesSyncBurstFromSameAuthor(): void {
		$this->assertTrue(Coalescer::shouldCoalesce($this->head(), 'alice', Revision::SOURCE_SYNC, 1300));
	}

	public function testNewRevisionAfterWindow(): void {
		$this->assertFalse(Coalescer::shouldCoalesce($this->head(), 'alice', Revision::SOURCE_SYNC, 1000 + 601));
	}

	public function testNeverFoldsPinnedRevisions(): void {
		$this->assertFalse(Coalescer::shouldCoalesce($this->head(pinned: 1), 'alice', Revision::SOURCE_SYNC, 1001));
	}

	public function testNeverFoldsEditorSaves(): void {
		$this->assertFalse(Coalescer::shouldCoalesce($this->head(), 'alice', Revision::SOURCE_WEB, 1001));
		$this->assertFalse(Coalescer::shouldCoalesce($this->head(Revision::SOURCE_WEB), 'alice', Revision::SOURCE_SYNC, 1001));
	}

	public function testDifferentAuthor(): void {
		$this->assertFalse(Coalescer::shouldCoalesce($this->head(), 'bob', Revision::SOURCE_SYNC, 1001));
	}

	public function testNoHead(): void {
		$this->assertFalse(Coalescer::shouldCoalesce(null, 'alice', Revision::SOURCE_SYNC, 1001));
	}
}
