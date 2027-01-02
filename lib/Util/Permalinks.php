<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Util;

/**
 * Public addresses of pages, as Obsidian Publish has them: a `permalink`
 * property sets the address, and each entry in `aliases` becomes an old
 * address that redirects to it. Only published properties count, so a new
 * permalink takes effect when the page is published.
 */
final class Permalinks {
	/**
	 * A property value as a usable address, or null: letters, digits, spaces
	 * and `-_.~/`, no empty or `..` segments, and nothing that clashes with
	 * the export's own files.
	 */
	public static function clean(mixed $value): ?string {
		if (!is_string($value)) {
			return null;
		}
		$value = trim(str_replace('\\', '/', $value), " \t/");
		if ($value === '' || mb_strlen($value) > 200 || preg_match('#^[\p{L}\p{N} _.~/-]+$#u', $value) !== 1) {
			return null;
		}
		$segments = explode('/', $value);
		foreach ($segments as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..') {
				return null;
			}
		}
		if (str_starts_with($segments[0], '_') || $value === 'search.json' || $value === 'index.html') {
			return null;
		}
		return $value;
	}

	/**
	 * The page's permalink from its published properties, if it has one.
	 *
	 * @param array<string, mixed> $props
	 */
	public static function permalink(array $props): ?string {
		return self::clean($props['permalink'] ?? null);
	}

	/**
	 * Old addresses that redirect to the page.
	 *
	 * @param array<string, mixed> $props
	 * @return list<string>
	 */
	public static function aliases(array $props): array {
		$out = [];
		$value = $props['aliases'] ?? null;
		// A single alias may hold spaces, so don't split it like tags.
		$list = is_array($value) ? $value : ($value === null ? [] : [$value]);
		foreach ($list as $alias) {
			$clean = self::clean($alias);
			if ($clean !== null) {
				$out[] = $clean;
			}
		}
		return array_values(array_unique($out));
	}

	/** Compares addresses the way people type them: no `.md`, any case. */
	public static function key(string $address): string {
		return mb_strtolower(preg_replace('/\.md$/i', '', trim($address, '/')) ?? $address);
	}
}
