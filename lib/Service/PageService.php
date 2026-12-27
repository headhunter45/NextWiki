<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\Db\Draft;
use OCA\NextWiki\Db\DraftMapper;
use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\PageMapper;
use OCA\NextWiki\Db\Revision;
use OCA\NextWiki\Db\Wiki;
use OCA\NextWiki\Util\PathUtil;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException as FilesNotFoundException;

/**
 * Page operations behind the editor: reading the working copy, saving with a
 * conflict check, creating pages, restoring revisions and personal drafts.
 */
class PageService {
	public function __construct(
		private PageMapper $pages,
		private DraftMapper $drafts,
		private WikiService $wikis,
		private IndexService $index,
		private RevisionService $revisions,
		private ITimeFactory $time,
	) {
	}

	/**
	 * @throws NotFoundException
	 */
	public function find(Wiki $wiki, string $path): Page {
		$page = $this->pages->findByPath($wiki->getId(), PathUtil::normalize($path));
		if ($page === null) {
			throw new NotFoundException('Page not found');
		}
		return $page;
	}

	/**
	 * Published pages stay reachable after their file is deleted.
	 *
	 * @throws NotFoundException
	 */
	public function findIncludingDeleted(Wiki $wiki, string $path): Page {
		$page = $this->pages->findByPath($wiki->getId(), PathUtil::normalize($path), true);
		if ($page === null) {
			throw new NotFoundException('Page not found');
		}
		return $page;
	}

	/**
	 * @throws NotFoundException
	 */
	public function file(Wiki $wiki, Page $page): File {
		$root = $this->wikis->rootFolder($wiki);
		$node = $root->getFirstNodeById($page->getFileId());
		if (!$node instanceof File) {
			try {
				$node = $root->get($page->getPath());
			} catch (FilesNotFoundException) {
				throw new NotFoundException('The page file no longer exists');
			}
		}
		if (!$node instanceof File) {
			throw new NotFoundException('The page file no longer exists');
		}
		return $node;
	}

	/**
	 * @return array{content: string, etag: string}
	 */
	public function working(Wiki $wiki, Page $page): array {
		$file = $this->file($wiki, $page);
		return ['content' => $file->getContent(), 'etag' => $file->getEtag()];
	}

	/**
	 * Writes the editor's content to the vault file. When the file changed
	 * since the editor loaded it (another tab, Obsidian, sync), nothing is
	 * written and the caller gets the current content to merge with.
	 *
	 * @throws ConflictException
	 */
	public function save(Wiki $wiki, Page $page, string $content, ?string $baseEtag, string $userId, ?string $message = null, string $source = Revision::SOURCE_WEB): Page {
		$file = $this->file($wiki, $page);
		if ($baseEtag !== null && $baseEtag !== '' && $file->getEtag() !== $baseEtag) {
			$current = $file->getContent();
			if ($current !== $content) {
				throw new ConflictException($current, $file->getEtag(), $page->getHeadRevId());
			}
		}
		$relative = $page->getPath();
		WriteContext::run($source, $message, function () use ($file, $content) {
			$file->putContent($content);
		});
		// The file listener normally records this write; doing it here too is a
		// no-op when it already did, and covers setups where events are delayed.
		$page = $this->index->upsert($wiki, $file, $relative, $userId, $source, $message);
		$this->deleteDraft($page, $userId);
		return $page;
	}

	/**
	 * @throws \InvalidArgumentException
	 */
	public function create(Wiki $wiki, string $path, string $content, string $userId): Page {
		$path = PathUtil::normalize($path);
		if (!PathUtil::isMarkdown($path)) {
			$path .= '.md';
		}
		if (PathUtil::isIgnored($path)) {
			throw new \InvalidArgumentException('Hidden folders and file names starting with a dot are not part of the wiki');
		}
		$root = $this->wikis->rootFolder($wiki);
		if ($root->nodeExists($path)) {
			throw new \InvalidArgumentException('A page with that name already exists');
		}
		$dir = PathUtil::dirname($path);
		$parent = $root;
		if ($dir !== '') {
			$parent = $root->nodeExists($dir) ? $root->get($dir) : $root->newFolder($dir);
			if (!$parent instanceof Folder) {
				throw new \InvalidArgumentException('The parent path is a file');
			}
		}
		$file = WriteContext::run(Revision::SOURCE_WEB, 'Created page', fn () => $parent->newFile(basename($path), $content));
		return $this->index->upsert($wiki, $file, $path, $userId, Revision::SOURCE_WEB, 'Created page');
	}

	public function restore(Wiki $wiki, Page $page, Revision $revision, string $userId): Page {
		$content = $this->revisions->content($revision);
		$message = 'Restored revision ' . $revision->getId();
		return $this->save($wiki, $page, $content, null, $userId, $message, Revision::SOURCE_RESTORE);
	}

	public function getDraft(Page $page, string $userId): ?Draft {
		return $this->drafts->findForUser($userId, $page->getId());
	}

	public function putDraft(Page $page, string $userId, string $content, ?int $baseRevId, ?string $baseEtag): Draft {
		$draft = $this->drafts->findForUser($userId, $page->getId());
		$isNew = $draft === null;
		$draft ??= new Draft();
		$draft->setUserId($userId);
		$draft->setPageId($page->getId());
		$draft->setContent($content);
		$draft->setBaseRevId($baseRevId);
		$draft->setBaseEtag($baseEtag);
		$draft->setUpdatedAt($this->time->getTime());
		return $isNew ? $this->drafts->insert($draft) : $this->drafts->update($draft);
	}

	public function deleteDraft(Page $page, string $userId): void {
		$draft = $this->drafts->findForUser($userId, $page->getId());
		if ($draft !== null) {
			$this->drafts->delete($draft);
		}
	}
}
