<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Util;

/**
 * Splits and reads YAML frontmatter (Obsidian properties).
 *
 * The server only needs a handful of properties (title, tags, aliases,
 * publish, permalink, uid), and Obsidian properties are flat: text, numbers,
 * checkboxes, dates and lists. This reader handles that subset so the app
 * needs no bundled YAML library. Anything it can't read is skipped; the raw
 * frontmatter text is kept and the browser parses it in full.
 */
class Frontmatter {
	/**
	 * @return array{raw: ?string, body: string}
	 */
	public static function split(string $markdown): array {
		$text = str_starts_with($markdown, "\u{FEFF}") ? substr($markdown, 3) : $markdown;
		if (!preg_match('/^---[ \t]*\r?\n/', $text, $open)) {
			return ['raw' => null, 'body' => $markdown];
		}
		$rest = substr($text, strlen($open[0]));
		if (preg_match('/^(---|\.\.\.)[ \t]*(\r?\n|$)/m', $rest, $close, PREG_OFFSET_CAPTURE)) {
			$offset = $close[0][1];
			$raw = substr($rest, 0, $offset);
			$body = substr($rest, $offset + strlen($close[0][0]));
			return ['raw' => rtrim($raw, "\r\n"), 'body' => $body];
		}
		return ['raw' => null, 'body' => $markdown];
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function parse(?string $raw): array {
		if ($raw === null || trim($raw) === '') {
			return [];
		}
		$lines = preg_split('/\r?\n/', $raw) ?: [];
		$result = [];
		$currentKey = null;
		foreach ($lines as $line) {
			if (trim($line) === '' || preg_match('/^\s*#/', $line)) {
				continue;
			}
			// Block list item belonging to the previous key.
			if ($currentKey !== null && preg_match('/^\s*-\s*(.*)$/', $line, $m)) {
				if (!is_array($result[$currentKey])) {
					$result[$currentKey] = [];
				}
				$result[$currentKey][] = self::scalar($m[1]);
				continue;
			}
			// Indented line that isn't a list item: nested map, not supported.
			if (preg_match('/^\s+/', $line)) {
				if ($currentKey !== null && $result[$currentKey] === null) {
					unset($result[$currentKey]);
				}
				$currentKey = null;
				continue;
			}
			if (!preg_match('/^("[^"]+"|\'[^\']+\'|[^:#][^:]*?)\s*:(?:\s+(.*)|\s*)$/', $line, $m)) {
				$currentKey = null;
				continue;
			}
			$key = trim($m[1], "\"' ");
			$value = isset($m[2]) ? trim($m[2]) : '';
			if ($value === '') {
				$result[$key] = null;
				$currentKey = $key;
				continue;
			}
			$currentKey = null;
			if (str_starts_with($value, '[') && str_ends_with($value, ']')) {
				$result[$key] = self::flowList(substr($value, 1, -1));
			} elseif ($value === '|' || $value === '>' || $value === '|-' || $value === '>-') {
				// Block scalars are rare in properties; skip them.
				continue;
			} else {
				$result[$key] = self::scalar($value);
			}
		}
		return $result;
	}

	/**
	 * Reads a property as a list of strings (tags, aliases).
	 *
	 * @param array<string, mixed> $props
	 * @return list<string>
	 */
	public static function stringList(array $props, string $key): array {
		$value = $props[$key] ?? null;
		if ($value === null) {
			return [];
		}
		if (!is_array($value)) {
			$value = preg_split('/[,\s]+/', (string)$value) ?: [];
		}
		$out = [];
		foreach ($value as $item) {
			if ($item === null || is_array($item)) {
				continue;
			}
			$item = trim((string)$item);
			if ($item !== '') {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * Reads `publish` as true, false or null (not set).
	 *
	 * @param array<string, mixed> $props
	 */
	public static function publishFlag(array $props): ?bool {
		if (!array_key_exists('publish', $props)) {
			return null;
		}
		$value = $props['publish'];
		if (is_bool($value)) {
			return $value;
		}
		if (is_string($value)) {
			$lower = strtolower($value);
			if (in_array($lower, ['true', 'yes', 'on'], true)) {
				return true;
			}
			if (in_array($lower, ['false', 'no', 'off'], true)) {
				return false;
			}
		}
		return null;
	}

	/**
	 * @return list<mixed>
	 */
	private static function flowList(string $inner): array {
		$items = [];
		$current = '';
		$quote = null;
		$len = strlen($inner);
		for ($i = 0; $i < $len; $i++) {
			$ch = $inner[$i];
			if ($quote !== null) {
				$current .= $ch;
				if ($ch === $quote) {
					$quote = null;
				}
				continue;
			}
			if ($ch === '"' || $ch === "'") {
				$quote = $ch;
				$current .= $ch;
				continue;
			}
			if ($ch === ',') {
				$items[] = $current;
				$current = '';
				continue;
			}
			$current .= $ch;
		}
		if (trim($current) !== '') {
			$items[] = $current;
		}
		return array_values(array_map(fn (string $item) => self::scalar(trim($item)), array_filter($items, fn ($i) => trim($i) !== '')));
	}

	private static function scalar(string $value): mixed {
		$value = trim($value);
		if ($value === '') {
			return null;
		}
		if ((str_starts_with($value, '"') && str_ends_with($value, '"') && strlen($value) >= 2)) {
			$decoded = json_decode($value);
			return is_string($decoded) ? $decoded : substr($value, 1, -1);
		}
		if (str_starts_with($value, "'") && str_ends_with($value, "'") && strlen($value) >= 2) {
			return str_replace("''", "'", substr($value, 1, -1));
		}
		// Strip a trailing comment.
		$value = preg_replace('/\s+#.*$/', '', $value) ?? $value;
		$lower = strtolower($value);
		if ($lower === 'true') {
			return true;
		}
		if ($lower === 'false') {
			return false;
		}
		if ($lower === 'null' || $value === '~') {
			return null;
		}
		if (preg_match('/^-?\d+$/', $value)) {
			return (int)$value;
		}
		if (preg_match('/^-?\d+\.\d+$/', $value)) {
			return (float)$value;
		}
		return $value;
	}
}
