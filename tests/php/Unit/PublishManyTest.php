<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\Revision;
use OCA\NextWiki\Db\Transactions;
use OCA\NextWiki\Db\RevisionMapper;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Service\BlobStore;
use OCA\NextWiki\Service\IndexService;
use OCA\NextWiki\Service\PublishService;
use OCA\NextWiki\Service\RevisionService;
use OCA\NextWiki\Service\WikiService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Publishing many pages shares the slow parts: the file list, the wiki
 * folder and attachments linked from several pages are each fetched once,
 * and pages are written in a few transactions rather than one at a time.
 */
class PublishManyTest extends TestCase {
	private Transactions&MockObject $db;
	private int $rolledBack = 0;
	private IndexService&MockObject $index;
	private WikiService&MockObject $wikis;
	private BlobStore&MockObject $blobs;
	private File&MockObject $image;
	private ?int $repairedHead = null;

	/**
	 * @param list<Page> $pages
	 */
	private function service(array $pages, ?callable $onUpdate = null): PublishService {
		$mapper = $this->createMock(PageMapper::class);
		$mapper->method('findByWiki')->willReturn($pages);
		$mapper->method('find')->willReturnCallback(function (int $id) {
			$page = new Page();
			$page->setId($id);
			$page->setHeadRevId($this->repairedHead);
			return $page;
		});
		$mapper->method('update')->willReturnCallback(function (Page $page) use ($onUpdate) {
			if ($onUpdate !== null) {
				$onUpdate($page);
			}
			return $page;
		});
		$revisions = $this->createMock(RevisionService::class);
		$revisions->method('head')->willReturnCallback(function (Page $page) {
			if ($page->getHeadRevId() === null) {
				return null;
			}
			$revision = new Revision();
			$revision->setId((int)$page->getHeadRevId());
			$revision->setPath($page->getPath());
			return $revision;
		});
		$revisions->method('content')->willReturn("# Page\n\n![[shared.png]]\n");
		$revisions->method('pin')->willReturnArgument(0);

		$this->index = $this->createMock(IndexService::class);
		$this->index->method('files')->willReturn(['shared.png', 'a.md', 'b.md']);
		$this->image = $this->createMock(File::class);
		$this->image->method('getSize')->willReturn(3);
		$this->image->method('getMimetype')->willReturn('image/png');
		$this->image->method('getContent')->willReturn('png');
		$root = $this->createMock(Folder::class);
		$root->method('get')->willReturn($this->image);
		$this->wikis = $this->createMock(WikiService::class);
		$this->wikis->method('rootFolder')->willReturn($root);
		$this->blobs = $this->createMock(BlobStore::class);
		$this->blobs->method('put')->willReturn(str_repeat('a', 64));
		$this->db = $this->createMock(Transactions::class);
		$this->db->method('run')->willReturnCallback(function (callable $work) {
			try {
				return $work();
			} catch (\Throwable $e) {
				$this->rolledBack++;
				throw $e;
			}
		});

		return new PublishService(
			$mapper,
			$revisions,
			$this->index,
			$this->wikis,
			$this->blobs,
			$this->createMock(ITimeFactory::class),
			$this->createMock(LoggerInterface::class),
			$this->db,
			$this->createMock(RevisionMapper::class),
		);
	}

	private function wiki(): Wiki {
		$wiki = new Wiki();
		$wiki->setId(1);
		return $wiki;
	}

	/**
	 * @return list<Page>
	 */
	private function pages(int $count): array {
		$out = [];
		for ($i = 1; $i <= $count; $i++) {
			$page = new Page();
			$page->setId($i);
			$page->setPath("p$i.md");
			$page->setHeadRevId(1000 + $i);
			$out[] = $page;
		}
		return $out;
	}

	public function testSharesTheFileListFolderAndAttachmentsAcrossPages(): void {
		$service = $this->service($this->pages(250));
		$this->index->expects($this->once())->method('files');
		$this->wikis->expects($this->once())->method('rootFolder');
		$this->image->expects($this->once())->method('getContent');
		$this->blobs->expects($this->once())->method('put');
		// 250 pages in chunks of 100: three transactions.
		$this->db->expects($this->exactly(3))->method('run');

		$ids = $service->publishMany($this->wiki(), range(1, 250), 'Import', 'tom');

		$this->assertCount(250, $ids);
	}

	public function testEveryPageStillGetsTheAttachmentInItsManifest(): void {
		$pages = $this->pages(3);
		$service = $this->service($pages);
		$service->publishMany($this->wiki(), [1, 2, 3], null, 'tom');
		foreach ($pages as $page) {
			$manifest = json_decode((string)$page->getPublishedManifest(), true);
			$this->assertSame(str_repeat('a', 64), $manifest['shared.png']['hash']);
		}
	}

	public function testOnlyPublishesTheChosenPendingPages(): void {
		$pages = $this->pages(3);
		$pages[2]->setPublishedRevId(1003); // Already published as it is.
		$service = $this->service($pages);
		$this->assertSame([1], $service->publishMany($this->wiki(), [1, 3], null, 'tom'));
	}

	public function testAnErrorUndoesOnlyItsOwnChunk(): void {
		$count = 0;
		$service = $this->service($this->pages(150), function () use (&$count) {
			if (++$count === 120) {
				throw new \RuntimeException('disk full');
			}
		});
		$this->db->expects($this->exactly(2))->method('run');
		try {
			$service->publishMany($this->wiki(), range(1, 150), null, 'tom');
			$this->fail('Expected the error to reach the caller');
		} catch (\RuntimeException $e) {
			$this->assertSame('disk full', $e->getMessage());
		}
		$this->assertSame(1, $this->rolledBack);
	}

	public function testRecordsAMissingRevisionFromTheFileAndPublishes(): void {
		$pages = $this->pages(2);
		$pages[1]->setHeadRevId(null); // Indexing failed after the page was stored.
		$this->repairedHead = 5002;
		$service = $this->service($pages);
		$this->index->expects($this->once())->method('upsert')->with($this->anything(), $this->image, 'p2.md', 'tom');
		$this->assertSame([1, 2], $service->publishMany($this->wiki(), [1, 2], null, 'tom'));
		$this->assertSame(5002, $pages[1]->getPublishedRevId());
	}

	public function testSkipsAPageItCannotRepairAndPublishesTheRest(): void {
		$pages = $this->pages(3);
		$pages[1]->setHeadRevId(null);
		$service = $this->service($pages);
		$this->index->method('upsert')->willThrowException(new \RuntimeException('unreadable'));
		$this->assertSame([1, 3], $service->publishMany($this->wiki(), [1, 2, 3], null, 'tom'));
		$this->assertNull($pages[1]->getPublishedRevId());
	}
}
