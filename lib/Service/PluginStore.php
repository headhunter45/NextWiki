<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;

/**
 * Plugins the server admin installed with occ. Each plugin is a script, an
 * optional stylesheet and a manifest, kept as <id>.js, <id>.css and <id>.json
 * in the app's data folder, never in a wiki, so only
 * code an admin chose runs in the wiki. The browser loads each script with a
 * subresource integrity hash, so it runs only the exact file the admin
 * installed.
 */
class PluginStore {
	/** A wiki plugin, written for window.NextWiki. */
	public const KIND_WIKI = 'wiki';
	/** An Obsidian community plugin, run through the compatibility layer. */
	public const KIND_OBSIDIAN = 'obsidian';

	private const ROOT = 'plugins';
	public const ID_PATTERN = '/^[a-z0-9][a-z0-9._-]{0,63}$/';
	public const MAX_BYTES = 20 * 1024 * 1024;

	public function __construct(
		private IAppData $appData,
	) {
	}

	/**
	 * @return list<array{id: string, name: string, version: string, sha256: string, integrity: string, hasStyle: bool, installedAt: int, kind: string}>
	 */
	public function list(): array {
		try {
			$root = $this->appData->getFolder(self::ROOT);
		} catch (NotFoundException) {
			return [];
		}
		$plugins = [];
		// App data folders list files only, so each plugin is a set of flat
		// files: <id>.js, <id>.css and <id>.json (its manifest).
		foreach ($root->getDirectoryListing() as $file) {
			$name = $file->getName();
			if (!str_ends_with($name, '.json')) {
				continue;
			}
			$manifest = self::parseManifest($file->getContent());
			if ($manifest !== null && $root->fileExists($manifest['id'] . '.js')) {
				$plugins[] = $manifest;
			}
		}
		usort($plugins, fn (array $a, array $b) => strcmp($a['id'], $b['id']));
		return $plugins;
	}

