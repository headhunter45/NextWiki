<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Util;

class PathUtil {
	/** Matches conflict copies made by the Nextcloud desktop client. */
	private const CONFLICT_PATTERN = '/ \(conflicted copy[^)]*\)(\.[^.\/]+)?$/i';

	/**
	 * Path of $absolute relative to $root, or null when it is outside.
	 * Both are absolute internal paths such as `/alice/files/Wiki`.
	 */
	public static function relative(string $root, string $absolute): ?string {
		$root = rtrim($root, '/');
		if ($absolute === $root) {
			return '';
		}
		if (!str_starts_with($absolute, $root . '/')) {
			return null;
		}
		return substr($absolute, strlen($root) + 1);
	}

	/**
	 * Paths the wiki never indexes or publishes: hidden files and folders
	 * (`.obsidian/`, `.trash/`, `.git/`) and desktop-client conflict copies.
	 */
	public static function isIgnored(string $relativePath): bool {
		if ($relativePath === '') {
			return false;
		}
		foreach (explode('/', $relativePath) as $segment) {
			if ($segment === '' || str_starts_with($segment, '.')) {
				return true;
			}
		}
		return self::isConflictCopy($relativePath);
	}

	public static function isConflictCopy(string $path): bool {
		return preg_match(self::CONFLICT_PATTERN, $path) === 1;
	}

	/**
	 * The original path a conflict copy belongs to.
	 */
	public static function conflictOriginal(string $path): ?string {
		if (!self::isConflictCopy($path)) {
			return null;
		}
		return preg_replace(self::CONFLICT_PATTERN, '$1', $path);
	}

	public static function isMarkdown(string $path): bool {
		return preg_match('/\.md$/i', $path) === 1;
	}

	/**
	 * File name without the `.md` extension, used as the default title and the
	 * wikilink target.
	 */
	public static function pageName(string $path): string {
		$base = basename($path);
		return preg_replace('/\.md$/i', '', $base) ?? $base;
	}

	public static function dirname(string $path): string {
		$dir = dirname($path);
		return $dir === '.' ? '' : $dir;
	}

	/**
	 * Normalizes a wiki-relative path: no leading slash, no `.`/`..` segments.
	 *
	 * @throws \InvalidArgumentException when the path escapes the wiki
	 */
	public static function normalize(string $path): string {
		$parts = [];
		foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
			if ($segment === '' || $segment === '.') {
				continue;
			}
			if ($segment === '..') {
				if ($parts === []) {
					throw new \InvalidArgumentException('Path leaves the wiki');
				}
				array_pop($parts);
				continue;
			}
			$parts[] = $segment;
		}
		return implode('/', $parts);
	}
}
