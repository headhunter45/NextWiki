<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\AppInfo\Application;
use OCA\NextWiki\BackgroundJob\RunIndexJob;
use OCA\NextWiki\Db\Wiki;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Indexes a wiki's pages in chunks: in a background job, and whenever an
 * open wiki page asks, so a large folder doesn't keep anyone waiting on
 * "Indexing pages…". Progress is kept in app config, one small entry per
 * wiki, so no database change is needed.
 *
 * @psalm-type IndexState = array{state: string, done: int, total: int, error: ?string, leaseUntil: ?int, updatedAt: int}
 */
class IndexJobService {
	public const QUEUED = 'queued';
	public const RUNNING = 'running';
	public const DONE = 'done';
	public const FAILED = 'failed';

	/** Pages indexed per step. */
	public const CHUNK = 100;

	/** How long one worker may hold a wiki's index for one chunk, in seconds. */
	public const LEASE_SECONDS = 300;

	public function __construct(
		private IndexService $index,
		private WikiService $wikis,
		private IAppConfig $appConfig,
		private IJobList $jobList,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Starts indexing the wiki in the background and indexes the first chunk.
	 *
	 * @return IndexState
	 */
	public function start(Wiki $wiki): array {
		$state = [
			'state' => self::QUEUED,
			'done' => 0,
			'total' => count($this->index->markdownPaths($wiki)),
			'error' => null,
			'leaseUntil' => null,
			'updatedAt' => $this->time->getTime(),
		];
		$this->save($wiki->getId(), $state);
		$this->jobList->add(RunIndexJob::class, ['wikiId' => $wiki->getId()]);
		return $this->step($wiki) ?? $state;
	}

	/**
	 * The wiki's index progress, or null when it isn't being indexed.
	 *
	 * @return IndexState|null
	 */
	public function status(Wiki $wiki): ?array {
		return $this->load($wiki->getId());
	}

	/**
	 * @param IndexState|null $state
	 */
	public static function isActive(?array $state): bool {
		return $state !== null && ($state['state'] === self::QUEUED || $state['state'] === self::RUNNING);
	}

	/**
	 * Indexes the next chunk, unless another worker holds the wiki, and
	 * returns the progress as it stands.
	 *
	 * @return IndexState|null
	 */
	public function step(Wiki $wiki): ?array {
		$state = $this->load($wiki->getId());
		if (!self::isActive($state)) {
			return $state;
		}
		$now = $this->time->getTime();
		if ($state['leaseUntil'] !== null && $state['leaseUntil'] >= $now) {
			return $state;
		}
		$state['state'] = self::RUNNING;
		$state['leaseUntil'] = $now + self::LEASE_SECONDS;
		$this->save($wiki->getId(), $state);
		try {
			$paths = $this->index->markdownPaths($wiki);
			$state['total'] = max(count($paths), $state['done']);
			$chunk = array_slice($paths, $state['done'], self::CHUNK);
			$this->index->indexPaths($wiki, $chunk);
			$state['done'] += count($chunk);
			if ($state['done'] >= count($paths)) {
				// Catch files that moved while indexing, and pages whose file is gone.
				$this->index->reconcile($wiki, $paths);
				$state['done'] = $state['total'] = count($paths);
				$state['state'] = self::DONE;
			}
		} catch (\Throwable $e) {
			$this->logger->warning('NextWiki stopped indexing wiki ' . $wiki->getId() . ' after ' . $state['done'] . ' pages', ['exception' => $e]);
			$state['state'] = self::FAILED;
			$state['error'] = $e->getMessage();
		}
		$state['leaseUntil'] = null;
		$state['updatedAt'] = $this->time->getTime();
		$this->save($wiki->getId(), $state);
		return $state;
	}

	/**
	 * Indexes to the end, for the background job. Returns false when another
	 * worker holds the wiki, so the background job can try again later.
	 */
	public function runToEnd(int $wikiId): bool {
		try {
			$wiki = $this->wikis->get($wikiId);
		} catch (NotFoundException) {
			$this->forget($wikiId);
			return true;
		}
		$state = $this->load($wikiId);
		while (self::isActive($state)) {
			$before = $state['done'];
			$state = $this->step($wiki);
			if (self::isActive($state) && $state['done'] === $before) {
				return false;
			}
		}
		return true;
	}

	public function forget(int $wikiId): void {
		$this->appConfig->deleteKey(Application::APP_ID, self::key($wikiId));
	}

	private static function key(int $wikiId): string {
		return 'index_job_' . $wikiId;
	}

	/**
	 * @return IndexState|null
	 */
	private function load(int $wikiId): ?array {
		$raw = $this->appConfig->getValueString(Application::APP_ID, self::key($wikiId), '', true);
		$data = $raw === '' ? null : json_decode($raw, true);
		if (!is_array($data) || !is_string($data['state'] ?? null)) {
			return null;
		}
		return [
			'state' => $data['state'],
			'done' => (int)($data['done'] ?? 0),
			'total' => (int)($data['total'] ?? 0),
			'error' => is_string($data['error'] ?? null) ? $data['error'] : null,
			'leaseUntil' => isset($data['leaseUntil']) ? (int)$data['leaseUntil'] : null,
			'updatedAt' => (int)($data['updatedAt'] ?? 0),
		];
	}

	/**
	 * @param IndexState $state
	 */
	private function save(int $wikiId, array $state): void {
		$this->appConfig->setValueString(Application::APP_ID, self::key($wikiId), json_encode($state) ?: '{}', true);
	}
}
