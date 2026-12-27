<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Util\LinkResolver;
use PHPUnit\Framework\TestCase;

class LinkResolverTest extends TestCase {
	private LinkResolver $resolver;

	protected function setUp(): void {
		$this->resolver = new LinkResolver([
			'Home.md',
			'Engineering/Onboarding.md',
			'Engineering/Notes/Onboarding.md',
			'Sales/Onboarding.md',
			'diagram.png',
			'Engineering/diagram.png',
			'Projects/Alpha/Plan.md',
			'Archive/Old/Alpha/Plan.md',
			'Some Page.md',
		]);
	}

	public function testExactPathFromRoot(): void {
		$this->assertSame('Sales/Onboarding.md', $this->resolver->resolve('Sales/Onboarding'));
	}

	public function testRelativeToNote(): void {
		$this->assertSame('Engineering/diagram.png', $this->resolver->resolve('diagram.png', 'Engineering/Onboarding.md'));
		$this->assertSame('Engineering/Notes/Onboarding.md', $this->resolver->resolve('Notes/Onboarding', 'Engineering/Onboarding.md'));
	}

	public function testShortestMatchingPath(): void {
		$this->assertSame('Projects/Alpha/Plan.md', $this->resolver->resolve('Alpha/Plan', 'Home.md'));
		$this->assertSame('diagram.png', $this->resolver->resolve('diagram.png', 'Sales/Onboarding.md'));
	}

	public function testCaseInsensitiveAndHeadings(): void {
		$this->assertSame('Home.md', $this->resolver->resolve('home#Intro'));
		$this->assertSame('Some Page.md', $this->resolver->resolve('Some Page.md'));
	}

	public function testMissingAndSameNote(): void {
		$this->assertNull($this->resolver->resolve('Nope'));
		$this->assertNull($this->resolver->resolve('#Heading'));
	}
}
