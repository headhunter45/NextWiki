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
use OCP\Files\Node;
use OCP\Files\NotFoundException as FilesNotFoundException;
use OCP\ICache;
use OCP\ICacheFactory;

/**
 * Wikis are folders that a user registered with the app. Registering never
 * changes the folder; unregistering removes the app's history and settings
 * but leaves every file in place.
 *
 * Access comes from Nextcloud itself: anyone who can see the wiki folder (as
 * its owner, through a share or through a Team folder) can read the wiki, and
 * anyone who can change files in it can edit and publish. Files are found by
 * ID, never by the creator's path, because every user sees a shared folder at
 * their own path and a Team folder sits in no one's home.
 */
class WikiService {
	public const ACCESS_EDIT = 'edit';
	public const ACCESS_READ = 'read';
	private const ROOTS_CACHE_KEY = 'root-ids';
	/** Folder depth limit when looking for a wiki above a file. */
	private const MAX_DEPTH = 64;
	private ICache $cache;
	/** @var array<int, list<int>>|null root file ID => wiki IDs */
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
	 * Every wiki the user can see, each tagged with their access level.
	 *
	 * @return list<Wiki>
	 */
	public function listForUser(string $userId): array {
		$out = [];
		foreach ($this->wikis->findAll() as $wiki) {
			$access = $this->access($wiki, $userId);
			if ($access !== null) {
				$out[] = $wiki->withAccess($access);
			}
		}
		return $out;
	}

	/**
	 * @throws NotFoundException when the wiki doesn't exist or the user can't see its folder
	 */
	public function getForUser(int $id, string $userId): Wiki {
		try {
			$wiki = $this->wikis->find($id);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Wiki not found');
		}
		$access = $this->access($wiki, $userId);
		if ($access === null) {
			throw new NotFoundException('Wiki not found');
		}
		return $wiki->withAccess($access);
	}

	/**
	 * The user's access to the wiki folder: edit, read, or null for none.
	 */
	public function access(Wiki $wiki, string $userId): ?string {
		try {
			$node = $this->rootFolder->getUserFolder($userId)->getFirstNodeById($wiki->getRootFileId());
		} catch (\Throwable) {
			return null;
		}
		if (!$node instanceof Folder) {
			return null;
		}
		return $node->isUpdateable() && $node->isCreatable() ? self::ACCESS_EDIT : self::ACCESS_READ;
	}

