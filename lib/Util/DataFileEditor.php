<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Util;

/**
 * Adds and changes rows of CSV and JSON data files while keeping the file
 * as it was written: in a CSV, rows nobody touched keep their exact text,
 * and the delimiter and line endings stay; a JSON file keeps its
 * indentation, or stays on one line if it was written that way.
 */
class DataFileEditor {
	/**
	 * @param array<string, mixed> $row
	 */
	public static function addRow(string $path, string $content, string $pointer, array $row): string {
		self::checkKeys($row);
		if (self::isCsv($path)) {
			return self::csvAdd($content, $row);
		}
		return self::jsonEdit($path, $content, $pointer, function (array $list) use ($row): array {
			$list[] = $row;
			return [$list, 1];
		})[0];
	}

	/**
	 * Changes every row whose `$key` equals `$value` (compared as text).
	 * A null in the patch clears the field in a CSV and removes it in JSON.
	 *
	 * @param array<string, mixed> $patch
	 * @return array{content: string, count: int}
	 */
	public static function updateRows(string $path, string $content, string $pointer, string $key, mixed $value, array $patch): array {
		self::checkKeys($patch);
		if (self::isCsv($path)) {
			return self::csvUpdate($content, $key, $value, $patch);
		}
		[$updated, $count] = self::jsonEdit($path, $content, $pointer, function (array $list) use ($key, $value, $patch): array {
			$count = 0;
			foreach ($list as $i => $item) {
				if (is_array($item) && array_key_exists($key, $item) && self::same($item[$key], $value)) {
					foreach ($patch as $field => $new) {
						if ($new === null) {
							unset($item[$field]);
						} else {
							$item[$field] = $new;
						}
					}
					$list[$i] = $item;
					$count++;
				}
			}
			return [$list, $count];
		});
		return ['content' => $count > 0 ? $updated : $content, 'count' => $count];
	}

	private static function isCsv(string $path): bool {
		return preg_match('/\.csv$/i', $path) === 1;
	}

	/**
	 * @param array<array-key, mixed> $fields
	 */
	private static function checkKeys(array $fields): void {
		if ($fields === []) {
			throw new \InvalidArgumentException('Give at least one field');
		}
		foreach (array_keys($fields) as $key) {
			if (!is_string($key) || trim($key) === '' || strlen($key) > 200 || preg_match('/[\r\n]/', $key) === 1) {
				throw new \InvalidArgumentException('Field names must be short single-line text');
			}
		}
	}

	private static function same(mixed $a, mixed $b): bool {
		return self::text($a) === self::text($b);
	}

	private static function text(mixed $value): string {
		if ($value === null) {
			return '';
		}
		if (is_bool($value)) {
			return $value ? 'true' : 'false';
		}
		if (is_scalar($value)) {
			return (string)$value;
		}
		return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '';
	}

	/**
	 * @param callable(array<int, mixed>): array{0: array<int, mixed>, 1: int} $edit
	 * @return array{0: string, 1: int}
	 */
	private static function jsonEdit(string $path, string $content, string $pointer, callable $edit): array {
		$data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
		$keys = array_values(array_filter(explode('.', $pointer), fn (string $k) => $k !== ''));
		$target = &$data;
		foreach ($keys as $key) {
			if (!is_array($target) || !array_key_exists($key, $target)) {
				throw new \InvalidArgumentException($path . ' has nothing at "' . $pointer . '"');
			}
			$target = &$target[$key];
		}
		if (!is_array($target) || !array_is_list($target)) {
			throw new \InvalidArgumentException($path . ($pointer !== '' ? '#' . $pointer : '') . ' is not a list');
		}
		[$list, $count] = $edit($target);
		$target = $list;
		unset($target);
		return [self::jsonEncode($data, $content), $count];
	}

	private static function jsonEncode(mixed $data, string $original): string {
		$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
		$trailing = preg_match('/\R$/', $original) === 1 ? "\n" : '';
		if (preg_match('/^[ \t]*[\[{][ \t]*\R/', $original) !== 1) {
			return json_encode($data, $flags) . $trailing;
		}
		$indent = preg_match('/\R([ \t]+)\S/', $original, $m) === 1 ? $m[1] : '  ';
		$pretty = json_encode($data, $flags | JSON_PRETTY_PRINT);
		// PHP indents with four spaces; use the file's own indentation.
		$pretty = preg_replace_callback('/^((?: {4})+)/m', fn (array $m) => str_repeat($indent, intdiv(strlen($m[1]), 4)), $pretty) ?? $pretty;
		if (str_contains($original, "\r\n")) {
			$pretty = str_replace("\n", "\r\n", $pretty);
			$trailing = $trailing === '' ? '' : "\r\n";
		}
		return $pretty . $trailing;
	}

