<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Service\ExportService;
use OCA\NextWiki\Service\PublicService;
use PHPUnit\Framework\TestCase;

class ExportTest extends TestCase {
	public function testPageFilesAndPrefixes(): void {
		$this->assertSame('index.html', ExportService::pageFile('Home.md', 'Home.md'));
		$this->assertSame('Engineering/Onboarding/index.html', ExportService::pageFile('Engineering/Onboarding.md', 'Home.md'));
		$this->assertSame('./', ExportService::rootPrefix('index.html'));
		$this->assertSame('../../', ExportService::rootPrefix('Engineering/Onboarding/index.html'));
	}

	public function testOnlyPublishedOptedInPagesAreExported(): void {
		$wiki = new Wiki();
		$wiki->setPublishDefault(Wiki::PUBLISH_OPT_IN);
		$page = new Page();
		$page->setPublishedRevId(3);
		$this->assertFalse(ExportService::isExported($wiki, $page));
		$page->setPublishFlag(1);
		$this->assertTrue(ExportService::isExported($wiki, $page));
		$wiki->setPublishDefault(Wiki::PUBLISH_ALL);
		$page->setPublishFlag(0);
		$this->assertFalse(ExportService::isExported($wiki, $page));
		$page->setPublishFlag(null);
		$this->assertTrue(ExportService::isExported($wiki, $page));
		$page->setPublishedRevId(null);
		$this->assertFalse(ExportService::isExported($wiki, $page));
	}

	public function testVisitorsSeeThePublishedPathUntilAMoveIsPublished(): void {
		$page = new Page();
		$page->setPath('New/Place.md');
		$page->setPublishedPath('Old/Place.md');
		$this->assertSame('Old/Place.md', PublicService::path($page));
		$this->assertSame(['Old/Place.md'], PublicService::visibleFiles([$page]));
	}
}
