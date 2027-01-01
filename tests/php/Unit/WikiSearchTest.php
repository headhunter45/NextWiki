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
use OCA\NextWiki\Search\WikiSearchProvider;
use OCA\NextWiki\Service\WikiService;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Search\ISearchQuery;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Nextcloud search finds wiki pages: editors the pages as they are,
 * readers only published pages, each linking to the page in the wiki.
 */
class WikiSearchTest extends TestCase {
	private PageMapper&MockObject $pages;

	private function provider(): WikiSearchProvider {
		$edit = new Wiki();
		$edit->setId(1);
		$edit->setTitle('Plan B');
		$read = new Wiki();
		$read->setId(2);
		$read->setTitle('Handbook');
		$wikis = $this->createMock(WikiService::class);
		$wikis->method('listForUser')->willReturn([$edit->withAccess('edit'), $read->withAccess('read')]);
		$this->pages = $this->createMock(PageMapper::class);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturn('/index.php/apps/nextwiki/');
		$urls->method('imagePath')->willReturn('/apps/nextwiki/img/app-dark.svg');
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		return new WikiSearchProvider($wikis, $this->pages, $urls, $l10n);
	}

	private function query(string $term, int $limit = 5, int $cursor = 0): ISearchQuery {
		$query = $this->createMock(ISearchQuery::class);
		$query->method('getTerm')->willReturn($term);
		$query->method('getLimit')->willReturn($limit);
		$query->method('getCursor')->willReturn($cursor);
		return $query;
	}

	private function page(int $id, int $wikiId, string $path, string $title, ?string $publishedPath = null, ?string $publishedTitle = null): Page {
		$page = new Page();
		$page->setId($id);
		$page->setWikiId($wikiId);
		$page->setPath($path);
		$page->setTitle($title);
		$page->setPublishedPath($publishedPath);
		$page->setPublishedTitle($publishedTitle);
		return $page;
	}

	private function user(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('tom');
		return $user;
	}

	public function testEditorsSearchWorkingPagesAndReadersPublishedOnes(): void {
		$provider = $this->provider();
		$this->pages->expects($this->once())->method('search')->with([1], [2], 'town', 5, 0)->willReturn([
			$this->page(10, 1, 'Scenes/Old Town.md', 'Old Town'),
			$this->page(11, 2, 'Guides/Town hall.md', 'Town hall draft', 'Guides/Town hall.md', 'Town hall'),
		]);
		$entries = $provider->search($this->user(), $this->query('town'))->jsonSerialize()['entries'];
		$this->assertSame('Old Town', $entries[0]->jsonSerialize()['title']);
		$this->assertSame('Plan B · Scenes/Old Town.md', $entries[0]->jsonSerialize()['subline']);
		$this->assertSame('/index.php/apps/nextwiki/w/1/Scenes/Old%20Town.md', $entries[0]->jsonSerialize()['resourceUrl']);
		// A reader sees the published title, not the draft one.
		$this->assertSame('Town hall', $entries[1]->jsonSerialize()['title']);
	}

	public function testPagesOnWithACursorWhenThereMayBeMore(): void {
		$provider = $this->provider();
		$this->pages->method('search')->willReturn([$this->page(1, 1, 'a.md', 'A'), $this->page(2, 1, 'b.md', 'B')]);
		$result = $provider->search($this->user(), $this->query('a', 2, 4))->jsonSerialize();
		$this->assertTrue($result['isPaginated']);
		$this->assertSame(6, $result['cursor']);
	}
}
