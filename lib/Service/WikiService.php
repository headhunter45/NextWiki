<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\Db\DraftMapper;
use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\RevisionMapper;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Db\WikiMapper;
use OCA\NextWiki\Util\PathUtil;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException as FilesNotFoundException;
use OCP\ICache;
use OCP\ICacheFactory;

/**
 * Wikis are folders that a user registered with the app. Registering never
 * changes the folder; unregistering removes the app's history and settings
 * but leaves every file in place.
 */
class WikiService {
	private const ROOTS_CACHE_KEY = 'roots';
	private ICache $cache;
	/** @var list<array{id: int, root: string}>|null */
	private ?array $roots = null;

	public function __construct(
		private WikiMapper $wikis,
		private PageMapper $pages,
		private RevisionMapper $revisions,
		private DraftMapper $drafts,
		private IRootFolder $rootFolder,
		private ITimeFactory $time,
		ICacheFactory $cacheFactory,
	) {
		$this->cache = $cacheFactory->createDistributed('nextwiki');
	}

	/**
	 * @return list<Wiki>
	 */
	public function listForUser(string $userId): array {
		return $this->wikis->findByOwner($userId);
	}

	/**
	 * @throws NotFoundException
	 */
	public function getForUser(int $id, string $userId): Wiki {
		try {
			$wiki = $this->wikis->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Wiki not found');
		}
		if ($wiki->getOwnerId() !== $userId) {
			throw new NotFoundException('Wiki not found');
		}
		return $wiki;
	}

	/**
	 * @throws NotFoundException
	 */
	public function get(int $id): Wiki {
		try {
			return $this->wikis->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Wiki not found');
		}
	}

	/**
	 * @throws NotFoundException
	 */
	public function getBySlug(string $slug): Wiki {
		try {
			$wiki = $this->wikis->findBySlug($slug);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Wiki not found');
		}
		if (!$wiki->isPublic()) {
			throw new NotFoundException('Wiki not found');
		}
		return $wiki;
	}

	/**
	 * Registers a folder (created when missing) as a wiki.
	 *
	 * @throws \InvalidArgumentException
	 */
	public function create(string $userId, string $path, ?string $title): Wiki {
		$path = PathUtil::normalize($path);
		if ($path === '') {
			throw new \InvalidArgumentException('Pick a folder inside your files, not the root');
		}
		$userFolder = $this->rootFolder->getUserFolder($userId);
		try {
			$folder = $userFolder->get($path);
		} catch (FilesNotFoundException) {
			$folder = $userFolder->newFolder($path);
		}
		if (!$folder instanceof Folder) {
			throw new \InvalidArgumentException('That path is a file, not a folder');
		}
		foreach ($this->wikis->findByRootFileId($folder->getId()) as $existing) {
			if ($existing->getOwnerId() === $userId) {
				throw new \InvalidArgumentException('This folder is already a wiki');
			}
		}

		$wiki = new Wiki();
		$wiki->setOwnerId($userId);
		$wiki->setRootFileId($folder->getId());
		$wiki->setRootPath($folder->getPath());
		$wiki->setTitle($title !== null && trim($title) !== '' ? trim($title) : $folder->getName());
		$wiki->setPublicEnabled(0);
		$wiki->setPublishDefault(Wiki::PUBLISH_OPT_IN);
		$wiki->setCreatedAt($this->time->getTime());
		$wiki = $this->wikis->insert($wiki);
		$this->invalidateRoots();
		return $wiki;
	}

