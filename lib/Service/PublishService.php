<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\RevisionMapper;
use OCA\NextWiki\Db\Revision;
use OCA\NextWiki\Db\Transactions;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Util\Frontmatter;
use OCA\NextWiki\Util\LinkResolver;
use OCA\NextWiki\Util\MarkdownRefs;
use OCA\NextWiki\Util\PathUtil;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use Psr\Log\LoggerInterface;

/**
 * Publishing pins a revision and records exactly which attachment bytes the
 * page used at that moment (the attachment manifest), so the published page
 * keeps showing them even if the vault copies change later.
 */
class PublishService {
	/** Attachments above this size are not copied into the blob store. */
	public const MAX_ATTACHMENT_BYTES = 50 * 1024 * 1024;

	/** Pages published per database transaction by publishMany. */
	public const BATCH_SIZE = 100;

	/**
	 * Shared work while publishMany runs: the link resolver, the wiki folder
	 * and the attachments already stored, so a file linked from many pages is
	 * read and stored once.
	 *
	 * @var array{resolver: ?LinkResolver, root: ?Folder, attachments: array<string, array{hash: string, size: int, mime: string, sources: list<string>}|false>}|null
	 */
	private ?array $batch = null;

	public function __construct(
		private PageMapper $pages,
		private RevisionService $revisions,
		private IndexService $index,
		private WikiService $wikis,
		private BlobStore $blobs,
		private ITimeFactory $time,
		private LoggerInterface $logger,
		private Transactions $transactions,
		private RevisionMapper $revisionMapper,
	) {
	}

	/**
	 * Publishes the page as it stands, or the given revision. For a page whose
	 * file was deleted, publishing means publishing the deletion: the page
	 * leaves the published wiki.
	 */
	public function publish(Wiki $wiki, Page $page, ?Revision $revision, ?string $message, string $userId): Page {
		if ($page->getDeletedAt() !== null && $revision === null) {
			return $this->unpublish($page);
		}
		// publishMany repairs missing revisions before its transactions start.
		$revision ??= $this->revisions->head($page) ?? ($this->batch === null ? $this->recordMissingRevision($wiki, $page, $userId) : null);
		if ($revision === null) {
			throw new NotFoundException('The page has no revision to publish yet');
		}
		$content = $this->revisions->content($revision);
		$split = Frontmatter::split($content);
		$props = Frontmatter::parse($split['raw']);
		$flag = Frontmatter::publishFlag($props);
		$title = is_string($props['title'] ?? null) && trim((string)$props['title']) !== ''
			? mb_substr(trim((string)$props['title']), 0, 255)
			: mb_substr(PathUtil::pageName($revision->getPath()), 0, 255);

		$this->revisions->pin($revision, $message);

		$page->setPublishedRevId($revision->getId());
		$page->setPublishedAt($this->time->getTime());
		$page->setPublishedBy($userId);
		$page->setPublishedPath($page->getPath());
		$page->setPublishedTitle($title);
		$page->setPublishedFrontmatter($split['raw']);
		$page->setPublishFlag($flag === null ? null : ($flag ? 1 : 0));
		$page->setPublishedManifest(json_encode($this->buildManifest($wiki, $revision->getPath(), $split['body']), JSON_UNESCAPED_SLASHES) ?: '{}');
		return $this->pages->update($page);
	}

	public function unpublish(Page $page): Page {
		$page->setPublishedRevId(null);
		$page->setPublishedAt(null);
		$page->setPublishedBy(null);
		$page->setPublishedPath(null);
		$page->setPublishedTitle(null);
		$page->setPublishedFrontmatter(null);
		$page->setPublishFlag(null);
		$page->setPublishedManifest(null);
		return $this->pages->update($page);
	}

	/**
	 * Every page whose published state differs from its working state: new,
	 * edited, moved or deleted. This is the Changes to publish list.
	 *
	 * @return list<array{page: Page, change: string, source?: ?string}>
	 */
	public function pending(Wiki $wiki): array {
		$out = [];
		foreach ($this->pages->findByWiki($wiki->getId(), true) as $page) {
			$change = $page->pendingChange();
			if ($change !== null) {
				$out[] = ['page' => $page, 'change' => $change];
			}
		}
		usort($out, fn ($a, $b) => strcmp($a['page']->getPath(), $b['page']->getPath()));
		// Say where each change came from, so edits made in Obsidian or the
		// Files app are easy to tell from the wiki editor's.
		$heads = array_values(array_filter(array_map(fn ($item) => $item['page']->getHeadRevId(), $out)));
		$sources = $heads === [] ? [] : $this->revisionMapper->sourcesByIds($heads);
		foreach ($out as &$item) {
			$item['source'] = $sources[(int)$item['page']->getHeadRevId()] ?? null;
		}
		unset($item);
		return $out;
	}

