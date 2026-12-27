<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Util\MarkdownRefs;
use PHPUnit\Framework\TestCase;

class MarkdownRefsTest extends TestCase {
	public function testFindsWikilinksEmbedsAndMarkdownLinks(): void {
		$body = <<<MD
See [[Onboarding]] and [[Release process|the release]].
![[diagram.png|300]]
![[Other note#Heading]]
[Docs](Some%20Page.md) and ![img](attachments/pic.jpg)
[external](https://example.com) [anchor](#top)
| table | [[Tabled\|alias]] |
MD;
		$links = MarkdownRefs::links($body);
		$this->assertSame([
			['target' => 'Onboarding', 'embed' => false],
			['target' => 'Release process', 'embed' => false],
			['target' => 'diagram.png', 'embed' => true],
			['target' => 'Other note#Heading', 'embed' => true],
			['target' => 'Tabled', 'embed' => false],
			['target' => 'Some Page.md', 'embed' => false],
			['target' => 'attachments/pic.jpg', 'embed' => true],
		], $links);
	}

	public function testIgnoresCodeAndComments(): void {
		$body = "```\n[[InCode]]\n```\n`[[Inline]]` %%[[Hidden]]%%\n%%\n[[Block hidden]]\n%%\n[[Real]]";
		$this->assertSame([['target' => 'Real', 'embed' => false]], MarkdownRefs::links($body));
	}

	public function testInlineTags(): void {
		$body = "Text #project/alpha and #todo, not #123 or [[Page#Heading]] or https://x.y/#frag\n```\n#incode\n```";
		$this->assertSame(['project/alpha', 'todo'], MarkdownRefs::inlineTags($body));
	}

	public function testTargetFile(): void {
		$this->assertSame('Page', MarkdownRefs::targetFile('Page#Heading|alias'));
		$this->assertSame('Page', MarkdownRefs::targetFile('Page#^block'));
		$this->assertSame('', MarkdownRefs::targetFile('#Heading'));
	}
}
