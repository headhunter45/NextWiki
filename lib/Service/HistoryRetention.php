<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\RevisionMapper;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Util\HistoryThinning;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Thins the history of wikis whose settings ask for it, and frees the
 * stored text that no revision or published page uses any more.
 */
class HistoryRetention {
	public const KEEP_ALL = 'all';
	public const THIN = 'thin';

	public function __construct(
		private PageMapper $pages,
		private RevisionMapper $revisions,
		private BlobStore $blobs,
		private ITimeFactory $time,
	) {
	}

	public static function mode(Wiki $wiki): string {
		return ($wiki->getSettingsArray()['historyRetention'] ?? self::KEEP_ALL) === self::THIN ? self::THIN : self::KEEP_ALL;
	}

	/**
	 * @return int how many revisions were removed
	 */
	public function thin(Wiki $wiki): int {
		if (self::mode($wiki) !== self::THIN) {
			return 0;
		}
		$now = $this->time->getTime();
		$removed = 0;
		foreach ($this->pages->findByWiki((int)$wiki->getId(), true) as $page) {
			$revisions = $this->revisions->findAllByPage((int)$page->getId());
			$ids = HistoryThinning::toDelete($revisions, $page->getHeadRevId(), $now);
			if ($ids === []) {
				continue;
			}
			$gone = array_flip($ids);
			$hashes = [];
			// Oldest first: point each kept revision at the kept one before it.
			usort($revisions, fn ($a, $b) => [$a->getCreatedAt(), $a->getId()] <=> [$b->getCreatedAt(), $b->getId()]);
			$previous = null;
			foreach ($revisions as $revision) {
				if (isset($gone[$revision->getId()])) {
					$hashes[$revision->getBlobHash()] = true;
					continue;
				}
				if ($revision->getParentId() !== $previous) {
					$revision->setParentId($previous);
					$this->revisions->update($revision);
				}
				$previous = $revision->getId();
			}
			$this->revisions->deleteIds($ids);
			$removed += count($ids);
			foreach (array_keys($hashes) as $hash) {
				if (!$this->revisions->usesBlob((string)$hash) && !$this->pages->manifestsMention((string)$hash)) {
					$this->blobs->delete((string)$hash);
				}
			}
		}
		return $removed;
	}
}
