<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\Transactions;
use OCA\NextWiki\Db\Revision;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Util\Frontmatter;
use OCA\NextWiki\Util\MarkdownRefs;
use OCA\NextWiki\Util\PathUtil;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;

/**
 * Keeps the page table (the metadata index) in step with the vault, and
 * records a revision for every content change.
 */
class IndexService {
	/** How long a deleted page can be reconnected to a re-uploaded copy. */
	private const RELINK_WINDOW = 600;
	private ICache $cache;

	public function __construct(
		private PageMapper $pages,
		private RevisionService $revisions,
		private WikiService $wikis,
		private ITimeFactory $time,
		private LoggerInterface $logger,
		ICacheFactory $cacheFactory,
		private Transactions $transactions,
	) {
		$this->cache = $cacheFactory->createDistributed('nextwiki');
	}

	/**
	 * Walks the whole wiki folder. Pages no longer present are marked deleted.
	 *
	 * @return array{pages: int, deleted: int}
	 */
	public function reindex(Wiki $wiki): array {
		$root = $this->wikis->rootFolder($wiki);
		$seen = [];
		$count = 0;
		foreach ($this->walk($root, '') as $relative => $node) {
			if (!$node instanceof File || !PathUtil::isMarkdown($relative)) {
				continue;
			}
			try {
				$page = $this->upsert($wiki, $node, $relative, $wiki->getOwnerId(), Revision::SOURCE_IMPORT, null);
				$seen[$page->getId()] = true;
				$count++;
			} catch (\Throwable $e) {
				$this->logger->warning('NextWiki could not index ' . $relative . ': ' . $e->getMessage(), ['exception' => $e]);
			}
		}
		$deleted = 0;
		foreach ($this->pages->findByWiki($wiki->getId()) as $page) {
			if (!isset($seen[$page->getId()])) {
				$this->markDeleted($page);
				$deleted++;
			}
		}
		$this->invalidateFiles($wiki);
		return ['pages' => $count, 'deleted' => $deleted];
	}

	/**
	 * Every markdown page path in the wiki folder, sorted, for indexing in
	 * chunks.
	 *
	 * @return list<string>
	 */
	public function markdownPaths(Wiki $wiki): array {
		$paths = [];
		foreach ($this->walk($this->wikis->rootFolder($wiki), '') as $relative => $node) {
			if ($node instanceof File && PathUtil::isMarkdown($relative)) {
				$paths[] = $relative;
			}
		}
		sort($paths);
		return $paths;
	}

	/**
	 * Indexes the given page paths; a file that fails is logged and skipped.
	 *
	 * @param list<string> $paths
	 * @return int how many were indexed
	 */
	public function indexPaths(Wiki $wiki, array $paths): int {
		$root = $this->wikis->rootFolder($wiki);
		$count = 0;
		foreach ($paths as $relative) {
			try {
				$node = $root->get($relative);
				if ($node instanceof File) {
					$this->upsert($wiki, $node, $relative, $wiki->getOwnerId(), Revision::SOURCE_IMPORT, null);
					$count++;
				}
			} catch (\Throwable $e) {
				$this->logger->warning('NextWiki could not index ' . $relative . ': ' . $e->getMessage(), ['exception' => $e]);
			}
		}
		return $count;
	}

	/**
	 * The last step of a chunked index: pages whose file is gone are marked
	 * deleted, and files that appeared without a page are indexed.
	 *
	 * @param list<string> $paths every page path in the folder now
	 * @return array{deleted: int, added: int}
	 */
	public function reconcile(Wiki $wiki, array $paths): array {
		$present = array_fill_keys($paths, true);
		$known = [];
		$deleted = 0;
		foreach ($this->pages->findByWiki($wiki->getId()) as $page) {
			if ($page->getDeletedAt() !== null) {
				continue;
			}
			if (isset($present[$page->getPath()])) {
				$known[$page->getPath()] = true;
			} else {
				$this->markDeleted($page);
				$deleted++;
			}
		}
		$missing = array_values(array_filter($paths, fn (string $path) => !isset($known[$path])));
		$added = $missing === [] ? 0 : $this->indexPaths($wiki, $missing);
		$this->invalidateFiles($wiki);
		return ['deleted' => $deleted, 'added' => $added];
	}

	/**
	 * Indexes one markdown file and records its content as a revision.
	 */
	public function upsert(Wiki $wiki, File $file, string $relative, ?string $author, string $source, ?string $message): Page {
		$content = $file->getContent();
		$hash = BlobStore::hash($content);
		$now = $this->time->getTime();

		$page = $this->pages->findByFileId($wiki->getId(), $file->getId());
		if ($page === null) {
			// A sync tool may rename by deleting and re-uploading.
			$candidates = $this->pages->findRecentlyDeletedByHash($wiki->getId(), $hash, $now - self::RELINK_WINDOW);
			$page = $candidates[0] ?? null;
		}
		if ($page === null) {
			$page = $this->pages->findByPath($wiki->getId(), $relative);
		}
		$isNew = $page === null;
		if ($page === null) {
			$page = new Page();
			$page->setWikiId($wiki->getId());
		}

		$page->setFileId($file->getId());
		$page->setPath($relative);
		$page->setDeletedAt(null);
		$this->applyMetadata($page, $relative, $content);
		$page->setContentHash($hash);
		$page->setSize($file->getSize());
		$page->setMtime($file->getMTime());
		$page->setUpdatedAt($now);
		// The page and its revision are written together, so a failure can't
		// leave a page with no revision to publish.
		$page = $this->transactions->run(function () use ($page, $isNew, $content, $author, $source, $message): Page {
			$page = $isNew ? $this->pages->insert($page) : $this->pages->update($page);
			$revision = $this->revisions->record($page, $content, $author, $source, $message);
			if ($page->getHeadRevId() !== $revision->getId()) {
				$page->setHeadRevId($revision->getId());
				$page = $this->pages->update($page);
			}
			return $page;
		});
		if ($isNew) {
			$this->invalidateFiles($wiki);
		}
		return $page;
	}

