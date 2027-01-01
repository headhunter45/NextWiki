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
use OCA\NextWiki\Service\BlobStore;
use OCA\NextWiki\Service\NotFoundException;
use OCA\NextWiki\Service\PublicService;
use OCA\NextWiki\Service\RevisionService;
use OCA\NextWiki\Service\ShareLinkService;
use OCA\NextWiki\Service\WikiService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\Security\IHasher;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;

/**
 * Private share links: stored per wiki, found by token, with an optional
 * password and expiry, and showing only published pages in their folder.
 */
class ShareLinkTest extends TestCase {
	/** @var array<string, string|int> */
	private array $config = [];
	private int $now = 1_000_000;
	private Wiki $wiki;

	private function service(): ShareLinkService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn ($app, $key, $default) => (string)($this->config[$key] ?? $default));
		$appConfig->method('getValueInt')->willReturnCallback(fn ($app, $key, $default) => (int)($this->config[$key] ?? $default));
		$appConfig->method('setValueString')->willReturnCallback(function ($app, $key, $value) {
			$this->config[$key] = $value;
			return true;
		});
		$appConfig->method('setValueInt')->willReturnCallback(function ($app, $key, $value) {
			$this->config[$key] = $value;
			return true;
		});
		$appConfig->method('deleteKey')->willReturnCallback(function ($app, $key) {
			unset($this->config[$key]);
		});
		$random = $this->createMock(ISecureRandom::class);
		$counter = 0;
		$random->method('generate')->willReturnCallback(function () use (&$counter) {
			return str_pad((string)++$counter, 24, 'a', STR_PAD_LEFT);
		});
		$hasher = $this->createMock(IHasher::class);
		$hasher->method('hash')->willReturnCallback(fn ($p) => 'h:' . $p);
		$hasher->method('verify')->willReturnCallback(fn ($p, $h) => $h === 'h:' . $p);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn () => $this->now);
		$this->wiki = new Wiki();
		$this->wiki->setId(7);
		$wikis = $this->createMock(WikiService::class);
		$wikis->method('get')->willReturn($this->wiki);
		return new ShareLinkService($appConfig, $random, $hasher, $time, $wikis);
	}

	public function testCreatesAndFindsALinkWithAPassword(): void {
		$links = $this->service();
		$token = $links->create($this->wiki, '/Guides/', 'For the client', 'secret', null, 'tom');

		$found = $links->find($token);
		$this->assertSame('Guides', $found['link']['folder']);
		$this->assertTrue($links->checkPassword($found['link'], 'secret'));
		$this->assertFalse($links->checkPassword($found['link'], 'guess'));
		$listed = $links->list($this->wiki);
		$this->assertTrue($listed[0]['hasPassword']);
		$this->assertArrayNotHasKey('passwordHash', $listed[0]);
	}

	public function testExpiredAndRemovedLinksAreNotFound(): void {
		$links = $this->service();
		$expiring = $links->create($this->wiki, '', '', null, $this->now + 60, 'tom');
		$removed = $links->create($this->wiki, '', '', null, null, 'tom');
		$links->delete($this->wiki, $removed);
		$this->now += 61;

		foreach ([$expiring, $removed, 'not-a-token'] as $token) {
			try {
				$links->find($token);
				$this->fail('Found ' . $token);
			} catch (NotFoundException) {
				$this->addToAssertionCount(1);
			}
		}
		$this->assertTrue($links->list($this->wiki)[0]['expired']);
	}

	public function testRefusesAnExpiryInThePast(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->create(new Wiki(), '', '', null, $this->now - 1, 'tom');
	}

	public function testShowsOnlyPublishedPagesInTheFolder(): void {
		$pages = [];
		foreach (['Guides/Setup.md', 'Guides/Deep/More.md', 'GuidesOld.md', 'Home.md'] as $i => $path) {
			$page = new Page();
			$page->setId($i + 1);
			$page->setPath($path);
			$page->setPublishedRevId(10 + $i);
			$pages[] = $page;
		}
		$mapper = $this->createMock(PageMapper::class);
		$mapper->method('findPublishedByWiki')->willReturn($pages);
		$public = new PublicService($mapper, $this->createMock(RevisionService::class), $this->createMock(BlobStore::class));
		$wiki = new Wiki();
		$wiki->setId(7);

		$shown = array_map(fn (Page $p) => $p->getPath(), $public->linkPages($wiki, 'Guides'));
		$this->assertSame(['Guides/Setup.md', 'Guides/Deep/More.md'], $shown);
		$this->assertCount(4, $public->linkPages($wiki, ''));
	}
}
