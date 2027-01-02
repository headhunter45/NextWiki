<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Util\PathUtil;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException as FilesNotFoundException;
use OCP\IL10N;

/**
 * Writes the public pages as a static site (HTML, CSS, a small script and
 * attachments) into a folder in Files outside the wiki, to copy to a web host.
 *
 * Pages are rendered in an editor's browser with the shared renderer, the
 * same code as the preview, and sent here as HTML. The server decides which
 * pages and attachments go out: only published revisions of exported pages
 * and the attachments pinned in their manifests, never the working copy.
 *
 * A `.nextwiki-export.json` file in the folder lists what the last export
 * wrote, so a new export rewrites only changed files and removes files it
 * wrote before that are no longer needed. Other files in the folder are left
 * alone.
 */
class ExportService {
	public const STATE_FILE = '.nextwiki-export.json';
	private const ASSETS = ['site.css', 'site.js'];

	public function __construct(
		private PageMapper $pages,
		private WikiService $wikis,
		private RevisionService $revisions,
		private BlobStore $blobs,
		private IRootFolder $rootFolder,
		private IL10N $l10n,
	) {
	}

	/**
	 * Whether a page goes into the static export: it is published, and its
	 * published properties say `publish: true`, or say nothing while the
	 * wiki publishes everything by default.
	 */
	public static function isExported(Wiki $wiki, Page $page): bool {
		if ($page->getPublishedRevId() === null) {
			return false;
		}
		$flag = $page->getPublishFlag();
		if ($flag !== null) {
			return $flag === 1;
		}
		return $wiki->getPublishDefault() === Wiki::PUBLISH_ALL;
	}

	/**
	 * @return list<Page>
	 */
	public function exportedPages(Wiki $wiki): array {
		return array_values(array_filter(
			$this->pages->findPublishedByWiki($wiki->getId()),
			fn (Page $page) => self::isExported($wiki, $page),
		));
	}

	/**
	 * What the browser needs to render the export: each page's published
	 * markdown and the files visitors may link to.
	 *
	 * @return array{folder: ?string, pages: list<array{path: string, address: string, title: string, content: string, frontmatter: ?string, publishedAt: ?int}>, files: list<string>}
	 */
	public function plan(Wiki $wiki): array {
		$pages = $this->exportedPages($wiki);
		$out = [];
		foreach ($pages as $page) {
			$revisionId = $page->getPublishedRevId();
			if ($revisionId === null) {
				continue;
			}
			$out[] = [
				'path' => PublicService::path($page),
				'address' => PublicService::address($page),
				'title' => $page->getPublishedTitle() ?? $page->getTitle(),
				'content' => $this->revisions->content($this->revisions->get($page, $revisionId)),
				'frontmatter' => $page->getPublishedFrontmatter(),
				'publishedAt' => $page->getPublishedAt(),
			];
		}
		return [
			'folder' => $wiki->getSettingsArray()['exportFolder'] ?? null,
			'pages' => $out,
			'files' => PublicService::visibleFiles($pages),
		];
	}

