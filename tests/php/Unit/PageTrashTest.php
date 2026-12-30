<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Db\DraftMapper;
use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Service\IndexService;
use OCA\NextWiki\Service\PageService;
use OCA\NextWiki\Service\RevisionService;
use OCA\NextWiki\Service\WikiService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotPermittedException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Trashing a page deletes its file, marks the page deleted and drops the
 * drafts that can no longer be saved anywhere.
 */
class PageTrashTest extends TestCase {
	private IndexService&MockObject $index;
	private DraftMapper&MockObject $drafts;

	private function service(File $file): PageService {
		$root = $this->createMock(Folder::class);
		$root->method('getFirstNodeById')->willReturn($file);
		$wikis = $this->createMock(WikiService::class);
		$wikis->method('rootFolder')->willReturn($root);
		$this->index = $this->createMock(IndexService::class);
		$this->drafts = $this->createMock(DraftMapper::class);
		return new PageService(
			$this->createMock(PageMapper::class),
			$this->drafts,
			$wikis,
			$this->index,
			$this->createMock(RevisionService::class),
			$this->createMock(ITimeFactory::class),
		);
	}

	private function page(): Page {
		$page = new Page();
		$page->setId(5);
		$page->setFileId(42);
		$page->setPath('Notes/Old.md');
		return $page;
	}

	public function testDeletesTheFileAndMarksThePageDeleted(): void {
		$file = $this->createMock(File::class);
		$file->method('isDeletable')->willReturn(true);
		$file->expects($this->once())->method('delete');
		$service = $this->service($file);
		$page = $this->page();
		$this->index->expects($this->once())->method('markDeleted')->with($page);
		$this->drafts->expects($this->once())->method('deleteByPageIds')->with([5]);

		$this->assertSame($page, $service->trash(new Wiki(), $page, 'alice'));
	}

	public function testRefusesWhenTheFileCannotBeDeleted(): void {
		$file = $this->createMock(File::class);
		$file->method('isDeletable')->willReturn(false);
		$file->expects($this->never())->method('delete');
		$service = $this->service($file);
		$this->index->expects($this->never())->method('markDeleted');
		$this->drafts->expects($this->never())->method('deleteByPageIds');

		$this->expectException(NotPermittedException::class);
		$service->trash(new Wiki(), $this->page(), 'alice');
	}
}
