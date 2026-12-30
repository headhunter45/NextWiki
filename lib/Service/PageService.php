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
use OCA\NextWiki\Util\FrontmatterEditor;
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
		$path = PathUtil::normalize($path);
		$page = $this->pages->findByPath($wiki->getId(), $path, true)
			?? $this->pages->findByPublishedPath($wiki->getId(), $path);
		if ($page === null) {
			throw new NotFoundException('Page not found');
		}
		return $page;
	}

	/**
	 * @throws NotFoundException
	 */
	public function file(Wiki $wiki, Page $page, ?string $userId = null): File {
		$root = $this->wikis->rootFolder($wiki, $userId);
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
	public function working(Wiki $wiki, Page $page, ?string $userId = null): array {
		$file = $this->file($wiki, $page, $userId);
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
		$file = $this->file($wiki, $page, $userId);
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
		$root = $this->wikis->rootFolder($wiki, $userId);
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

	/**
	 * Changes properties in the page's frontmatter for a plugin, touching only
	 * the given keys. The change lands in the working copy like any other
	 * edit and reaches readers at the next publish.
	 *
	 * @param array<string, mixed> $patch key => value; null removes the key
	 */
	public function setProperties(Wiki $wiki, Page $page, array $patch, string $userId, ?string $message = null): Page {
		foreach (array_keys($patch) as $key) {
			if (!is_string($key) || trim($key) === '' || strlen($key) > 200 || preg_match('/[\r\n]/', $key) === 1) {
				throw new \InvalidArgumentException('Property names must be short single-line text');
			}
		}
		$file = $this->file($wiki, $page, $userId);
		$current = $file->getContent();
		$updated = FrontmatterEditor::apply($current, $patch);
		if ($updated === $current) {
			return $page;
		}
		return $this->save($wiki, $page, $updated, $file->getEtag(), $userId, $message ?? 'Changed properties', Revision::SOURCE_PLUGIN);
	}

	/**
	 * Deletes the page's file. With Nextcloud's trash app on, the file goes
	 * to the trash and can be restored there. The page is marked deleted
	 * straight away, and a published page stays visible to readers until its
	 * deletion is published. Everyone's unsaved drafts of the page go too,
	 * since there is no file left to save them to.
	 *
	 * @throws NotFoundException
	 * @throws \OCP\Files\NotPermittedException
	 */
	public function trash(Wiki $wiki, Page $page, string $userId): Page {
		$file = $this->file($wiki, $page, $userId);
		if (!$file->isDeletable()) {
			throw new \OCP\Files\NotPermittedException('You do not have permission to delete this page');
		}
		WriteContext::run(Revision::SOURCE_WEB, 'Deleted page', function () use ($file) {
			$file->delete();
		});
		// The file listener normally does this; doing it here too is a no-op
		// when it already did.
		$this->index->markDeleted($page);
		$this->drafts->deleteByPageIds([$page->getId()]);
		return $page;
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
