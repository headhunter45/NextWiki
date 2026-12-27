<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Service\PublicService;
use OCA\NextWiki\Service\PublishService;
use PHPUnit\Framework\TestCase;

/**
 * Leak prevention: which pages and files anonymous visitors may see.
 */
class PublicVisibilityTest extends TestCase {
	private function wiki(bool $enabled = true, ?string $slug = 'docs', string $default = Wiki::PUBLISH_OPT_IN): Wiki {
		$wiki = new Wiki();
		$wiki->setPublicEnabled($enabled ? 1 : 0);
		$wiki->setPublicSlug($slug);
		$wiki->setPublishDefault($default);
		return $wiki;
	}

	private function page(string $path, ?int $publishedRev, ?int $flag, array $manifest = [], int $publishedAt = 100): Page {
		$page = new Page();
		$page->setPath($path);
		$page->setPublishedRevId($publishedRev);
		$page->setPublishFlag($flag);
		$page->setPublishedAt($publishedAt);
		$page->setPublishedManifest(json_encode($manifest));
		return $page;
	}

	public function testOptInNeedsPublishTrue(): void {
		$wiki = $this->wiki();
		$this->assertTrue(PublishService::isPublic($wiki, $this->page('a.md', 1, 1)));
		$this->assertFalse(PublishService::isPublic($wiki, $this->page('b.md', 1, null)));
		$this->assertFalse(PublishService::isPublic($wiki, $this->page('c.md', 1, 0)));
	}

	public function testAllPublishesUnlessFalse(): void {
		$wiki = $this->wiki(default: Wiki::PUBLISH_ALL);
		$this->assertTrue(PublishService::isPublic($wiki, $this->page('a.md', 1, null)));
		$this->assertFalse(PublishService::isPublic($wiki, $this->page('b.md', 1, 0)));
	}

	public function testUnpublishedPagesAreNeverPublic(): void {
		$wiki = $this->wiki(default: Wiki::PUBLISH_ALL);
		// The flag of the working copy doesn't count: only a published revision does.
		$this->assertFalse(PublishService::isPublic($wiki, $this->page('draft.md', null, 1)));
	}

	public function testSiteSwitchAndSlugGateEverything(): void {
		$this->assertFalse(PublishService::isPublic($this->wiki(enabled: false), $this->page('a.md', 1, 1)));
		$this->assertFalse(PublishService::isPublic($this->wiki(slug: null), $this->page('a.md', 1, 1)));
		$this->assertFalse(PublishService::isPublic($this->wiki(slug: ''), $this->page('a.md', 1, 1)));
	}

	public function testVisibleFilesAreOnlyPublicPagesAndTheirManifests(): void {
		$pages = [
			$this->page('Guide.md', 1, 1, ['img/a.png' => ['hash' => str_repeat('a', 64), 'size' => 3, 'mime' => 'image/png']]),
			$this->page('FAQ.md', 2, 1),
		];
		$this->assertSame(['FAQ.md', 'Guide.md', 'img/a.png'], PublicService::visibleFiles($pages));
	}

	public function testAttachmentLookupUsesNewestPublishedCopy(): void {
		$old = $this->page('Old.md', 1, 1, ['img/a.png' => ['hash' => str_repeat('1', 64), 'size' => 1, 'mime' => 'image/png']], 100);
		$new = $this->page('New.md', 2, 1, ['img/a.png' => ['hash' => str_repeat('2', 64), 'size' => 2, 'mime' => 'image/png']], 200);
		$this->assertSame(str_repeat('2', 64), PublicService::findInManifests([$old, $new], 'img/a.png')['hash']);
		$this->assertNull(PublicService::findInManifests([$old, $new], 'img/secret.png'));
	}

	public function testBrokenManifestIsIgnored(): void {
		$page = $this->page('A.md', 1, 1);
		$page->setPublishedManifest('not json');
		$this->assertSame([], PublicService::manifest($page));
	}
}
