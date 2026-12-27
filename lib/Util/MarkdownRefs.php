<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Util;

/**
 * Extracts what the index needs from a markdown page: outgoing links and
 * embeds, and inline tags. Code blocks, inline code and `%%comments%%` are
 * ignored, like Obsidian does.
 */
class MarkdownRefs {
	/**
	 * Removes fenced code blocks, inline code and Obsidian comments, keeping
	 * line structure so nothing else shifts.
	 */
	public static function stripNonContent(string $body): string {
		// Fenced code blocks (``` or ~~~).
		$body = preg_replace_callback(
			'/^([ \t]*)(`{3,}|~{3,})[^\n]*\n.*?^\1\2[ \t]*$/ms',
			fn (array $m) => str_repeat("\n", substr_count($m[0], "\n")),
			$body
		) ?? $body;
		// Obsidian comments, inline or multi-line.
		$body = preg_replace_callback('/%%.*?%%/s', fn (array $m) => str_repeat("\n", substr_count($m[0], "\n")), $body) ?? $body;
		// Inline code.
		$body = preg_replace('/(`+)(?!`).+?(?<!`)\1(?!`)/s', '', $body) ?? $body;
		return $body;
	}

	/**
	 * @return list<array{target: string, embed: bool}>
	 */
	public static function links(string $body): array {
		$text = self::stripNonContent($body);
		$links = [];
		if (preg_match_all('/(!?)\[\[([^\[\]\n]+?)\]\]/', $text, $matches, PREG_SET_ORDER)) {
			foreach ($matches as $m) {
				$inner = str_replace('\\|', '|', $m[2]);
				$target = trim(explode('|', $inner, 2)[0]);
				if ($target !== '') {
					$links[] = ['target' => $target, 'embed' => $m[1] === '!'];
				}
			}
		}
		if (preg_match_all('/(!?)\[[^\]\n]*\]\(\s*<?([^)\s>]+)>?(?:\s+"[^"]*")?\s*\)/', $text, $matches, PREG_SET_ORDER)) {
			foreach ($matches as $m) {
				$url = $m[2];
				if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $url) || str_starts_with($url, '#')) {
					continue;
				}
				$target = rawurldecode($url);
				$links[] = ['target' => $target, 'embed' => $m[1] === '!'];
			}
		}
		// De-duplicate while keeping order.
		$seen = [];
		$out = [];
		foreach ($links as $link) {
			$key = ($link['embed'] ? '!' : '') . $link['target'];
			if (!isset($seen[$key])) {
				$seen[$key] = true;
				$out[] = $link;
			}
		}
		return $out;
	}

	/**
	 * Inline `#tags` (without the `#`). Frontmatter tags are read separately.
	 *
	 * @return list<string>
	 */
	public static function inlineTags(string $body): array {
		$text = self::stripNonContent($body);
		// Ignore link targets and URLs, which may contain #fragments.
		$text = preg_replace('/\[\[[^\]]*\]\]|\]\([^)]*\)|https?:\/\/\S+/', ' ', $text) ?? $text;
		$tags = [];
		if (preg_match_all('/(?:^|[\s(])#([\p{L}\p{N}_\/-]*[\p{L}_\/-][\p{L}\p{N}_\/-]*)/u', $text, $matches)) {
			foreach ($matches[1] as $tag) {
				$tag = rtrim($tag, '/');
				if ($tag !== '') {
					$tags[strtolower($tag)] = $tag;
				}
			}
		}
		return array_values($tags);
	}

	/**
	 * Contents of fenced `base` code blocks (Bases embedded in a note).
	 *
	 * @return list<string>
	 */
	public static function baseBlocks(string $body): array {
		if (preg_match_all('/^([ \t]*)(`{3,}|~{3,})[ \t]*base[ \t]*\n(.*?)^\1\2[ \t]*$/ms', $body, $m) === false) {
			return [];
		}
		return $m[3];
	}

	/**
	 * Removes heading (`#Heading`), block (`#^id`) and alias parts from a link
	 * target, leaving the file part.
	 */
	public static function targetFile(string $target): string {
		$target = explode('|', $target, 2)[0];
		$hash = strpos($target, '#');
		if ($hash !== false) {
			$target = substr($target, 0, $hash);
		}
		return trim($target);
	}
}
