<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Tests\Unit;

use OCA\NextWiki\Db\DraftMapper;
use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\RevisionMapper;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Db\WikiMapper;
use OCA\NextWiki\Service\WikiService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;

/**
 * A file is matched to its wiki by walking up folder IDs, so the same wiki is
 * found from the owner's path and from a share recipient's path.
 */
class WikiLookupTest extends TestCase {
	private function service(array $wikis, ?IRootFolder $root = null): WikiService {
		$mapper = $this->createMock(WikiMapper::class);
		$mapper->method('findAll')->willReturn($wikis);
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturn(null);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		return new WikiService(
			$mapper,
			$this->createMock(PageMapper::class),
			$this->createMock(RevisionMapper::class),
			$this->createMock(DraftMapper::class),
			$root ?? $this->createMock(IRootFolder::class),
			$this->createMock(ITimeFactory::class),
			$factory,
		);
	}

	private function wiki(int $id, int $rootFileId): Wiki {
		$wiki = new Wiki();
		$wiki->setId($id);
		$wiki->setRootFileId($rootFileId);
		return $wiki;
	}

	/**
	 * Builds a chain of nodes for a path, giving each folder the ID in $ids.
	 *
	 * @param array<string, int> $ids path => file ID
	 */
	private function node(string $path, array $ids): Node {
		$node = $this->createMock(Node::class);
		$node->method('getPath')->willReturn($path);
		$node->method('getName')->willReturn(basename($path));
		$node->method('getId')->willReturn($ids[$path] ?? 999);
		$parentPath = dirname($path);
		if ($parentPath !== $path && $parentPath !== '/') {
			$node->method('getParent')->willReturnCallback(fn () => $this->node($parentPath, $ids));
		}
		return $node;
	}

	public function testFindsWikiFromOwnerAndShareRecipientViews(): void {
		$service = $this->service([$this->wiki(7, 42)]);
		$owner = $this->node('/tom/files/Team Wiki/Engineering/Onboarding.md', ['/tom/files/Team Wiki' => 42]);
		$this->assertSame([['wiki' => 7, 'relative' => 'Engineering/Onboarding.md']], $service->wikisForNode($owner));

		$recipient = $this->node('/ana/files/Shared/Wiki/Engineering/Onboarding.md', ['/ana/files/Shared/Wiki' => 42]);
		$this->assertSame([['wiki' => 7, 'relative' => 'Engineering/Onboarding.md']], $service->wikisForNode($recipient));
	}

	public function testRootFolderItselfAndUnrelatedFiles(): void {
		$service = $this->service([$this->wiki(7, 42)]);
		$this->assertSame([['wiki' => 7, 'relative' => '']], $service->wikisForNode($this->node('/tom/files/W', ['/tom/files/W' => 42])));
		$this->assertSame([], $service->wikisForNode($this->node('/tom/files/Other/a.md', ['/tom/files/W' => 42])));
	}

	public function testNoWikisMeansNoWalk(): void {
		$service = $this->service([]);
		$node = $this->createMock(Node::class);
		$node->expects($this->never())->method('getParent');
		$this->assertSame([], $service->wikisForNode($node));
	}

	public function testAccessFollowsFolderPermissions(): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('isUpdateable')->willReturn(false);
		$folder->method('isCreatable')->willReturn(false);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getFirstNodeById')->willReturnMap([[42, $folder], [43, null]]);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($userFolder);
		$service = $this->service([], $root);
		$this->assertSame(WikiService::ACCESS_READ, $service->access($this->wiki(1, 42), 'ana'));
		$this->assertNull($service->access($this->wiki(2, 43), 'ana'));
	}
}
