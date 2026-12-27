<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Service\PublishService;
use OCA\NextWiki\Util\MarkdownRefs;
use PHPUnit\Framework\TestCase;

class PendingChangeTest extends TestCase {
	private function page(?int $head, ?int $published, string $path = 'A.md', ?string $publishedPath = null, ?int $deletedAt = null): Page {
		$page = new Page();
		$page->setPath($path);
		$page->setHeadRevId($head);
		$page->setPublishedRevId($published);
		$page->setPublishedPath($publishedPath ?? ($published !== null ? $path : null));
		$page->setDeletedAt($deletedAt);
		return $page;
	}

	public function testKinds(): void {
		$this->assertSame('new', $this->page(1, null)->pendingChange());
		$this->assertSame('edited', $this->page(2, 1)->pendingChange());
		$this->assertNull($this->page(2, 2)->pendingChange());
		$this->assertSame('moved', $this->page(2, 2, 'B.md', 'A.md')->pendingChange());
		$this->assertSame('deleted', $this->page(2, 2, 'A.md', null, 100)->pendingChange());
		$this->assertNull($this->page(2, null, 'A.md', null, 100)->pendingChange());
	}

	public function testMovedPageCountsAsUnpublishedChange(): void {
		$data = $this->page(2, 2, 'B.md', 'A.md')->jsonSerialize();
		$this->assertTrue($data['unpublishedChanges']);
		$this->assertSame('A.md', $data['publishedPath']);
	}

	public function testDataSources(): void {
		$yaml = "source: data/items.csv\nviews:\n  - type: table\n    source: \"data/game.json#items\"\nfilters: x\nsource: notes.md\n";
		$this->assertSame(['data/items.csv', 'data/game.json'], PublishService::dataSources($yaml));
	}

	public function testBaseBlocks(): void {
		$body = "Intro\n\n```base\nsource: a.csv\n```\n\n```js\nsource: b.csv\n```\n";
		$this->assertSame(["source: a.csv\n"], MarkdownRefs::baseBlocks($body));
	}
}
