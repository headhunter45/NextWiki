<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\Revision;
use OCA\NextWiki\Db\RevisionMapper;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Service\BlobStore;
use OCA\NextWiki\Service\HistoryRetention;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;

/**
 * Thinning removes old versions, keeps the history chain linked, and frees
 * text only when nothing else uses it.
 */
class HistoryRetentionTest extends TestCase {
	public function testThinsRelinksAndFreesUnusedText(): void {
		$now = 1_800_000_000;
		$make = function (int $id, ?int $parent, float $daysAgo, string $hash) use ($now): Revision {
			$r = new Revision();
			$r->setId($id);
			$r->setParentId($parent);
			$r->setCreatedAt((int)($now - $daysAgo * 86400));
			$r->setUpdatedAt((int)($now - $daysAgo * 86400));
			$r->setBlobHash($hash);
			return $r;
		};
		$revisions = [
			$make(4, 3, 0, 'h4'),
			$make(3, 2, 100.0, 'h3'),
			$make(2, 1, 100.1, 'h2'), // same week as 3, so it goes
			$make(1, null, 400, 'h1'),
		];
		$page = new Page();
		$page->setId(9);
		$page->setHeadRevId(4);
		$pages = $this->createMock(PageMapper::class);
		$pages->method('findByWiki')->willReturn([$page]);
		$pages->method('manifestsMention')->willReturn(false);
		$mapper = $this->createMock(RevisionMapper::class);
		$mapper->method('findAllByPage')->willReturn($revisions);
		$mapper->method('usesBlob')->willReturn(false);
		$mapper->expects($this->once())->method('deleteIds')->with([2]);
		$updated = [];
		$mapper->method('update')->willReturnCallback(function (Revision $r) use (&$updated) {
			$updated[$r->getId()] = $r->getParentId();
			return $r;
		});
		$blobs = $this->createMock(BlobStore::class);
		$blobs->expects($this->once())->method('delete')->with('h2');
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn($now);
		$wiki = new Wiki();
		$wiki->setId(1);
		$wiki->setSettingsArray(['historyRetention' => 'thin']);

		$removed = (new HistoryRetention($pages, $mapper, $blobs, $time))->thin($wiki);

		$this->assertSame(1, $removed);
		$this->assertSame([3 => 1], $updated);
	}

	public function testDoesNothingWhenKeepingEveryVersion(): void {
		$pages = $this->createMock(PageMapper::class);
		$pages->expects($this->never())->method('findByWiki');
		$retention = new HistoryRetention($pages, $this->createMock(RevisionMapper::class), $this->createMock(BlobStore::class), $this->createMock(ITimeFactory::class));
		$this->assertSame(0, $retention->thin(new Wiki()));
	}
}
