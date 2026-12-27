<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Command;

use OCA\NextWiki\Service\PluginStore;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** occ nextwiki:plugin:list */
class PluginList extends Command {
	public function __construct(
		private PluginStore $plugins,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('nextwiki:plugin:list')->setDescription('List installed wiki plugins');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$rows = array_map(fn (array $p) => [$p['id'], $p['name'], $p['version'], substr($p['sha256'], 0, 16), date('Y-m-d H:i', $p['installedAt'])], $this->plugins->list());
		if ($rows === []) {
			$output->writeln('No plugins installed.');
			return 0;
		}
		(new Table($output))->setHeaders(['ID', 'Name', 'Version', 'SHA-256', 'Installed'])->setRows($rows)->render();
		return 0;
	}
}
