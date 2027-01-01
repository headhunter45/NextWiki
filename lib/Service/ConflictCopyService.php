<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\Revision;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Util\PathUtil;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException as FilesNotFoundException;
use OCP\Files\NotPermittedException;

/**
 * Conflicted copies that Nextcloud's desktop client leaves beside a page
 * ("Page (conflicted copy 2027-01-01 101500).md") when two people changed
 * it at once. The wiki hides them from the page tree; this finds a page's
 * copies so an editor can keep the page, use the copy or merge the two.
 */
class ConflictCopyService {
	public function __construct(
		private WikiService $wikis,
		private PageService $pages,
		private RevisionService $revisions,
	) {
	}

	/**
	 * The page's conflicted copies, newest first.
	 *
	 * @return list<array{path: string, mtime: int, size: int}>
	 */
	public function copies(Wiki $wiki, Page $page, string $userId): array {
		$folder = $this->folderOf($wiki, $page->getPath(), $userId);
		if ($folder === null) {
			return [];
		}
		$dir = PathUtil::dirname($page->getPath());
		$out = [];
		foreach ($folder->getDirectoryListing() as $node) {
			$relative = $dir === '' ? $node->getName() : $dir . '/' . $node->getName();
			if ($node instanceof File && PathUtil::conflictOriginal($relative) === $page->getPath()) {
				$out[] = ['path' => $relative, 'mtime' => (int)$node->getMTime(), 'size' => (int)$node->getSize()];
			}
		}
		usort($out, fn ($a, $b) => $b['mtime'] <=> $a['mtime']);
		return $out;
	}

	/**
	 * The copy's text, and the page's text from before the conflict as far
	 * as history shows, for a three-way merge.
	 *
	 * @return array{path: string, content: string, mtime: int, base: ?string}
	 */
	public function compare(Wiki $wiki, Page $page, string $copyPath, string $userId): array {
		$copy = $this->copyFile($wiki, $page, $copyPath, $userId);
		$mtime = (int)$copy->getMTime();
		$head = $page->getHeadRevId();
		$base = null;
		foreach ($this->revisions->history($page, 50) as $revision) {
			// The newest version older than the copy, other than the page as it is now.
			if ($revision->getId() !== $head && $revision->getCreatedAt() <= $mtime) {
				$base = $this->revisions->content($revision);
				break;
			}
		}
		return ['path' => PathUtil::normalize($copyPath), 'content' => $copy->getContent(), 'mtime' => $mtime, 'base' => $base];
	}

	/**
	 * Settles a conflict: with content, saves it as the page (the copy's text
	 * or a merge of both); without, keeps the page as it is. Either way the
	 * copy goes to the trash.
	 *
	 * @throws ConflictException when the page changed since it was loaded
	 */
	public function resolve(Wiki $wiki, Page $page, string $copyPath, ?string $content, ?string $etag, string $userId): Page {
		$copy = $this->copyFile($wiki, $page, $copyPath, $userId);
		if (!$copy->isDeletable()) {
			throw new NotPermittedException('You cannot remove the conflicted copy');
		}
		if ($content !== null) {
			$page = $this->pages->save($wiki, $page, $content, $etag, $userId, 'Resolved a conflicted copy');
		}
		WriteContext::run(Revision::SOURCE_WEB, 'Removed a conflicted copy', function () use ($copy) {
			$copy->delete();
		});
		return $page;
	}

	private function copyFile(Wiki $wiki, Page $page, string $copyPath, string $userId): File {
		$relative = PathUtil::normalize($copyPath);
		if (PathUtil::conflictOriginal($relative) !== $page->getPath()) {
			throw new \InvalidArgumentException('That file is not a conflicted copy of this page');
		}
		try {
			$node = $this->wikis->rootFolder($wiki, $userId)->get($relative);
		} catch (FilesNotFoundException) {
			throw new NotFoundException('The conflicted copy no longer exists');
		}
		if (!$node instanceof File) {
			throw new NotFoundException('The conflicted copy no longer exists');
		}
		return $node;
	}

	private function folderOf(Wiki $wiki, string $path, string $userId): ?Folder {
		$root = $this->wikis->rootFolder($wiki, $userId);
		$dir = PathUtil::dirname($path);
		if ($dir === '') {
			return $root;
		}
		try {
			$node = $root->get($dir);
		} catch (FilesNotFoundException) {
			return null;
		}
		return $node instanceof Folder ? $node : null;
	}
}
