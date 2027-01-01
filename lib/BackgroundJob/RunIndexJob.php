<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\BackgroundJob;

use OCA\NextWiki\Service\IndexJobService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;

/**
 * Finishes indexing a wiki in the background, so it completes even when
 * nobody keeps the wiki open.
 */
class RunIndexJob extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private IndexJobService $service,
		private IJobList $jobList,
	) {
		parent::__construct($time);
	}

	/**
	 * @param array{wikiId?: int} $argument
	 */
	protected function run($argument): void {
		$wikiId = (int)($argument['wikiId'] ?? 0);
		if ($wikiId > 0 && !$this->service->runToEnd($wikiId)) {
			// An open page is working on it; look again on the next run.
			$this->jobList->add(self::class, ['wikiId' => $wikiId]);
		}
	}
}