	/**
	 * @throws ForbiddenException when the user may only read the wiki
	 */
	public function requireEditor(Wiki $wiki, string $userId): void {
		$access = $wiki->getAccess() ?? $this->access($wiki, $userId);
		if ($access !== self::ACCESS_EDIT) {
			throw new ForbiddenException('You can read this wiki but not change it');
		}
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
		if ($this->wikis->findByRootFileId($folder->getId()) !== []) {
			throw new \InvalidArgumentException('This folder is already a wiki');
		}
		if (!$folder->isUpdateable() || !$folder->isCreatable()) {
			throw new \InvalidArgumentException('You need permission to change files in a folder to make it a wiki');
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
		return $wiki->withAccess(self::ACCESS_EDIT);
	}

	/**
	 * @param array{autoPublish?: bool, historyRetention?: string, title?: string, homePage?: ?string, publicEnabled?: bool, publicSlug?: ?string, publishDefault?: string, folderNotes?: string, exportFolder?: ?string, propertyFiles?: list<string>} $settings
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
		$stored = $wiki->getSettingsArray();
		if (isset($settings['folderNotes'])) {
			if (!in_array($settings['folderNotes'], [Wiki::FOLDER_NOTES_BESIDE, Wiki::FOLDER_NOTES_INSIDE], true)) {
				throw new \InvalidArgumentException('Folder notes go beside or inside their folder');
			}
			$stored['folderNotes'] = $settings['folderNotes'];
		}
		if (array_key_exists('exportFolder', $settings)) {
			$folder = $settings['exportFolder'];
			$stored['exportFolder'] = $folder === null || trim($folder) === '' ? null : PathUtil::normalize($folder);
		}
		if (isset($settings['historyRetention'])) {
			if (!in_array($settings['historyRetention'], [HistoryRetention::KEEP_ALL, HistoryRetention::THIN], true)) {
				throw new \InvalidArgumentException('Unknown history setting');
			}
			$stored['historyRetention'] = $settings['historyRetention'];
		}
		if (array_key_exists('autoPublish', $settings)) {
			$stored['autoPublish'] = (bool)$settings['autoPublish'];
		}
		if (isset($settings['propertyFiles'])) {
			$files = [];
			foreach ($settings['propertyFiles'] as $file) {
				$file = PathUtil::normalize($file);
				if ($file !== '' && preg_match('/\.(csv|json)$/i', $file) === 1) {
					$files[] = $file;
				}
			}
			$stored['propertyFiles'] = array_values(array_unique($files));
		}
		$wiki->setSettingsArray($stored);
		return $this->wikis->update($wiki);
	}

	/**
	 * Records that an editor approved this exact version of a script.
	 */
	public function approveScript(Wiki $wiki, string $path, string $hash): Wiki {
		$settings = $wiki->getSettingsArray();
		$approved = is_array($settings['approvedScripts'] ?? null) ? $settings['approvedScripts'] : [];
		$approved[$path] = $hash;
		$settings['approvedScripts'] = $approved;
		$wiki->setSettingsArray($settings);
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
	 * The wiki folder as the given user sees it, so writes carry that user's
	 * permissions and authorship. Without a user (background jobs, indexing),
	 * the folder is read through its creator, or through any user who has it
	 * when the creator no longer does.
	 *
	 * @throws NotFoundException
	 */
	public function rootFolder(Wiki $wiki, ?string $userId = null): Folder {
		$node = null;
		try {
			$node = $this->rootFolder->getUserFolder($userId ?? $wiki->getOwnerId())->getFirstNodeById($wiki->getRootFileId());
		} catch (\Throwable) {
		}
		if ($node === null && $userId === null) {
			$node = $this->rootFolder->getFirstNodeById($wiki->getRootFileId());
		}
		if (!$node instanceof Folder) {
			throw new NotFoundException('The wiki folder no longer exists');
		}
		if ($userId === null && $node->getPath() !== $wiki->getRootPath()) {
			$wiki->setRootPath($node->getPath());
			$this->wikis->update($wiki);
		}
		return $node;
	}

	/**
	 * Wikis whose folder contains the node, found by walking up its parent
	 * folders and comparing file IDs. This works whichever user's view the
	 * node comes from: the owner's, a share recipient's or a Team folder's.
	 * Cheap enough to call on every file write in the instance, because it
	 * returns at once when no wiki exists.
	 *
	 * @return list<array{wiki: int, relative: string}>
	 */
	public function wikisForNode(Node $node): array {
		$roots = $this->roots();
		if ($roots === []) {
			return [];
		}
		$out = [];
		$segments = [];
		$current = $node;
		for ($depth = 0; $depth < self::MAX_DEPTH; $depth++) {
			$id = null;
			try {
				$id = $current->getId();
			} catch (\Throwable) {
			}
			if ($id !== null && isset($roots[$id])) {
				$relative = implode('/', array_reverse($segments));
				foreach ($roots[$id] as $wikiId) {
					$out[] = ['wiki' => $wikiId, 'relative' => $relative];
				}
			}
			$path = $current->getPath();
			if (substr_count(trim($path, '/'), '/') < 2) {
				break; // reached /user/files or above
			}
			$segments[] = $current->getName();
			try {
				$parent = $current->getParent();
			} catch (\Throwable) {
				break;
			}
			if ($parent->getPath() === $path) {
				break;
			}
			$current = $parent;
		}
		return $out;
	}

	/**
	 * @return array<int, list<int>> root file ID => wiki IDs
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
			$roots[$wiki->getRootFileId()][] = $wiki->getId();
		}
		$this->cache->set(self::ROOTS_CACHE_KEY, $roots, 300);
		return $this->roots = $roots;
	}

	private function invalidateRoots(): void {
		$this->roots = null;
		$this->cache->remove(self::ROOTS_CACHE_KEY);
	}
}