	/**
	 * Publishes several pending changes at once with one message. The link
	 * resolver, the wiki folder and stored attachments are shared across the
	 * pages, and pages are written in transactions of BATCH_SIZE, so a few
	 * thousand changes don't mean a few thousand of each.
	 *
	 * @param list<int> $pageIds
	 * @return list<int> ids of the pages published
	 */
	public function publishMany(Wiki $wiki, array $pageIds, ?string $message, string $userId): array {
		$wanted = array_fill_keys($pageIds, true);
		$todo = [];
		foreach ($this->pages->findByWiki($wiki->getId(), true) as $page) {
			if (isset($wanted[$page->getId()]) && $page->pendingChange() !== null) {
				$todo[] = $page;
			}
		}
		$done = [];
		$this->batch = ['resolver' => null, 'root' => null, 'attachments' => []];
		try {
			// Outside the publish transactions, so a failed repair can't undo a chunk.
			foreach ($todo as $page) {
				if ($page->getHeadRevId() === null && $page->getDeletedAt() === null) {
					$this->recordMissingRevision($wiki, $page, $userId);
				}
			}
			foreach (array_chunk($todo, self::BATCH_SIZE) as $chunk) {
				try {
					$ids = $this->transactions->run(function () use ($chunk, $wiki, $message, $userId): array {
						$ids = [];
						foreach ($chunk as $page) {
							try {
								$this->publish($wiki, $page, null, $message, $userId);
								$ids[] = $page->getId();
							} catch (NotFoundException $e) {
								// Nothing of this page was written yet: skip it and publish the rest.
								$this->logger->warning('NextWiki skipped ' . $page->getPath() . ' while publishing: ' . $e->getMessage());
							}
						}
						return $ids;
					});
				} catch (\Throwable $e) {
					// Earlier chunks stay published; this one was undone.
					$this->logger->warning('NextWiki published ' . count($done) . ' of ' . count($todo) . ' pages before an error', ['exception' => $e]);
					throw $e;
				}
				array_push($done, ...$ids);
			}
		} finally {
			$this->batch = null;
		}
		return $done;
	}

	/**
	 * Whether a published page is visible on the wiki's public site.
	 */
	public static function isPublic(Wiki $wiki, Page $page): bool {
		if (!$wiki->isPublic() || $page->getPublishedRevId() === null) {
			return false;
		}
		$flag = $page->getPublishFlag();
		if ($flag !== null) {
			return $flag === 1;
		}
		return $wiki->getPublishDefault() === Wiki::PUBLISH_ALL;
	}

	/**
	 * Maps every non-markdown file the page links or embeds to the hash of its
	 * current bytes.
	 *
	 * @return array<string, array{hash: string, size: int, mime: string}>
	 */
	private function buildManifest(Wiki $wiki, string $pagePath, string $body): array {
		$links = MarkdownRefs::links($body);
		$sources = self::dataSources(implode("\n", MarkdownRefs::baseBlocks($body)));
		if ($links === [] && $sources === []) {
			return [];
		}
		$resolver = $this->batch['resolver'] ?? new LinkResolver($this->index->files($wiki));
		$root = $this->batch['root'] ?? $this->wikis->rootFolder($wiki);
		if ($this->batch !== null) {
			$this->batch['resolver'] = $resolver;
			$this->batch['root'] = $root;
		}
		$manifest = [];
		$queue = [];
		foreach ($links as $link) {
			$queue[] = $link['target'];
		}
		foreach ($sources as $source) {
			$queue[] = $source;
		}
		$hasBase = $sources !== [] || MarkdownRefs::baseBlocks($body) !== [];
		foreach ($links as $link) {
			$hasBase = $hasBase || str_ends_with(strtolower(MarkdownRefs::targetFile($link['target'])), '.base');
		}
		if ($hasBase) {
			// Property files feed every base, so a page with a base pins them too.
			foreach ($wiki->getSettingsArray()['propertyFiles'] as $file) {
				$queue[] = (string)$file;
			}
		}
		// A queue, because a .base file can name data files of its own.
		for ($i = 0; $i < count($queue) && $i < 500; $i++) {
			$path = $resolver->resolve($queue[$i], $pagePath);
			if ($path === null || PathUtil::isMarkdown($path) || isset($manifest[$path])) {
				continue;
			}
			$stored = $this->storeAttachment($root, $path);
			if ($stored === false) {
				continue;
			}
			$manifest[$path] = ['hash' => $stored['hash'], 'size' => $stored['size'], 'mime' => $stored['mime']];
			foreach ($stored['sources'] as $source) {
				$queue[] = $source;
			}
		}
		return $manifest;
	}

