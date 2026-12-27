<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Command;

use OCA\NextWiki\Service\PluginStore;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** occ nextwiki:plugin:remove <id> */
class PluginRemove extends Command {
	public function __construct(
		private PluginStore $plugins,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('nextwiki:plugin:remove')
			->setDescription('Remove an installed wiki plugin')
			->addArgument('id', InputArgument::REQUIRED, 'Plugin ID');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$id = (string)$input->getArgument('id');
		if (!$this->plugins->remove($id)) {
			$output->writeln('<error>No plugin with the ID ' . $id . '.</error>');
			return 1;
		}
		$output->writeln('Removed ' . $id . '.');
		return 0;
	}
}
