<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\Wiki;
use Psr\Log\LoggerInterface;

/**
 * For wikis with auto-publish on (meant for personal wikis), publishes each
 * change as soon as it is saved, from the web, Obsidian or anywhere else:
 * a saved page goes live, a deleted page comes off, and a moved page moves.
 * Background reindexing and imports don't go through here, so turning the
 * setting on never publishes a whole wiki at once.
 */
class AutoPublisher {
	/** A folder move publishes at most this many pages; the rest wait for a publish. */
	private const MAX_PAGES = 200;

	public function __construct(
		private PublishService $publisher,
		private PageMapper $pages,
		private LoggerInterface $logger,
	) {
	}

	public static function enabled(Wiki $wiki): bool {
		return ($wiki->getSettingsArray()['autoPublish'] ?? false) === true;
	}

	/**
	 * Publishes the page as it now is, if the wiki wants that.
	 */
	public function changed(Wiki $wiki, Page $page, ?string $userId): void {
		if (!self::enabled($wiki) || $page->pendingChange() === null) {
			return;
		}
		try {
			$this->publisher->publish($wiki, $page, null, 'Published on save', $userId ?? $wiki->getOwnerId());
		} catch (\Throwable $e) {
			// The save itself worked; the change shows as unpublished instead.
			$this->logger->warning('NextWiki could not auto-publish ' . $page->getPath() . ': ' . $e->getMessage());
		}
	}

	/**
	 * Publishes every changed page at or under a path, after a delete or move.
	 */
	public function changedUnder(Wiki $wiki, string $path, ?string $userId): void {
		if (!self::enabled($wiki)) {
			return;
		}
		$count = 0;
		foreach ($this->pages->findByWiki((int)$wiki->getId(), true) as $page) {
			$inside = false;
			foreach ([$page->getPath(), (string)$page->getPublishedPath()] as $p) {
				$inside = $inside || $path === '' || $p === $path || str_starts_with($p, $path . '/');
			}
			if ($inside && $page->pendingChange() !== null) {
				$this->changed($wiki, $page, $userId);
				if (++$count >= self::MAX_PAGES) {
					return;
				}
			}
		}
	}
}
