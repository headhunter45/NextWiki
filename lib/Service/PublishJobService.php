<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\BackgroundJob\RunPublishJob;
use OCA\NextWiki\Db\PublishJob;
use OCA\NextWiki\Db\PublishJobMapper;
use OCA\NextWiki\Db\Wiki;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use Psr\Log\LoggerInterface;

/**
 * Publishes small batches straight away and large ones as a publish job.
 * A job runs one chunk at a time, in a background job and whenever an open
 * Changes to publish page asks, so it finishes even if nobody waits for it
 * and shows progress to whoever does.
 */
class PublishJobService {
	/** Batches larger than this run as a publish job. */
	public const THRESHOLD = 200;

	/** How long one worker may hold a job for one chunk, in seconds. */
	public const LEASE_SECONDS = 300;

	public function __construct(
		private PublishJobMapper $jobs,
		private PublishService $publisher,
		private WikiService $wikis,
		private IJobList $jobList,
		private ITimeFactory $time,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Publishes the pages now, or starts a job for a large batch and runs its
	 * first chunk. Pages already in a running job are left out.
	 *
	 * @param list<int> $pageIds
	 * @return array{published: int, pageIds: list<int>, skipped: int}|array{job: PublishJob}
	 */
	public function start(Wiki $wiki, array $pageIds, ?string $message, string $userId): array {
		$busy = array_fill_keys($this->busyPageIds($wiki), true);
		$pageIds = array_values(array_unique(array_filter($pageIds, fn (int $id) => !isset($busy[$id]))));
		if (count($pageIds) <= self::THRESHOLD) {
			$published = $this->publisher->publishMany($wiki, $pageIds, $message, $userId);
			// Pages asked for but not published: no longer pending, or no version to publish.
			return ['published' => count($published), 'pageIds' => $published, 'skipped' => count($pageIds) - count($published)];
		}
		$now = $this->time->getTime();
		$job = new PublishJob();
		$job->setWikiId($wiki->getId());
		$job->setUserId($userId);
		$job->setMessage($message);
		$job->setPageIdList($pageIds);
		$job->setState(PublishJob::QUEUED);
		$job->setCreatedAt($now);
		$job->setUpdatedAt($now);
		$job = $this->jobs->insert($job);
		$this->jobList->add(RunPublishJob::class, ['jobId' => $job->getId()]);
		return ['job' => $this->step($job)];
	}

	/**
	 * Jobs of the wiki that are still queued or running.
	 *
	 * @return list<PublishJob>
	 */
	public function active(Wiki $wiki): array {
		return $this->jobs->findActive($wiki->getId());
	}

	/**
	 * @throws NotFoundException
	 */
	public function get(Wiki $wiki, int $jobId): PublishJob {
		try {
			$job = $this->jobs->find($jobId);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Publish job not found');
		}
		if ($job->getWikiId() !== $wiki->getId()) {
			throw new NotFoundException('Publish job not found');
		}
		return $job;
	}

	/**
	 * Publishes the job's next chunk, unless another worker holds it, and
	 * returns the job as it stands.
	 */
	public function step(PublishJob $job): PublishJob {
		if (!$job->isActive()) {
			return $job;
		}
		$now = $this->time->getTime();
		if (!$this->jobs->claim($job->getId(), $now, $now + self::LEASE_SECONDS)) {
			return $this->jobs->find($job->getId());
		}
		$job = $this->jobs->find($job->getId());
		$chunk = array_slice($job->getPageIdList(), $job->getDone(), PublishService::BATCH_SIZE);
		try {
			$wiki = $this->wikis->get($job->getWikiId());
			$published = $chunk === [] ? [] : $this->publisher->publishMany($wiki, $chunk, $job->getMessage(), $job->getUserId());
			$job->setDone($job->getDone() + count($chunk));
			$job->setPublished($job->getPublished() + count($published));
			$job->setState($job->getDone() >= $job->getTotal() ? PublishJob::DONE : PublishJob::RUNNING);
		} catch (\Throwable $e) {
			// The chunk was undone; earlier chunks stay published.
			$this->logger->warning('NextWiki publish job ' . $job->getId() . ' failed after ' . $job->getDone() . ' of ' . $job->getTotal() . ' pages', ['exception' => $e]);
			$job->setState(PublishJob::FAILED);
			$job->setError($e->getMessage());
		}
		$job->setLeaseUntil(null);
		$job->setUpdatedAt($this->time->getTime());
		return $this->jobs->update($job);
	}

	/**
	 * Runs the job to the end, for the background job. Returns false when
	 * another worker holds it, so the background job can try again later.
	 */
	public function runToEnd(int $jobId): bool {
		try {
			$job = $this->jobs->find($jobId);
		} catch (DoesNotExistException) {
			return true;
		}
		while ($job->isActive()) {
			$before = $job->getDone();
			$job = $this->step($job);
			if ($job->isActive() && $job->getDone() === $before) {
				return false; // Someone else holds it right now.
			}
		}
		return true;
	}

	/**
	 * @return list<int>
	 */
	private function busyPageIds(Wiki $wiki): array {
		$ids = [];
		foreach ($this->jobs->findActive($wiki->getId()) as $job) {
			array_push($ids, ...array_slice($job->getPageIdList(), $job->getDone()));
		}
		return $ids;
	}
}
