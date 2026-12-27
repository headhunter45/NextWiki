<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Util\Frontmatter;
use PHPUnit\Framework\TestCase;

class FrontmatterTest extends TestCase {
	public function testSplitsFrontmatterFromBody(): void {
		$split = Frontmatter::split("---\ntitle: Hello\n---\n# Body\n");
		$this->assertSame('title: Hello', $split['raw']);
		$this->assertSame("# Body\n", $split['body']);
	}

	public function testNoFrontmatter(): void {
		$split = Frontmatter::split("# Just a page\n---\nnot frontmatter\n");
		$this->assertNull($split['raw']);
		$this->assertSame("# Just a page\n---\nnot frontmatter\n", $split['body']);
	}

	public function testUnclosedFrontmatterIsBody(): void {
		$split = Frontmatter::split("---\ntitle: x\n");
		$this->assertNull($split['raw']);
	}

	public function testParsesObsidianPropertyTypes(): void {
		$props = Frontmatter::parse(<<<YAML
title: "Release: process"
count: 3
ratio: 0.5
done: true
draft: false
empty:
nothing: null
date: 2026-12-27
tags:
  - one
  - "two words"
aliases: [Old name, 'Other']
# a comment
quote: 'it''s fine'
YAML);
		$this->assertSame('Release: process', $props['title']);
		$this->assertSame(3, $props['count']);
		$this->assertSame(0.5, $props['ratio']);
		$this->assertTrue($props['done']);
		$this->assertFalse($props['draft']);
		$this->assertNull($props['empty']);
		$this->assertNull($props['nothing']);
		$this->assertSame('2026-12-27', $props['date']);
		$this->assertSame(['one', 'two words'], $props['tags']);
		$this->assertSame(['Old name', 'Other'], $props['aliases']);
		$this->assertSame("it's fine", $props['quote']);
	}

	public function testSkipsNestedMaps(): void {
		$props = Frontmatter::parse("nested:\n  key: value\ntitle: After");
		$this->assertArrayNotHasKey('nested', $props);
		$this->assertSame('After', $props['title']);
	}

	public function testPublishFlag(): void {
		$this->assertTrue(Frontmatter::publishFlag(['publish' => true]));
		$this->assertFalse(Frontmatter::publishFlag(['publish' => false]));
		$this->assertTrue(Frontmatter::publishFlag(['publish' => 'yes']));
		$this->assertNull(Frontmatter::publishFlag([]));
		$this->assertNull(Frontmatter::publishFlag(['publish' => 'maybe']));
	}

	public function testStringList(): void {
		$this->assertSame(['a', 'b'], Frontmatter::stringList(['tags' => 'a, b'], 'tags'));
		$this->assertSame(['a'], Frontmatter::stringList(['tags' => ['a', null]], 'tags'));
		$this->assertSame([], Frontmatter::stringList([], 'tags'));
	}
}
