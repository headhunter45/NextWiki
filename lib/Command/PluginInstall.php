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
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * occ nextwiki:plugin:install <folder> [--id=<id>]
 *
 * Installs a plugin build: a folder with main.js, an optional styles.css and
 * an optional manifest.json (id, name, version), the same layout an Obsidian
 * plugin build uses. Installing again replaces the plugin.
 */
class PluginInstall extends Command {
	public function __construct(
		private PluginStore $plugins,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('nextwiki:plugin:install')
			->setDescription('Install or update a wiki plugin from a build folder (main.js, styles.css, manifest.json)')
			->addArgument('folder', InputArgument::REQUIRED, 'The plugin build folder')
			->addOption('id', null, InputOption::VALUE_REQUIRED, 'Plugin ID, if the folder has no manifest.json');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$folder = rtrim((string)$input->getArgument('folder'), '/');
		$scriptPath = $folder . '/main.js';
		if (!is_file($scriptPath)) {
			$output->writeln('<error>' . $scriptPath . ' does not exist.</error>');
			return 1;
		}
		$manifest = [];
		if (is_file($folder . '/manifest.json')) {
			$decoded = json_decode((string)file_get_contents($folder . '/manifest.json'), true);
			$manifest = is_array($decoded) ? $decoded : [];
		}
		$id = $input->getOption('id');
		$id = is_string($id) && $id !== '' ? $id : (is_string($manifest['id'] ?? null) ? $manifest['id'] : '');
		if ($id === '') {
			$output->writeln('<error>The folder has no manifest.json with an id, so pass --id.</error>');
			return 1;
		}
		$style = is_file($folder . '/styles.css') ? (string)file_get_contents($folder . '/styles.css') : null;
		try {
			$result = $this->plugins->install(
				$id,
				(string)file_get_contents($scriptPath),
				$style,
				is_string($manifest['name'] ?? null) ? $manifest['name'] : $id,
				is_string($manifest['version'] ?? null) ? $manifest['version'] : '',
			);
		} catch (\InvalidArgumentException $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return 1;
		}
		$output->writeln(sprintf('Installed %s %s (sha256 %s). It runs for everyone who opens a wiki.', $result['name'], $result['version'], $result['sha256']));
		return 0;
	}
}
