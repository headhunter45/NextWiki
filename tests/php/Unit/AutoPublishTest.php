<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Service\AutoPublisher;
use OCA\NextWiki\Service\PublishService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Wikis with auto-publish on publish each change as it is saved.
 */
class AutoPublishTest extends TestCase {
	private function wiki(bool $on): Wiki {
		$wiki = new Wiki();
		$wiki->setId(3);
		$wiki->setOwnerId('tom');
		$wiki->setSettingsArray(['autoPublish' => $on]);
		return $wiki;
	}

	private function page(string $path, ?int $published, int $head, ?int $deletedAt = null): Page {
		$page = new Page();
		$page->setPath($path);
		$page->setPublishedPath($published === null ? null : $path);
		$page->setPublishedRevId($published);
		$page->setHeadRevId($head);
		$page->setDeletedAt($deletedAt);
		return $page;
	}

	public function testPublishesAChangedPageOnlyWhenTurnedOn(): void {
		$publisher = $this->createMock(PublishService::class);
		$page = $this->page('Notes/A.md', 1, 2);
		$publisher->expects($this->once())->method('publish')->with($this->anything(), $page, null, 'Published on save', 'anna');
		$auto = new AutoPublisher($publisher, $this->createMock(PageMapper::class), $this->createMock(LoggerInterface::class));

		$auto->changed($this->wiki(false), $page, 'anna');
		$auto->changed($this->wiki(true), $page, 'anna');
		$auto->changed($this->wiki(true), $this->page('Notes/B.md', 5, 5), 'anna');
	}

	public function testPublishesDeletesAndMovesUnderAPath(): void {
		$deleted = $this->page('Notes/Old.md', 4, 4, 100);
		$moved = $this->page('Notes/Sub/Moved.md', 6, 6);
		$moved->setPublishedPath('Elsewhere/Moved.md');
		$outside = $this->page('Other/C.md', 1, 2);
		$pages = $this->createMock(PageMapper::class);
		$pages->method('findByWiki')->willReturn([$deleted, $moved, $outside]);
		$publisher = $this->createMock(PublishService::class);
		$published = [];
		$publisher->method('publish')->willReturnCallback(function ($wiki, Page $page) use (&$published) {
			$published[] = $page->getPath();
			return $page;
		});
		$auto = new AutoPublisher($publisher, $pages, $this->createMock(LoggerInterface::class));

		$auto->changedUnder($this->wiki(true), 'Notes', null);

		$this->assertSame(['Notes/Old.md', 'Notes/Sub/Moved.md'], $published);
	}

	public function testASaveStillWorksWhenPublishingFails(): void {
		$publisher = $this->createMock(PublishService::class);
		$publisher->method('publish')->willThrowException(new \RuntimeException('no revision'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$auto = new AutoPublisher($publisher, $this->createMock(PageMapper::class), $logger);

		$auto->changed($this->wiki(true), $this->page('A.md', null, 1), null);
	}
}
