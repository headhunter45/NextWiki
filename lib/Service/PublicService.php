<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Util\PathUtil;

/**
 * What anonymous visitors may see: published revisions of public pages, and
 * the exact attachment bytes recorded in those pages' manifests. Never the
 * working copy, never a page that isn't public, never a vault file directly.
 */
class PublicService {
	public function __construct(
		private PageMapper $pages,
		private RevisionService $revisions,
		private BlobStore $blobs,
	) {
	}

	/**
	 * @return list<Page>
	 */
	public function publicPages(Wiki $wiki): array {
		if (!$wiki->isPublic()) {
			return [];
		}
		return array_values(array_filter(
			$this->pages->findPublishedByWiki($wiki->getId()),
			fn (Page $page) => PublishService::isPublic($wiki, $page),
		));
	}

	/**
	 * Published pages a share link shows: every published page in its folder,
	 * whether or not the page or the wiki is public, since the link itself
	 * is the permission.
	 *
	 * @return list<Page>
	 */
	public function linkPages(Wiki $wiki, string $folder): array {
		return array_values(array_filter(
			$this->pages->findPublishedByWiki($wiki->getId()),
			fn (Page $page) => ShareLinkService::covers($folder, self::path($page)),
		));
	}

	/**
	 * Paths visitors may link to: public pages and their attachments.
	 *
	 * @param list<Page> $pages
	 * @return list<string>
	 */
	public static function visibleFiles(array $pages): array {
		$files = [];
		foreach ($pages as $page) {
			$files[self::path($page)] = true;
			foreach (array_keys(self::manifest($page)) as $attachment) {
				$files[(string)$attachment] = true;
			}
		}
		$list = array_map('strval', array_keys($files));
		sort($list);
		return $list;
	}

	/**
	 * @throws NotFoundException
	 */
	public function page(Wiki $wiki, string $path): Page {
		return self::pageIn($this->publicPages($wiki), $path);
	}

	/**
	 * @param list<Page> $pages
	 * @throws NotFoundException
	 */
	public static function pageIn(array $pages, string $path): Page {
		$path = PathUtil::normalize($path);
		foreach ($pages as $page) {
			if (self::path($page) === $path) {
				return $page;
			}
		}
		throw new NotFoundException('Page not found');
	}

	/**
	 * Where visitors see the page: its path when it was last published, so a
	 * move only shows once it is published.
	 */
	public static function path(Page $page): string {
		return $page->getPublishedPath() ?? $page->getPath();
	}

	public function content(Page $page): string {
		$revisionId = $page->getPublishedRevId();
		if ($revisionId === null) {
			throw new NotFoundException('Page not found');
		}
		return $this->revisions->content($this->revisions->get($page, $revisionId));
	}

	/**
	 * Finds an attachment in the manifest of any public page.
	 *
	 * @return array{content: string, mime: string, size: int, hash: string}
	 * @throws NotFoundException
	 */
	public function attachment(Wiki $wiki, string $path): array {
		return $this->attachmentIn($this->publicPages($wiki), $path);
	}

	/**
	 * Finds an attachment in the manifests of the given pages.
	 *
	 * @param list<Page> $pages
	 * @return array{content: string, mime: string, size: int, hash: string}
	 * @throws NotFoundException
	 */
	public function attachmentIn(array $pages, string $path): array {
		$path = PathUtil::normalize($path);
		$entry = self::findInManifests($pages, $path);
		if ($entry === null || !$this->blobs->has($entry['hash'])) {
			throw new NotFoundException('File not found');
		}
		return [
			'content' => $this->blobs->get($entry['hash']),
			'mime' => $entry['mime'],
			'size' => $entry['size'],
			'hash' => $entry['hash'],
		];
	}

	/**
	 * The newest published copy of an attachment among the given pages.
	 *
	 * @param list<Page> $pages
	 * @return array{hash: string, size: int, mime: string}|null
	 */
	public static function findInManifests(array $pages, string $path): ?array {
		$best = null;
		$bestAt = -1;
		foreach ($pages as $page) {
			$entry = self::manifest($page)[$path] ?? null;
			if ($entry !== null && ($page->getPublishedAt() ?? 0) > $bestAt) {
				$best = $entry;
				$bestAt = $page->getPublishedAt() ?? 0;
			}
		}
		return $best;
	}

	/**
	 * @return array<string, array{hash: string, size: int, mime: string}>
	 */
	public static function manifest(Page $page): array {
		$manifest = json_decode($page->getPublishedManifest() ?? '{}', true);
		if (!is_array($manifest)) {
			return [];
		}
		$out = [];
		foreach ($manifest as $path => $entry) {
			if (is_array($entry) && isset($entry['hash']) && is_string($entry['hash'])) {
				$out[(string)$path] = [
					'hash' => $entry['hash'],
					'size' => (int)($entry['size'] ?? 0),
					'mime' => (string)($entry['mime'] ?? 'application/octet-stream'),
				];
			}
		}
		return $out;
	}
}
