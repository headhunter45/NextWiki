<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\Revision;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Util\Frontmatter;
use OCA\NextWiki\Util\LinkResolver;
use OCA\NextWiki\Util\MarkdownRefs;
use OCA\NextWiki\Util\PathUtil;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use Psr\Log\LoggerInterface;

/**
 * Publishing pins a revision and records exactly which attachment bytes the
 * page used at that moment (the attachment manifest), so the published page
 * keeps showing them even if the vault copies change later.
 */
class PublishService {
	/** Attachments above this size are not copied into the blob store. */
	public const MAX_ATTACHMENT_BYTES = 50 * 1024 * 1024;

	public function __construct(
		private PageMapper $pages,
		private RevisionService $revisions,
		private IndexService $index,
		private WikiService $wikis,
		private BlobStore $blobs,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	public function publish(Wiki $wiki, Page $page, ?Revision $revision, ?string $message, string $userId): Page {
		$revision ??= $this->revisions->head($page);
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
		$page->setPublishedTitle(null);
		$page->setPublishedFrontmatter(null);
		$page->setPublishFlag(null);
		$page->setPublishedManifest(null);
		return $this->pages->update($page);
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
		if ($links === []) {
			return [];
		}
		$resolver = new LinkResolver($this->index->files($wiki));
		$root = $this->wikis->rootFolder($wiki);
		$manifest = [];
		foreach ($links as $link) {
			$path = $resolver->resolve($link['target'], $pagePath);
			if ($path === null || PathUtil::isMarkdown($path) || isset($manifest[$path])) {
				continue;
			}
			try {
				$node = $root->get($path);
				if (!$node instanceof File || $node->getSize() > self::MAX_ATTACHMENT_BYTES) {
					continue;
				}
				$manifest[$path] = [
					'hash' => $this->blobs->put($node->getContent()),
					'size' => (int)$node->getSize(),
					'mime' => $node->getMimetype(),
				];
			} catch (\Throwable $e) {
				$this->logger->info('NextWiki skipped attachment ' . $path . ' while publishing: ' . $e->getMessage());
			}
		}
		return $manifest;
	}
}