	/**
	 * Splits a CSV into its header and records, keeping each record's raw text.
	 *
	 * @return array{delimiter: string, eol: string, header: list<string>, headerText: string, records: list<array{fields: list<string>, raw: string}>, trailing: bool}
	 */
	private static function csvParse(string $content): array {
		$eol = str_contains($content, "\r\n") ? "\r\n" : "\n";
		$firstLine = strtok($content, "\r\n") ?: '';
		$delimiter = ',';
		foreach ([';', "\t"] as $candidate) {
			if (substr_count($firstLine, $candidate) > substr_count($firstLine, $delimiter)) {
				$delimiter = $candidate;
			}
		}
		$stream = fopen('php://memory', 'r+');
		if ($stream === false) {
			throw new \RuntimeException('Could not read the CSV');
		}
		fwrite($stream, $content);
		rewind($stream);
		$header = null;
		$headerText = '';
		$records = [];
		$start = 0;
		while (($fields = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
			$end = ftell($stream);
			$raw = rtrim(substr($content, $start, (int)$end - $start), "\r\n");
			$start = (int)$end;
			if ($fields === [null]) {
				continue; // A blank line.
			}
			$fields = array_map(fn ($f) => (string)$f, $fields);
			if ($header === null) {
				$header = $fields;
				$headerText = $raw;
			} else {
				$records[] = ['fields' => $fields, 'raw' => $raw];
			}
		}
		fclose($stream);
		return [
			'delimiter' => $delimiter,
			'eol' => $eol,
			'header' => $header ?? [],
			'headerText' => $headerText,
			'records' => $records,
			'trailing' => $content === '' || preg_match('/\R$/', $content) === 1,
		];
	}

	/**
	 * @param list<string> $fields
	 */
	private static function csvLine(array $fields, string $delimiter): string {
		$stream = fopen('php://memory', 'r+');
		if ($stream === false) {
			throw new \RuntimeException('Could not write the CSV');
		}
		fputcsv($stream, $fields, $delimiter, '"', '', "\n");
		rewind($stream);
		$line = stream_get_contents($stream) ?: '';
		fclose($stream);
		return rtrim($line, "\n");
	}

	/**
	 * @param array{delimiter: string, eol: string, header: list<string>, headerText: string, records: list<array{fields: list<string>, raw: string}>, trailing: bool} $csv
	 */
	private static function csvJoin(array $csv): string {
		$lines = [$csv['headerText'], ...array_map(fn (array $r) => $r['raw'], $csv['records'])];
		return implode($csv['eol'], $lines) . ($csv['trailing'] ? $csv['eol'] : '');
	}

	/**
	 * Adds columns the patch or row names that the header lacks, at the end.
	 *
	 * @param array{delimiter: string, eol: string, header: list<string>, headerText: string, records: list<array{fields: list<string>, raw: string}>, trailing: bool} $csv
	 * @param list<string> $names
	 * @return array{delimiter: string, eol: string, header: list<string>, headerText: string, records: list<array{fields: list<string>, raw: string}>, trailing: bool}
	 */
	private static function csvWiden(array $csv, array $names): array {
		$missing = array_values(array_diff($names, $csv['header']));
		if ($missing === []) {
			return $csv;
		}
		$csv['header'] = [...$csv['header'], ...$missing];
		$csv['headerText'] = self::csvLine($csv['header'], $csv['delimiter']);
		foreach ($csv['records'] as $i => $record) {
			$csv['records'][$i]['raw'] .= str_repeat($csv['delimiter'], count($missing));
			$csv['records'][$i]['fields'] = [...$record['fields'], ...array_fill(0, count($missing), '')];
		}
		return $csv;
	}

	/**
	 * @param array<string, mixed> $row
	 */
	private static function csvAdd(string $content, array $row): string {
		$csv = self::csvParse($content);
		if ($csv['header'] === []) {
			$csv['header'] = array_keys($row);
			$csv['headerText'] = self::csvLine($csv['header'], $csv['delimiter']);
		}
		$csv = self::csvWiden($csv, array_keys($row));
		$fields = array_map(fn (string $name) => self::text($row[$name] ?? null), $csv['header']);
		$csv['records'][] = ['fields' => $fields, 'raw' => self::csvLine($fields, $csv['delimiter'])];
		return self::csvJoin($csv);
	}

	/**
	 * @param array<string, mixed> $patch
	 * @return array{content: string, count: int}
	 */
	private static function csvUpdate(string $content, string $key, mixed $value, array $patch): array {
		$csv = self::csvParse($content);
		$column = array_search($key, $csv['header'], true);
		if ($column === false) {
			return ['content' => $content, 'count' => 0];
		}
		$matches = array_keys(array_filter($csv['records'], fn (array $r) => ($r['fields'][$column] ?? '') === self::text($value)));
		if ($matches === []) {
			return ['content' => $content, 'count' => 0];
		}
		$csv = self::csvWiden($csv, array_keys($patch));
		foreach ($matches as $i) {
			$fields = $csv['records'][$i]['fields'];
			foreach ($patch as $name => $new) {
				$fields[(int)array_search($name, $csv['header'], true)] = self::text($new);
			}
			$csv['records'][$i] = ['fields' => $fields, 'raw' => self::csvLine($fields, $csv['delimiter'])];
		}
		return ['content' => self::csvJoin($csv), 'count' => count($matches)];
	}
}
