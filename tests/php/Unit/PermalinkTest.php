<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Service\ExportService;
use OCA\NextWiki\Service\NotFoundException;
use OCA\NextWiki\Service\PublicService;
use OCA\NextWiki\Util\Permalinks;
use PHPUnit\Framework\TestCase;

/**
 * `permalink` sets a page's public address and `aliases` redirect to it,
 * as in Obsidian Publish, from the published properties only.
 */
class PermalinkTest extends TestCase {
	private function page(string $path, string $frontmatter = ''): Page {
		$page = new Page();
		$page->setPath($path);
		$page->setPublishedPath($path);
		$page->setPublishedRevId(1);
		$page->setPublishedFrontmatter($frontmatter);
		return $page;
	}

	public function testCleansAddresses(): void {
		$this->assertSame('guides/setup', Permalinks::clean('/guides/setup/'));
		$this->assertSame('Über uns', Permalinks::clean('Über uns'));
		$this->assertNull(Permalinks::clean('../etc'));
		$this->assertNull(Permalinks::clean('a//b'));
		$this->assertNull(Permalinks::clean('_assets/site.css'));
		$this->assertNull(Permalinks::clean('<script>'));
		$this->assertNull(Permalinks::clean(42));
	}

	public function testResolvesByAddressPathAndAlias(): void {
		$setup = $this->page('Guides/Setup.md', "permalink: setup\naliases:\n  - install\n  - Old/Install Guide");
		$plain = $this->page('Notes/Plain.md');
		$pages = [$setup, $plain];

		$this->assertSame(['page' => $setup, 'address' => 'setup', 'redirect' => false], PublicService::resolve($pages, 'setup'));
		$this->assertTrue(PublicService::resolve($pages, 'Guides/Setup.md')['redirect']);
		$this->assertSame($setup, PublicService::resolve($pages, 'old/install guide')['page']);
		$this->assertSame(['page' => $plain, 'address' => 'Notes/Plain.md', 'redirect' => false], PublicService::resolve($pages, 'Notes/Plain.md'));
		$this->assertTrue(PublicService::resolve($pages, 'Notes/Plain')['redirect']);

		$this->expectException(NotFoundException::class);
		PublicService::resolve($pages, 'missing');
	}

	public function testListsRedirectsWithoutShadowingRealPages(): void {
		$pages = [
			$this->page('Guides/Setup.md', "permalink: setup\naliases: Notes/Plain"),
			$this->page('Notes/Plain.md'),
		];
		$this->assertSame(['Guides/Setup' => 'setup'], PublicService::redirects($pages));
	}

	public function testExportWritesPermalinkFoldersAndRedirectPages(): void {
		$this->assertSame('setup/index.html', ExportService::pageFile('Guides/Setup.md', 'Home.md', 'setup'));
		$this->assertSame('index.html', ExportService::pageFile('Home.md', 'Home.md', 'welcome'));
		$html = ExportService::redirectHtml('Guides/Setup/index.html', 'setup/index.html');
		$this->assertStringContainsString('url=../../setup/', $html);
	}
}
