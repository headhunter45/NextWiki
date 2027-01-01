<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\BackgroundJob;

use OCA\NextWiki\Service\PublishJobService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;

/**
 * Finishes a publish job in the background, so it completes even when
 * nobody keeps Changes to publish open.
 */
class RunPublishJob extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private PublishJobService $service,
		private IJobList $jobList,
	) {
		parent::__construct($time);
	}

	/**
	 * @param array{jobId?: int} $argument
	 */
	protected function run($argument): void {
		$jobId = (int)($argument['jobId'] ?? 0);
		if ($jobId > 0 && !$this->service->runToEnd($jobId)) {
			// An open page is working on it; look again on the next run.
			$this->jobList->add(self::class, ['jobId' => $jobId]);
		}
	}
}