	/**
	 * @param array{title?: string, homePage?: ?string, publicEnabled?: bool, publicSlug?: ?string, publishDefault?: string} $settings
	 * @throws \InvalidArgumentException
	 */
	public function update(Wiki $wiki, array $settings): Wiki {
		if (isset($settings['title']) && trim($settings['title']) !== '') {
			$wiki->setTitle(mb_substr(trim($settings['title']), 0, 255));
		}
		if (array_key_exists('homePage', $settings)) {
			$home = $settings['homePage'];
			$wiki->setHomePage($home === null || $home === '' ? null : PathUtil::normalize($home));
		}
		if (array_key_exists('publicSlug', $settings)) {
			$slug = $settings['publicSlug'];
			if ($slug === null || $slug === '') {
				$wiki->setPublicSlug(null);
			} else {
				$slug = strtolower(trim($slug));
				if (!preg_match('/^[a-z0-9][a-z0-9-]{1,62}$/', $slug)) {
					throw new \InvalidArgumentException('Use 2 to 63 lowercase letters, digits and dashes for the public address');
				}
				try {
					$other = $this->wikis->findBySlug($slug);
					if ($other->getId() !== $wiki->getId()) {
						throw new \InvalidArgumentException('That public address is already taken');
					}
				} catch (DoesNotExistException) {
				}
				$wiki->setPublicSlug($slug);
			}
		}
		if (array_key_exists('publicEnabled', $settings)) {
			$enabled = (bool)$settings['publicEnabled'];
			if ($enabled && ($wiki->getPublicSlug() === null || $wiki->getPublicSlug() === '')) {
				throw new \InvalidArgumentException('Set a public address before turning on the public site');
			}
			$wiki->setPublicEnabled($enabled ? 1 : 0);
		}
		if (isset($settings['publishDefault'])) {
			if (!in_array($settings['publishDefault'], [Wiki::PUBLISH_OPT_IN, Wiki::PUBLISH_ALL], true)) {
				throw new \InvalidArgumentException('Unknown publish default');
			}
			$wiki->setPublishDefault($settings['publishDefault']);
		}
		return $this->wikis->update($wiki);
	}

	/**
	 * Unregisters the wiki: removes history, drafts and settings. Files stay.
	 */
	public function delete(Wiki $wiki): void {
		$pageIds = array_map(fn ($p) => $p->getId(), $this->pages->findByWiki($wiki->getId(), true));
		$this->revisions->deleteByPageIds($pageIds);
		$this->drafts->deleteByPageIds($pageIds);
		$this->pages->deleteByWiki($wiki->getId());
		$this->wikis->delete($wiki);
		$this->invalidateRoots();
		// Blobs are shared by hash; orphaned ones are left for a later cleanup job.
	}

	/**
	 * @throws NotFoundException
	 */
	public function rootFolder(Wiki $wiki): Folder {
		$userFolder = $this->rootFolder->getUserFolder($wiki->getOwnerId());
		$node = $userFolder->getFirstNodeById($wiki->getRootFileId());
		if (!$node instanceof Folder) {
			throw new NotFoundException('The wiki folder no longer exists');
		}
		if ($node->getPath() !== $wiki->getRootPath()) {
			$wiki->setRootPath($node->getPath());
			$this->wikis->update($wiki);
			$this->invalidateRoots();
		}
		return $node;
	}

	/**
	 * Wikis whose folder contains the given absolute path, cheap enough to call
	 * on every file write in the instance.
	 *
	 * @return list<array{wiki: int, relative: string}>
	 */
	public function wikisForPath(string $absolutePath): array {
		$out = [];
		foreach ($this->roots() as $root) {
			$relative = PathUtil::relative($root['root'], $absolutePath);
			if ($relative !== null) {
				$out[] = ['wiki' => $root['id'], 'relative' => $relative];
			}
		}
		return $out;
	}

	/**
	 * Called when a folder moves: keeps root paths current.
	 */
	public function handleFolderMoved(int $fileId, string $newPath): void {
		$changed = false;
		foreach ($this->wikis->findByRootFileId($fileId) as $wiki) {
			$wiki->setRootPath($newPath);
			$this->wikis->update($wiki);
			$changed = true;
		}
		if ($changed) {
			$this->invalidateRoots();
		}
	}

	/**
	 * Any registered root at or below a moved folder needs its path refreshed.
	 */
	public function handleAncestorMoved(string $oldPath, string $newPath): void {
		$changed = false;
		foreach ($this->wikis->findAll() as $wiki) {
			$relative = PathUtil::relative($oldPath, $wiki->getRootPath());
			if ($relative !== null) {
				$wiki->setRootPath(rtrim($newPath . '/' . $relative, '/'));
				$this->wikis->update($wiki);
				$changed = true;
			}
		}
		if ($changed) {
			$this->invalidateRoots();
		}
	}

	/**
	 * @return list<array{id: int, root: string}>
	 */
	private function roots(): array {
		if ($this->roots !== null) {
			return $this->roots;
		}
		$cached = $this->cache->get(self::ROOTS_CACHE_KEY);
		if (is_array($cached)) {
			return $this->roots = $cached;
		}
		$roots = [];
		foreach ($this->wikis->findAll() as $wiki) {
			$roots[] = ['id' => $wiki->getId(), 'root' => $wiki->getRootPath()];
		}
		$this->cache->set(self::ROOTS_CACHE_KEY, $roots, 300);
		return $this->roots = $roots;
	}

	private function invalidateRoots(): void {
		$this->roots = null;
		$this->cache->remove(self::ROOTS_CACHE_KEY);
	}
}
