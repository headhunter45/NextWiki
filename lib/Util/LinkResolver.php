<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Util;

/**
 * Resolves wikilink and markdown link targets to files the way Obsidian does:
 * a path relative to the linking note, then an exact path from the vault
 * root, then the shortest path whose end matches the target. Matching is
 * case-insensitive, and a target without an extension also matches `.md`.
 *
 * The browser has its own copy of these rules in the renderer; keep both in
 * sync (see src/render/resolve.ts).
 */
class LinkResolver {
	/** @var array<string, string> lower-case path => path */
	private array $byPath = [];
	/** @var array<string, list<string>> lower-case file name => paths */
	private array $byName = [];

	/**
	 * @param iterable<string> $paths wiki-relative paths of every file
	 */
	public function __construct(iterable $paths) {
		foreach ($paths as $path) {
			$lower = mb_strtolower($path);
			$this->byPath[$lower] = $path;
			$this->byName[mb_strtolower(basename($path))][] = $path;
		}
	}

	public function resolve(string $target, string $fromPath = ''): ?string {
		$file = MarkdownRefs::targetFile($target);
		if ($file === '') {
			return null; // Link to a heading in the same note.
		}
		$file = ltrim(str_replace('\\', '/', $file), '/');
		$candidates = [$file];
		if (!preg_match('/\.[A-Za-z0-9]{1,8}$/', basename($file))) {
			array_unshift($candidates, $file . '.md');
		}

		foreach ($candidates as $candidate) {
			// 1. Relative to the linking note's folder.
			$dir = PathUtil::dirname($fromPath);
			if ($dir !== '') {
				try {
					$relative = PathUtil::normalize($dir . '/' . $candidate);
					$hit = $this->byPath[mb_strtolower($relative)] ?? null;
					if ($hit !== null) {
						return $hit;
					}
				} catch (\InvalidArgumentException) {
					// Points outside the wiki.
				}
			}
			// 2. Exact path from the root.
			$exact = $this->byPath[mb_strtolower($candidate)] ?? null;
			if ($exact !== null) {
				return $exact;
			}
			// 3. Shortest path that ends with the target.
			$name = mb_strtolower(basename($candidate));
			$suffix = '/' . mb_strtolower($candidate);
			$matches = array_filter(
				$this->byName[$name] ?? [],
				fn (string $path) => str_ends_with('/' . mb_strtolower($path), $suffix)
			);
			if ($matches !== []) {
				usort($matches, fn (string $a, string $b) => [substr_count($a, '/'), strlen($a), $a] <=> [substr_count($b, '/'), strlen($b), $b]);
				return $matches[0];
			}
		}
		return null;
	}
}
