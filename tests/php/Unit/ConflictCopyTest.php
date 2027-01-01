<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\Revision;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Service\ConflictCopyService;
use OCA\NextWiki\Service\PageService;
use OCA\NextWiki\Service\RevisionService;
use OCA\NextWiki\Service\WikiService;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Finding and settling the conflicted copies the desktop client leaves
 * beside a page.
 */
class ConflictCopyTest extends TestCase {
	private Folder&MockObject $root;
	private PageService&MockObject $pages;
	private RevisionService&MockObject $revisions;

	private function service(): ConflictCopyService {
		$this->root = $this->createMock(Folder::class);
		$wikis = $this->createMock(WikiService::class);
		$wikis->method('rootFolder')->willReturn($this->root);
		$this->pages = $this->createMock(PageService::class);
		$this->revisions = $this->createMock(RevisionService::class);
		return new ConflictCopyService($wikis, $this->pages, $this->revisions);
	}

	private function page(): Page {
		$page = new Page();
		$page->setId(5);
		$page->setPath('Notes/Plan.md');
		$page->setHeadRevId(30);
		return $page;
	}

	private function file(string $name, int $mtime, string $content = ''): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getMTime')->willReturn($mtime);
		$file->method('getSize')->willReturn(strlen($content));
		$file->method('getContent')->willReturn($content);
		return $file;
	}

	public function testListsOnlyThePagesCopiesNewestFirst(): void {
		$service = $this->service();
		$folder = $this->createMock(Folder::class);
		$folder->method('getDirectoryListing')->willReturn([
			$this->file('Plan.md', 100),
			$this->file('Plan (conflicted copy 2027-01-01 101500).md', 200),
			$this->file('Other (conflicted copy 2027-01-01 101500).md', 300),
			$this->file('Plan (conflicted copy 2027-01-02 090000).md', 400),
		]);
		$this->root->method('get')->with('Notes')->willReturn($folder);

		$copies = $service->copies(new Wiki(), $this->page(), 'tom');

		$this->assertSame([
			'Notes/Plan (conflicted copy 2027-01-02 090000).md',
			'Notes/Plan (conflicted copy 2027-01-01 101500).md',
		], array_column($copies, 'path'));
	}

	public function testComparesWithTheLastVersionBeforeTheCopy(): void {
		$service = $this->service();
		$copy = 'Notes/Plan (conflicted copy 2027-01-01 101500).md';
		$this->root->method('get')->with($copy)->willReturn($this->file('x', 200, 'theirs'));
		$revisions = [];
		foreach ([[30, 300], [20, 150], [10, 50]] as [$id, $at]) {
			$revision = new Revision();
			$revision->setId($id);
			$revision->setCreatedAt($at);
			$revisions[] = $revision;
		}
		$this->revisions->method('history')->willReturn($revisions);
		$this->revisions->method('content')->willReturnCallback(fn (Revision $r) => 'rev' . $r->getId());

		$result = $service->compare(new Wiki(), $this->page(), $copy, 'tom');

		$this->assertSame('theirs', $result['content']);
		$this->assertSame('rev20', $result['base']);
	}

	public function testRefusesFilesThatAreNotThisPagesCopy(): void {
		$service = $this->service();
		$this->expectException(\InvalidArgumentException::class);
		$service->resolve(new Wiki(), $this->page(), 'Notes/Other (conflicted copy 2027-01-01 101500).md', null, null, 'tom');
	}

	public function testUsingTheCopySavesItThenTrashesTheCopy(): void {
		$service = $this->service();
		$copy = 'Notes/Plan (conflicted copy 2027-01-01 101500).md';
		$file = $this->file('x', 200, 'theirs');
		$file->method('isDeletable')->willReturn(true);
		$file->expects($this->once())->method('delete');
		$this->root->method('get')->willReturn($file);
		$page = $this->page();
		$this->pages->expects($this->once())->method('save')
			->with($this->anything(), $page, 'theirs', 'etag1', 'tom')
			->willReturn($page);

		$service->resolve(new Wiki(), $page, $copy, 'theirs', 'etag1', 'tom');
	}
}
