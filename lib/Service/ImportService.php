<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\Revision;
use OCA\NextWiki\Db\RevisionMapper;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Util\PathUtil;

/**
 * Loads older history into the revision store from an import archive: a
 * folder with `revisions.jsonl` (one JSON object per line, oldest first) and
 * a `blobs/` folder of file contents named by their SHA-256. The archive is
 * written by scripts/git-history-export.py on the machine that has the git
 * repository, so the server never needs git.
 *
 * Each line: {"path": "Notes/A.md", "blob": "<sha256>", "time": 1700000000,
 * "author": "Tom", "commit": "abc1234", "message": "Fix typo"}.
 * Paths are the page's current path; the script follows renames.
 */
class ImportService {
	public function __construct(
		private PageMapper $pages,
		private RevisionMapper $revisions,
		private BlobStore $blobs,
		private IndexService $index,
		private PublishService $publisher,
	) {
	}

	/**
	 * @param callable(string): void|null $log
	 * @return array{pages: int, revisions: int, skipped: int}
	 */
	public function importHistory(Wiki $wiki, string $archive, ?callable $log = null): array {
		$log ??= fn (string $line) => null;
		$file = rtrim($archive, '/') . '/revisions.jsonl';
		$handle = @fopen($file, 'rb');
		if ($handle === false) {
			throw new \InvalidArgumentException('No revisions.jsonl in ' . $archive);
		}
		/** @var array<string, list<array<string, mixed>>> $byPath */
		$byPath = [];
		$skipped = 0;
		while (($line = fgets($handle)) !== false) {
			$line = trim($line);
			if ($line === '') {
				continue;
			}
			$entry = json_decode($line, true);
			if (!is_array($entry) || !is_string($entry['path'] ?? null) || !is_string($entry['blob'] ?? null)) {
				$skipped++;
				continue;
			}
			$byPath[PathUtil::normalize($entry['path'])][] = $entry;
		}
		fclose($handle);

		$pageCount = 0;
		$revisionCount = 0;
		foreach ($byPath as $path => $entries) {
			$page = $this->pages->findByPath($wiki->getId(), $path);
			if ($page === null) {
				$log('No current page for ' . $path . ', skipped');
				$skipped += count($entries);
				continue;
			}
			$oldest = $this->revisions->findOldest($page->getId());
			$cutoff = $oldest?->getCreatedAt() ?? PHP_INT_MAX;
			$parentId = null;
			$lastHash = null;
			$added = 0;
			foreach ($entries as $entry) {
				$time = (int)($entry['time'] ?? 0);
				if ($time <= 0 || $time >= $cutoff) {
					$skipped++;
					continue; // only history older than what the wiki already has
				}
				$blobPath = rtrim($archive, '/') . '/blobs/' . basename((string)$entry['blob']);
				$bytes = @file_get_contents($blobPath);
				if ($bytes === false) {
					$skipped++;
					continue;
				}
				$hash = $this->blobs->put($bytes);
				if ($hash === $lastHash) {
					continue;
				}
				$revision = new Revision();
				$revision->setPageId($page->getId());
				$revision->setParentId($parentId);
				$revision->setBlobHash($hash);
				$revision->setPath($path);
				$revision->setAuthorId(null);
				$revision->setSource(Revision::SOURCE_IMPORT);
				$revision->setMessage(self::message($entry));
				$revision->setPinned(0);
				$revision->setCreatedAt($time);
				$revision->setUpdatedAt($time);
				$revision = $this->revisions->insert($revision);
				$parentId = $revision->getId();
				$lastHash = $hash;
				$added++;
			}
			if ($oldest !== null && $parentId !== null && $oldest->getParentId() === null) {
				$oldest->setParentId($parentId);
				$this->revisions->update($oldest);
			}
			if ($added > 0) {
				$pageCount++;
				$revisionCount += $added;
			}
		}
		return ['pages' => $pageCount, 'revisions' => $revisionCount, 'skipped' => $skipped];
	}

	/**
	 * Publishes the current version of every page that was never published,
	 * as a starting point for a wiki that had no published state before.
	 */
	public function publishBaseline(Wiki $wiki, string $userId): int {
		$count = 0;
		foreach ($this->index->pages($wiki) as $page) {
			if ($page->getPublishedRevId() === null) {
				$this->publisher->publish($wiki, $page, null, 'Starting point after import', $userId);
				$count++;
			}
		}
		return $count;
	}

	/**
	 * @param array<string, mixed> $entry
	 */
	private static function message(array $entry): string {
		$parts = [];
		if (is_string($entry['commit'] ?? null) && $entry['commit'] !== '') {
			$parts[] = 'git ' . substr($entry['commit'], 0, 10) . ':';
		}
		$parts[] = is_string($entry['message'] ?? null) ? trim(strtok($entry['message'], "\n") ?: '') : '';
		if (is_string($entry['author'] ?? null) && $entry['author'] !== '') {
			$parts[] = '(' . $entry['author'] . ')';
		}
		return mb_substr(trim(implode(' ', array_filter($parts, fn ($p) => $p !== ''))), 0, 1000);
	}
}