	/**
	 * @return array{id: string, name: string, version: string, sha256: string, integrity: string, hasStyle: bool, installedAt: int, kind: string}
	 */
	public function install(string $id, string $script, ?string $style, string $name, string $version, string $kind = self::KIND_WIKI): array {
		if (!preg_match(self::ID_PATTERN, $id)) {
			throw new \InvalidArgumentException('A plugin ID uses lower-case letters, digits, dots, dashes and underscores');
		}
		if ($script === '' || strlen($script) > self::MAX_BYTES || ($style !== null && strlen($style) > self::MAX_BYTES)) {
			throw new \InvalidArgumentException('The plugin script is empty or larger than 20 MB');
		}
		$root = $this->root(true);
		$this->removeOldLayout($root, $id);
		$this->write($root, $id . '.js', $script);
		if ($style !== null && $style !== '') {
			$this->write($root, $id . '.css', $style);
		} elseif ($root->fileExists($id . '.css')) {
			$root->getFile($id . '.css')->delete();
		}
		$manifest = [
			'id' => $id,
			'name' => $name !== '' ? $name : $id,
			'version' => $version,
			'sha256' => hash('sha256', $script),
			'integrity' => self::integrity($script),
			'hasStyle' => $style !== null && $style !== '',
			'installedAt' => time(),
			'kind' => $kind === self::KIND_OBSIDIAN ? self::KIND_OBSIDIAN : self::KIND_WIKI,
		];
		$this->write($root, $id . '.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
		return $manifest;
	}

	public function remove(string $id): bool {
		if (!preg_match(self::ID_PATTERN, $id)) {
			return false;
		}
		try {
			$root = $this->root(false);
		} catch (NotFoundException) {
			return false;
		}
		$found = $this->removeOldLayout($root, $id);
		foreach (['js', 'css', 'json'] as $ext) {
			if ($root->fileExists($id . '.' . $ext)) {
				$root->getFile($id . '.' . $ext)->delete();
				$found = true;
			}
		}
		return $found;
	}

	/**
	 * The script or stylesheet of an installed plugin.
	 *
	 * @throws NotFoundException
	 */
	public function file(string $id, string $kind): string {
		if (!preg_match(self::ID_PATTERN, $id) || !in_array($kind, ['js', 'css'], true)) {
			throw new NotFoundException('No such plugin file');
		}
		return $this->root(false)->getFile($id . '.' . $kind)->getContent();
	}

	/** The value for a script tag's integrity attribute. */
	public static function integrity(string $content): string {
		return 'sha384-' . base64_encode(hash('sha384', $content, true));
	}

	/**
	 * @return array{id: string, name: string, version: string, sha256: string, integrity: string, hasStyle: bool, installedAt: int, kind: string}|null
	 */
	public static function parseManifest(string $json): ?array {
		$data = json_decode($json, true);
		if (!is_array($data) || !is_string($data['id'] ?? null) || !preg_match(self::ID_PATTERN, $data['id']) || !is_string($data['integrity'] ?? null)) {
			return null;
		}
		return [
			'id' => $data['id'],
			'name' => is_string($data['name'] ?? null) ? $data['name'] : $data['id'],
			'version' => is_string($data['version'] ?? null) ? $data['version'] : '',
			'sha256' => is_string($data['sha256'] ?? null) ? $data['sha256'] : '',
			'integrity' => $data['integrity'],
			'hasStyle' => ($data['hasStyle'] ?? false) === true,
			'installedAt' => is_int($data['installedAt'] ?? null) ? $data['installedAt'] : 0,
			'kind' => ($data['kind'] ?? null) === self::KIND_OBSIDIAN ? self::KIND_OBSIDIAN : self::KIND_WIKI,
		];
	}

	/** Deletes a plugin folder left by the first version of this store, which listings could not see. */
	private function removeOldLayout(ISimpleFolder $root, string $id): bool {
		try {
			$root->getFolder($id)->delete();
			return true;
		} catch (NotFoundException) {
			return false;
		}
	}

	/**
	 * @throws NotFoundException
	 */
	private function root(bool $create): ISimpleFolder {
		try {
			return $this->appData->getFolder(self::ROOT);
		} catch (NotFoundException $e) {
			if (!$create) {
				throw $e;
			}
			return $this->appData->newFolder(self::ROOT);
		}
	}

	private function write(ISimpleFolder $folder, string $name, string $content): void {
		if ($folder->fileExists($name)) {
			$folder->getFile($name)->putContent($content);
		} else {
			$folder->newFile($name, $content);
		}
	}

	/**
	 * Whether a plugin build is an Obsidian community plugin: its manifest
	 * names an Obsidian version, or its script asks for the obsidian module.
	 *
	 * @param array<string, mixed> $manifest
	 */
	public static function isObsidianPlugin(array $manifest, string $script): bool {
		return isset($manifest['minAppVersion']) || preg_match('/require\\(\s*["\']obsidian["\']\s*\\)/', $script) === 1;
	}

	/**
	 * Wraps an Obsidian plugin's CommonJS bundle so that, once loaded, it
	 * hands its module to the wiki's compatibility layer with a require that
	 * answers "obsidian". The plugin's own code is kept as it is.
	 *
	 * @param array{id: string, name: string, version: string, minAppVersion?: string, description?: string, author?: string} $manifest
	 */
	public static function wrapObsidianPlugin(string $script, array $manifest): string {
		$json = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
		return "/* Obsidian plugin wrapped by NextWiki for its compatibility layer. */\n"
			. "(function () {\n"
			. "function start() {\n"
			. "var host = window.NextWikiObsidian;\n"
			. "var module = { exports: {} };\n"
			. "(function (module, exports, require) {\n"
			. $script . "\n"
			. "})(module, module.exports, function (name) { return host.require(name); });\n"
			. 'host.start(' . $json . ", module.exports);\n"
			. "}\n"
			. "if (window.NextWikiObsidian) { start(); } else { window.addEventListener('nextwiki:obsidian-ready', start, { once: true }); }\n"
			. "})();\n";
	}
}
