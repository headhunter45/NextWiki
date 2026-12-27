<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Util;

/**
 * Changes top-level properties in a note's YAML frontmatter while leaving the
 * rest of the file byte for byte: other keys, their order, comments, quoting
 * and the note body. Only the keys being changed are rewritten.
 */
class FrontmatterEditor {
	private const RESERVED = ['true', 'false', 'null', 'yes', 'no', 'on', 'off', '~', 'y', 'n'];

	/**
	 * @param array<string, mixed> $patch key => new value; null removes the key.
	 *                                    Values may be scalars, lists, arrays or stdClass maps.
	 */
	public static function apply(string $content, array $patch): string {
		if ($patch === []) {
			return $content;
		}
		$eol = str_contains($content, "\r\n") ? "\r\n" : "\n";
		$lines = preg_split('/\r?\n/', $content) ?: [];

		$start = null;
		$end = null;
		if (($lines[0] ?? null) === '---') {
			for ($i = 1; $i < count($lines); $i++) {
				if ($lines[$i] === '---' || $lines[$i] === '...') {
					$start = 1;
					$end = $i;
					break;
				}
			}
		}

		if ($start === null || $end === null) {
			$block = [];
			foreach ($patch as $key => $value) {
				if ($value !== null) {
					array_push($block, ...self::emit((string)$key, $value));
				}
			}
			if ($block === []) {
				return $content;
			}
			return implode($eol, array_merge(['---'], $block, ['---'])) . $eol . $content;
		}

		$yaml = array_slice($lines, $start, $end - $start);
		$blocks = self::blocks($yaml);
		foreach ($patch as $key => $value) {
			$key = (string)$key;
			$new = $value === null ? [] : self::emit($key, $value);
			$index = null;
			foreach ($blocks as $i => $block) {
				if ($block['key'] === $key) {
					$index = $i;
					break;
				}
			}
			if ($index !== null) {
				$blocks[$index]['lines'] = $new;
			} elseif ($new !== []) {
				$blocks[] = ['key' => $key, 'lines' => $new];
			}
		}
		$out = [];
		foreach ($blocks as $block) {
			array_push($out, ...$block['lines']);
		}
		$result = array_merge(['---'], $out, array_slice($lines, $end));
		return implode($eol, $result);
	}

	/**
	 * Splits frontmatter lines into top-level key blocks. Lines before the
	 * first key (comments) form a block without a key.
	 *
	 * @param list<string> $lines
	 * @return list<array{key: ?string, lines: list<string>}>
	 */
	private static function blocks(array $lines): array {
		$blocks = [['key' => null, 'lines' => []]];
		foreach ($lines as $line) {
			$key = self::topLevelKey($line);
			if ($key !== null) {
				$blocks[] = ['key' => $key, 'lines' => [$line]];
			} else {
				$blocks[count($blocks) - 1]['lines'][] = $line;
			}
		}
		return $blocks;
	}

	private static function topLevelKey(string $line): ?string {
		if ($line === '' || $line[0] === ' ' || $line[0] === "\t" || $line[0] === '#' || str_starts_with($line, '- ') || $line === '-') {
			return null;
		}
		if (preg_match('/^"((?:[^"\\\\]|\\\\.)*)"\s*:(?:\s|$)/', $line, $m)) {
			$decoded = json_decode('"' . $m[1] . '"');
			return is_string($decoded) ? $decoded : $m[1];
		}
		if (preg_match("/^'((?:[^']|'')*)'\\s*:(?:\\s|$)/", $line, $m)) {
			return str_replace("''", "'", $m[1]);
		}
		if (preg_match('/^([^:#]+?)\s*:(?:\s|$)/', $line, $m)) {
			return $m[1];
		}
		return null;
	}

	/**
	 * @return list<string>
	 */
	public static function emit(string $key, mixed $value): array {
		$k = self::scalar($key);
		if (self::isMap($value)) {
			$items = self::mapItems($value);
			if ($items === []) {
				return [$k . ': {}'];
			}
			return array_merge([$k . ':'], self::indent(self::emitMap($items), '  '));
		}
		if (is_array($value)) {
			if ($value === []) {
				return [$k . ': []'];
			}
			return array_merge([$k . ':'], self::indent(self::emitList($value), '  '));
		}
		return [$k . ': ' . self::scalar($value)];
	}

	/**
	 * @param array<string, mixed> $items
	 * @return list<string>
	 */
	private static function emitMap(array $items): array {
		$out = [];
		foreach ($items as $key => $value) {
			array_push($out, ...self::emit((string)$key, $value));
		}
		return $out;
	}

	/**
	 * @param array<array-key, mixed> $list
	 * @return list<string>
	 */
	private static function emitList(array $list): array {
		$out = [];
		foreach ($list as $value) {
			if (self::isMap($value) && self::mapItems($value) !== []) {
				$lines = self::emitMap(self::mapItems($value));
				$out[] = '- ' . $lines[0];
				array_push($out, ...self::indent(array_slice($lines, 1), '  '));
			} elseif (is_array($value) && $value !== [] && !self::isMap($value)) {
				$lines = self::emitList($value);
				$out[] = '- ' . $lines[0];
				array_push($out, ...self::indent(array_slice($lines, 1), '  '));
			} elseif (self::isMap($value)) {
				$out[] = '- {}';
			} elseif (is_array($value)) {
				$out[] = '- []';
			} else {
				$out[] = '- ' . self::scalar($value);
			}
		}
		return $out;
	}

	private static function isMap(mixed $value): bool {
		return $value instanceof \stdClass || (is_array($value) && $value !== [] && !array_is_list($value));
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function mapItems(mixed $value): array {
		return $value instanceof \stdClass ? get_object_vars($value) : (array)$value;
	}

	/**
	 * @param list<string> $lines
	 * @return list<string>
	 */
	private static function indent(array $lines, string $prefix): array {
		return array_map(fn ($l) => $prefix . $l, $lines);
	}

	private static function scalar(mixed $value): string {
		if ($value === null) {
			return 'null';
		}
		if (is_bool($value)) {
			return $value ? 'true' : 'false';
		}
		if (is_int($value)) {
			return (string)$value;
		}
		if (is_float($value)) {
			$s = json_encode($value);
			return is_string($s) ? $s : (string)$value;
		}
		$s = (string)$value;
		$plain = $s !== ''
			&& preg_match('/^[\p{L}\p{N}_][\p{L}\p{N} _.\/-]*$/u', $s) === 1
			&& !str_ends_with($s, ' ')
			&& !in_array(strtolower($s), self::RESERVED, true)
			&& !is_numeric($s)
			&& preg_match('/^\d{4}-\d{2}-\d{2}/', $s) !== 1;
		if ($plain) {
			return $s;
		}
		return json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '""';
	}
}
