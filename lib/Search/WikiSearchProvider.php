<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Search;

use OCA\NextWiki\AppInfo\Application;
use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Service\WikiService;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Search\IProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use OCP\Search\SearchResultEntry;

/**
 * Finds wiki pages from Nextcloud's search, by title, path or tag. Editors
 * find the pages as they are; readers find only published pages.
 */
class WikiSearchProvider implements IProvider {
	public function __construct(
		private WikiService $wikis,
		private PageMapper $pages,
		private IURLGenerator $urls,
		private IL10N $l10n,
	) {
	}

	public function getId(): string {
		return Application::APP_ID;
	}

	public function getName(): string {
		return $this->l10n->t('Wiki pages');
	}

	public function getOrder(string $route, array $routeParameters): ?int {
		// First inside the wiki itself, otherwise after files.
		return str_starts_with($route, Application::APP_ID . '.') ? -1 : 35;
	}

	public function search(IUser $user, ISearchQuery $query): SearchResult {
		$edit = [];
		$read = [];
		$titles = [];
		foreach ($this->wikis->listForUser($user->getUID()) as $wiki) {
			$titles[$wiki->getId()] = $wiki->getTitle();
			if ($wiki->canEdit()) {
				$edit[] = $wiki->getId();
			} else {
				$read[] = $wiki->getId();
			}
		}
		$offset = max(0, (int)$query->getCursor());
		$limit = max(1, $query->getLimit());
		$found = $this->pages->search($edit, $read, $query->getTerm(), $limit, $offset);
		$editable = array_fill_keys($edit, true);
		$entries = array_map(function (Page $page) use ($titles, $editable): SearchResultEntry {
			$published = !isset($editable[$page->getWikiId()]);
			$path = $published ? ($page->getPublishedPath() ?? $page->getPath()) : $page->getPath();
			$title = $published ? ($page->getPublishedTitle() ?? $page->getTitle()) : $page->getTitle();
			return new SearchResultEntry(
				'',
				$title,
				($titles[$page->getWikiId()] ?? '') . ' · ' . $path,
				$this->pageUrl($page->getWikiId(), $path),
				$this->urls->imagePath(Application::APP_ID, 'app-dark.svg'),
			);
		}, $found);
		return count($found) < $limit
			? SearchResult::complete($this->getName(), $entries)
			: SearchResult::paginated($this->getName(), $entries, $offset + count($found));
	}

	private function pageUrl(int $wikiId, string $path): string {
		$encoded = implode('/', array_map('rawurlencode', explode('/', $path)));
		return rtrim($this->urls->linkToRoute('nextwiki.page.index'), '/') . '/w/' . $wikiId . '/' . $encoded;
	}
}