	/**
	 * Writes the export.
	 *
	 * @param array<string, array{html: string, title?: string}> $rendered page path => rendered body
	 * @param list<array<string, mixed>> $nav tree of {label, path?, children?}
	 * @param array<string, string> $data extra JSON files (Bases tables), name => JSON text
	 * @return array{written: int, unchanged: int, removed: int, pages: int, folder: string}
	 */
	public function write(Wiki $wiki, string $userId, array $rendered, array $nav, array $data, string $searchIndex): array {
		$folderPath = $wiki->getSettingsArray()['exportFolder'] ?? null;
		if (!is_string($folderPath) || $folderPath === '') {
			throw new \InvalidArgumentException($this->l10n->t('Choose an export folder in the wiki settings first'));
		}
		$userFolder = $this->rootFolder->getUserFolder($userId);
		$wikiRoot = $this->wikis->rootFolder($wiki, $userId);
		try {
			$target = $userFolder->get($folderPath);
		} catch (FilesNotFoundException) {
			$target = $userFolder->newFolder($folderPath);
		}
		if (!$target instanceof Folder) {
			throw new \InvalidArgumentException($this->l10n->t('The export folder is a file'));
		}
		if ($target->getId() === $wikiRoot->getId() || PathUtil::relative($wikiRoot->getPath(), $target->getPath()) !== null) {
			throw new \InvalidArgumentException($this->l10n->t('The export folder must be outside the wiki folder'));
		}
		if (!$target->isCreatable()) {
			throw new \InvalidArgumentException($this->l10n->t('You cannot write to the export folder'));
		}

		$pages = [];
		$this->addresses = [];
		foreach ($this->exportedPages($wiki) as $page) {
			$pages[PublicService::path($page)] = $page;
			$this->addresses[PublicService::path($page)] = PublicService::address($page);
		}
		$files = [];
		foreach ($pages as $path => $page) {
			if (!isset($rendered[$path])) {
				continue; // The browser didn't send it; leave it out rather than guess.
			}
			$title = $page->getPublishedTitle() ?? $page->getTitle();
			$files[$this->fileFor($path, (string)$wiki->getHomePage())] = $this->pageHtml($wiki, $path, $title, (string)$rendered[$path]['html'], $nav, (string)$wiki->getHomePage());
		}
		$home = (string)$wiki->getHomePage();
		foreach (PublicService::redirects(array_values($pages)) as $from => $to) {
			$fromFile = self::pageFile($from, '');
			$toPath = array_search($to, $this->addresses, true);
			if (!isset($files[$fromFile]) && is_string($toPath) && isset($rendered[$toPath])) {
				$files[$fromFile] = self::redirectHtml($fromFile, $this->fileFor($toPath, $home));
			}
		}
		$manifests = [];
		foreach ($pages as $page) {
			foreach (PublicService::manifest($page) as $attachment => $entry) {
				$manifests[$attachment] = $entry;
			}
		}
		foreach ($data as $name => $json) {
			if (preg_match('/^[a-z0-9-]{1,80}\.json$/', $name) === 1) {
				$files['_data/' . $name] = $json;
			}
		}
		$files['search.json'] = $searchIndex;
		foreach (self::ASSETS as $asset) {
			$source = __DIR__ . '/../../export/' . $asset;
			$files['_assets/' . $asset] = is_file($source) ? (string)file_get_contents($source) : '';
		}

		$previous = $this->readState($target);
		$state = [];
		$written = 0;
		$unchanged = 0;
		foreach ($files as $path => $content) {
			$hash = hash('sha256', $content);
			$state[$path] = $hash;
			if (($previous[$path] ?? null) === $hash && $target->nodeExists($path)) {
				$unchanged++;
				continue;
			}
			$this->put($target, $path, $content);
			$written++;
		}
		foreach ($manifests as $path => $entry) {
			if (!$this->blobs->has($entry['hash'])) {
				continue;
			}
			$state[$path] = $entry['hash'];
			if (($previous[$path] ?? null) === $entry['hash'] && $target->nodeExists($path)) {
				$unchanged++;
				continue;
			}
			$this->put($target, $path, $this->blobs->get($entry['hash']));
			$written++;
		}

		// Remove only files that an earlier export wrote and this one didn't.
		$removed = 0;
		foreach (array_keys($previous) as $path) {
			if (!isset($state[$path]) && $target->nodeExists($path)) {
				$target->get($path)->delete();
				$removed++;
			}
		}
		$this->put($target, self::STATE_FILE, json_encode(['files' => $state], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');
		return ['written' => $written, 'unchanged' => $unchanged, 'removed' => $removed, 'pages' => count($rendered), 'folder' => $folderPath];
	}

	/**
	 * Where a page's HTML goes: `Folder/Page/index.html`, with the home page
	 * at the top as `index.html`.
	 */
	/** @var array<string, string> page path => public address, for the export being written */
	private array $addresses = [];

	private function fileFor(string $path, string $homePage): string {
		return self::pageFile($path, $homePage, $this->addresses[$path] ?? null);
	}

	public static function pageFile(string $path, string $homePage, ?string $address = null): string {
		if ($homePage !== '' && $path === $homePage) {
			return 'index.html';
		}
		return preg_replace('/\.md$/i', '', $address ?? $path) . '/index.html';
	}

	/**
	 * A page that sends visitors from an old address (an alias, or the path
	 * a permalink replaced) on to the page.
	 */
	public static function redirectHtml(string $fromFile, string $toFile): string {
		$from = explode('/', $fromFile);
		array_pop($from);
		$href = str_repeat('../', count($from)) . preg_replace('/index\.html$/', '', $toFile);
		$href = $href === '' ? './' : $href;
		$e = htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		return '<!DOCTYPE html>' . "\n"
			. '<html><head><meta charset="utf-8"><meta name="robots" content="noindex">'
			. '<meta http-equiv="refresh" content="0; url=' . $e . '"><link rel="canonical" href="' . $e . '"></head>'
			. '<body><a href="' . $e . '">' . $e . '</a></body></html>' . "\n";
	}

	/**
	 * The prefix that leads from a page's folder back to the site root.
	 */
	public static function rootPrefix(string $pageFile): string {
		$depth = substr_count($pageFile, '/');
		return $depth === 0 ? './' : str_repeat('../', $depth);
	}

	/**
	 * @param list<array<string, mixed>> $nav
	 */
	private function pageHtml(Wiki $wiki, string $path, string $title, string $body, array $nav, string $homePage): string {
		$file = $this->fileFor($path, $homePage);
		$root = self::rootPrefix($file);
		$e = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$site = $wiki->getTitle();
		$navHtml = $this->navHtml($nav, $root, $path, $homePage, $e);
		return '<!DOCTYPE html>' . "\n"
			. '<html lang="' . $e($this->l10n->getLanguageCode()) . '">' . "\n"
			. '<head>' . "\n"
			. '<meta charset="utf-8">' . "\n"
			. '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
			. '<title>' . $e($title === $site ? $site : $title . ' · ' . $site) . '</title>' . "\n"
			. '<link rel="stylesheet" href="' . $e($root . '_assets/site.css') . '">' . "\n"
			. '</head>' . "\n"
			. '<body data-root="' . $e($root) . '">' . "\n"
			. '<header class="site-header"><a class="site-title" href="' . $e($root) . '">' . $e($site) . '</a>'
			. '<input class="site-search" type="search" placeholder="' . $e($this->l10n->t('Search')) . '" aria-label="' . $e($this->l10n->t('Search')) . '" hidden></header>' . "\n"
			. '<div class="site-layout">' . "\n"
			. '<nav class="site-nav">' . $navHtml . '</nav>' . "\n"
			. '<main class="site-main"><article class="nw-markdown"><h1 class="page-title">' . $e($title) . '</h1>' . "\n"
			. $body . "\n"
			. '</article></main>' . "\n"
			. '</div>' . "\n"
			. '<script src="' . $e($root . '_assets/site.js') . '" defer></script>' . "\n"
			. '</body>' . "\n"
			. '</html>' . "\n";
	}

	/**
	 * @param list<array<string, mixed>> $nodes
	 */
	private function navHtml(array $nodes, string $root, string $current, string $homePage, callable $e): string {
		if ($nodes === []) {
			return '';
		}
		$html = '<ul>';
		foreach ($nodes as $node) {
			$label = is_string($node['label'] ?? null) ? $node['label'] : '';
			$path = is_string($node['path'] ?? null) ? $node['path'] : null;
			$children = is_array($node['children'] ?? null) ? array_values($node['children']) : [];
			$html .= '<li>';
			if ($path !== null) {
				$href = $root . preg_replace('/index\.html$/', '', $this->fileFor($path, $homePage));
				$html .= '<a href="' . $e($href === '' ? './' : $href) . '"' . ($path === $current ? ' aria-current="page"' : '') . '>' . $e($label) . '</a>';
			} else {
				$html .= '<span>' . $e($label) . '</span>';
			}
			$html .= $this->navHtml($children, $root, $current, $homePage, $e);
			$html .= '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * @return array<string, string>
	 */
	private function readState(Folder $target): array {
		try {
			$node = $target->get(self::STATE_FILE);
			if ($node instanceof File) {
				$state = json_decode($node->getContent(), true);
				if (is_array($state) && is_array($state['files'] ?? null)) {
					return array_map('strval', $state['files']);
				}
			}
		} catch (FilesNotFoundException) {
		}
		return [];
	}

	private function put(Folder $target, string $path, string $content): void {
		$path = PathUtil::normalize($path);
		$dir = PathUtil::dirname($path);
		$parent = $target;
		if ($dir !== '') {
			$parent = $target->nodeExists($dir) ? $target->get($dir) : $target->newFolder($dir);
			if (!$parent instanceof Folder) {
				throw new \RuntimeException('Export path ' . $dir . ' is a file');
			}
		}
		$name = basename($path);
		if ($parent->nodeExists($name)) {
			$node = $parent->get($name);
			if ($node instanceof File) {
				$node->putContent($content);
				return;
			}
			$node->delete();
		}
		$parent->newFile($name, $content);
	}
}