	/**
	 * A page can end up without a revision if indexing failed after the page
	 * was stored. Its file is still there, so record it now rather than
	 * refuse to publish.
	 */
	private function recordMissingRevision(Wiki $wiki, Page $page, string $userId): ?Revision {
		try {
			$root = $this->batch['root'] ?? $this->wikis->rootFolder($wiki);
			$file = $root->get($page->getPath());
			if (!$file instanceof File) {
				return null;
			}
			$this->index->upsert($wiki, $file, $page->getPath(), $userId, Revision::SOURCE_IMPORT, null);
			$fresh = $this->pages->find($page->getId());
			$page->setHeadRevId($fresh->getHeadRevId());
			return $this->revisions->head($page);
		} catch (\Throwable $e) {
			$this->logger->warning('NextWiki could not record a revision for ' . $page->getPath() . ' while publishing: ' . $e->getMessage(), ['exception' => $e]);
			return null;
		}
	}

	/**
	 * Copies one attachment into the blob store, once per publishMany.
	 *
	 * @return array{hash: string, size: int, mime: string, sources: list<string>}|false
	 *                                                                                  false when the file is missing, too large or unreadable
	 */
	/**
	 * The buffers and textures a .gltf file loads, as wiki paths, so the
	 * published model shows with them. Embedded (data:) and absolute URIs
	 * are left out, and so are paths that leave the wiki.
	 *
	 * @return list<string>
	 */
	public static function gltfSources(string $path, string $json): array {
		$data = json_decode($json, true);
		if (!is_array($data)) {
			return [];
		}
		$dir = PathUtil::dirname($path);
		$out = [];
		foreach (['buffers', 'images'] as $key) {
			foreach ((array)($data[$key] ?? []) as $entry) {
				$uri = is_array($entry) && isset($entry['uri']) && is_string($entry['uri']) ? $entry['uri'] : '';
				if ($uri === '' || preg_match('#^[a-z][a-z0-9+.-]*:#i', $uri) === 1 || str_starts_with($uri, '/')) {
					continue;
				}
				try {
					$out[] = PathUtil::normalize(($dir === '' ? '' : $dir . '/') . rawurldecode($uri));
				} catch (\InvalidArgumentException) {
					continue;
				}
			}
		}
		return array_values(array_unique($out));
	}

	private function storeAttachment(Folder $root, string $path): array|false {
		if ($this->batch !== null && array_key_exists($path, $this->batch['attachments'])) {
			return $this->batch['attachments'][$path];
		}
		$stored = false;
		try {
			$node = $root->get($path);
			if ($node instanceof File && $node->getSize() <= self::MAX_ATTACHMENT_BYTES) {
				$bytes = $node->getContent();
				$stored = [
					'hash' => $this->blobs->put($bytes),
					'size' => (int)$node->getSize(),
					'mime' => $node->getMimetype(),
					'sources' => match (true) {
						str_ends_with(strtolower($path), '.base') => self::dataSources($bytes),
						str_ends_with(strtolower($path), '.gltf') => self::gltfSources($path, $bytes),
						default => [],
					},
				];
			}
		} catch (\Throwable $e) {
			$this->logger->info('NextWiki skipped attachment ' . $path . ' while publishing: ' . $e->getMessage());
		}
		if ($this->batch !== null) {
			$this->batch['attachments'][$path] = $stored;
		}
		return $stored;
	}

	/**
	 * Data files named by `source:` keys in Bases YAML, without any
	 * `#path.in.json` part.
	 *
	 * @return list<string>
	 */
	public static function dataSources(string $yaml): array {
		if (preg_match_all('/^[ \t-]*source:[ \t]*["\']?([^"\'#\r\n]+?)(?:#[^"\'\r\n]*)?["\']?[ \t]*$/m', $yaml, $m) === false) {
			return [];
		}
		$out = [];
		foreach ($m[1] as $source) {
			$source = trim($source);
			if ($source !== '' && preg_match('/\.(csv|json)$/i', $source) === 1) {
				$out[$source] = true;
			}
		}
		return array_keys($out);
	}

}