	/**
	 * @return list<Page>
	 */
	public function pages(Wiki $wiki): array {
		return $this->pages->findByWiki($wiki->getId());
	}

	public function markDeleted(Page $page): void {
		if ($page->getDeletedAt() !== null) {
			return;
		}
		$page->setDeletedAt($this->time->getTime());
		$this->pages->update($page);
	}

	public function markDeletedByPath(Wiki $wiki, string $relative): void {
		$page = $this->pages->findByPath($wiki->getId(), $relative);
		if ($page !== null) {
			$this->markDeleted($page);
		}
		$this->invalidateFiles($wiki);
	}

	/**
	 * Marks every page inside a deleted folder as deleted.
	 */
	public function markFolderDeleted(Wiki $wiki, string $relativeFolder): void {
		$prefix = $relativeFolder === '' ? '' : rtrim($relativeFolder, '/') . '/';
		foreach ($this->pages->findByWiki($wiki->getId()) as $page) {
			if ($prefix === '' || str_starts_with($page->getPath(), $prefix)) {
				$this->markDeleted($page);
			}
		}
		$this->invalidateFiles($wiki);
	}

	/**
	 * Updates paths after a move inside the wiki, keeping page identity.
	 */
	public function moved(Wiki $wiki, string $from, string $to): void {
		foreach ($this->pages->findByWiki($wiki->getId()) as $page) {
			$path = $page->getPath();
			if ($path === $from) {
				$newPath = $to;
			} elseif (str_starts_with($path, $from . '/')) {
				$newPath = $to . substr($path, strlen($from));
			} else {
				continue;
			}
			if (!PathUtil::isMarkdown($newPath) || PathUtil::isIgnored($newPath)) {
				$this->markDeleted($page);
				continue;
			}
			$page->setPath($newPath);
			$page->setName(PathUtil::pageName($newPath));
			$props = Frontmatter::parse($page->getFrontmatter());
			$page->setTitle($this->title($props, $newPath));
			$page->setUpdatedAt($this->time->getTime());
			$this->pages->update($page);
		}
		$this->invalidateFiles($wiki);
	}

	/**
	 * Every non-ignored file path in the wiki (pages and attachments), used to
	 * resolve links. Cached briefly; writes that add or remove files clear it.
	 *
	 * @return list<string>
	 */
	public function files(Wiki $wiki): array {
		$key = 'files-' . $wiki->getId();
		$cached = $this->cache->get($key);
		if (is_array($cached)) {
			return $cached;
		}
		$paths = [];
		foreach ($this->walk($this->wikis->rootFolder($wiki), '') as $relative => $node) {
			if ($node instanceof File) {
				$paths[] = $relative;
			}
		}
		sort($paths);
		$this->cache->set($key, $paths, 120);
		return $paths;
	}

	public function invalidateFiles(Wiki $wiki): void {
		$this->cache->remove('files-' . $wiki->getId());
	}

	private function applyMetadata(Page $page, string $relative, string $content): void {
		$split = Frontmatter::split($content);
		$props = Frontmatter::parse($split['raw']);
		$tags = array_merge(
			array_map(fn ($t) => ltrim($t, '#'), Frontmatter::stringList($props, 'tags')),
			array_map(fn ($t) => ltrim($t, '#'), Frontmatter::stringList($props, 'tag')),
			MarkdownRefs::inlineTags($split['body'])
		);
		$unique = [];
		foreach ($tags as $tag) {
			if ($tag !== '') {
				$unique[mb_strtolower($tag)] = $tag;
			}
		}
		$page->setName(PathUtil::pageName($relative));
		$page->setTitle($this->title($props, $relative));
		$page->setFrontmatter($split['raw']);
		$page->setTags(json_encode(array_values($unique)) ?: '[]');
		$page->setLinks(json_encode(MarkdownRefs::links($split['body'])) ?: '[]');
	}

	/**
	 * @param array<string, mixed> $props
	 */
	private function title(array $props, string $relative): string {
		$title = $props['title'] ?? null;
		if (is_string($title) && trim($title) !== '') {
			return mb_substr(trim($title), 0, 255);
		}
		return mb_substr(PathUtil::pageName($relative), 0, 255);
	}

	/**
	 * @return \Generator<string, \OCP\Files\Node>
	 */
	private function walk(Folder $folder, string $prefix): \Generator {
		foreach ($folder->getDirectoryListing() as $node) {
			$relative = $prefix === '' ? $node->getName() : $prefix . '/' . $node->getName();
			if (PathUtil::isIgnored($relative)) {
				continue;
			}
			if ($node instanceof Folder) {
				yield from $this->walk($node, $relative);
			} else {
				yield $relative => $node;
			}
		}
	}
}
