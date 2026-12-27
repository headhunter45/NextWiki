<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Util\PathUtil;
use PHPUnit\Framework\TestCase;

class PathUtilTest extends TestCase {
	public function testRelative(): void {
		$this->assertSame('a/b.md', PathUtil::relative('/alice/files/Wiki', '/alice/files/Wiki/a/b.md'));
		$this->assertSame('', PathUtil::relative('/alice/files/Wiki/', '/alice/files/Wiki'));
		$this->assertNull(PathUtil::relative('/alice/files/Wiki', '/alice/files/Wiki2/a.md'));
	}

	public function testIgnoredPaths(): void {
		$this->assertTrue(PathUtil::isIgnored('.obsidian/app.json'));
		$this->assertTrue(PathUtil::isIgnored('notes/.trash/x.md'));
		$this->assertTrue(PathUtil::isIgnored('Page (conflicted copy 2026-12-27 101500).md'));
		$this->assertFalse(PathUtil::isIgnored('Engineering/Onboarding.md'));
		$this->assertFalse(PathUtil::isIgnored(''));
	}

	public function testConflictOriginal(): void {
		$this->assertSame('a/Page.md', PathUtil::conflictOriginal('a/Page (conflicted copy 2026-12-27 101500).md'));
		$this->assertNull(PathUtil::conflictOriginal('a/Page.md'));
	}

	public function testPageName(): void {
		$this->assertSame('Release process', PathUtil::pageName('Engineering/Release process.md'));
		$this->assertSame('image.png', PathUtil::pageName('image.png'));
	}

	public function testNormalize(): void {
		$this->assertSame('a/c.md', PathUtil::normalize('/a/b/../c.md'));
		$this->assertSame('a/b', PathUtil::normalize('a//./b/'));
	}

	public function testNormalizeRejectsEscapes(): void {
		$this->expectException(\InvalidArgumentException::class);
		PathUtil::normalize('../secret.md');
	}
}
