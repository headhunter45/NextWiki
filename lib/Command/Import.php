<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Command;

use OCA\NextWiki\Service\ImportService;
use OCA\NextWiki\Service\IndexService;
use OCA\NextWiki\Service\WikiService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ nextwiki:import <wiki-id> [<archive>] [--publish-baseline=<user>]
 *
 * Re-indexes the wiki, loads older history from an archive written by
 * scripts/git-history-export.py, and can publish every page as a starting
 * point.
 */
class Import extends Command {
	public function __construct(
		private WikiService $wikis,
		private IndexService $index,
		private ImportService $import,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('nextwiki:import')
			->setDescription('Index a wiki, load history from a git export and optionally publish every page')
			->addArgument('wiki-id', InputArgument::REQUIRED, 'The wiki ID (shown in the wiki settings)')
			->addArgument('archive', InputArgument::OPTIONAL, 'Folder written by scripts/git-history-export.py')
			->addOption('publish-baseline', null, InputOption::VALUE_REQUIRED, 'Publish every unpublished page as this user');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$wiki = $this->wikis->get((int)$input->getArgument('wiki-id'));
		$stats = $this->index->reindex($wiki);
		$output->writeln(sprintf('Indexed %d pages (%d marked deleted).', $stats['pages'], $stats['deleted']));

		$archive = $input->getArgument('archive');
		if (is_string($archive) && $archive !== '') {
			$result = $this->import->importHistory($wiki, $archive, fn (string $line) => $output->writeln($line, OutputInterface::VERBOSITY_VERBOSE));
			$output->writeln(sprintf('Imported %d revisions for %d pages (%d entries skipped).', $result['revisions'], $result['pages'], $result['skipped']));
		}

		$user = $input->getOption('publish-baseline');
		if (is_string($user) && $user !== '') {
			if ($this->wikis->access($wiki, $user) !== WikiService::ACCESS_EDIT) {
				$output->writeln('<error>' . $user . ' cannot edit this wiki, so nothing was published.</error>');
				return 1;
			}
			$count = $this->import->publishBaseline($wiki, $user);
			$output->writeln(sprintf('Published %d pages as the starting point.', $count));
		}
		return 0;
	}
}
