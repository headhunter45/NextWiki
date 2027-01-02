<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\BackgroundJob;

use OCA\NextWiki\Db\WikiMapper;
use OCA\NextWiki\Service\HistoryRetention;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Once a day, thins the history of wikis set to thin old versions. It is
 * added to the job list when a wiki turns that setting on, so installs that
 * never use it never run it.
 */
class ThinHistory extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private WikiMapper $wikis,
		private HistoryRetention $retention,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(24 * 3600);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	protected function run($argument): void {
		foreach ($this->wikis->findAll() as $wiki) {
			if (HistoryRetention::mode($wiki) !== HistoryRetention::THIN) {
				continue;
			}
			try {
				$removed = $this->retention->thin($wiki);
				if ($removed > 0) {
					$this->logger->info('NextWiki thinned ' . $removed . ' old versions in wiki ' . $wiki->getId());
				}
			} catch (\Throwable $e) {
				$this->logger->error('NextWiki could not thin the history of wiki ' . $wiki->getId() . ': ' . $e->getMessage(), ['exception' => $e]);
			}
		}
	}
}
