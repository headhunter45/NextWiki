<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Service;

use OCA\NextWiki\AppInfo\Application;
use OCA\NextWiki\Db\Page;
use OCA\NextWiki\Db\Revision;
use OCA\NextWiki\Db\RevisionMapper;
use OCA\NextWiki\Util\Coalescer;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;

/**
 * The append-only page history. A revision points at a content blob; the
 * newest revision of a page is its head, and publishing pins a revision.
 */
class RevisionService {
	public function __construct(
		private RevisionMapper $mapper,
		private BlobStore $blobs,
		private ITimeFactory $time,
		private IAppConfig $appConfig,
	) {
	}

	/**
	 * Records new content for a page and returns the head revision. Writes that
	 * don't change the content return the current head; bursts of sync writes
	 * update the head in place (see Coalescer).
	 */
	public function record(Page $page, string $content, ?string $author, string $source, ?string $message = null): Revision {
		$hash = $this->blobs->put($content);
		$head = $this->head($page);
		if ($head !== null && $head->getBlobHash() === $hash && $head->getPath() === $page->getPath()) {
			return $head;
		}

		$now = $this->time->getTime();
		$window = $this->appConfig->getValueInt(Application::APP_ID, 'coalesce_window', Coalescer::DEFAULT_WINDOW);
		if ($head !== null && $head->getBlobHash() !== $hash && Coalescer::shouldCoalesce($head, $author, $source, $now, $window)) {
			$head->setBlobHash($hash);
			$head->setPath($page->getPath());
			$head->setUpdatedAt($now);
			return $this->mapper->update($head);
		}

		$revision = new Revision();
		$revision->setPageId($page->getId());
		$revision->setParentId($head?->getId());
		$revision->setBlobHash($hash);
		$revision->setPath($page->getPath());
		$revision->setAuthorId($author);
		$revision->setSource($source);
		$revision->setMessage($message !== null ? mb_substr($message, 0, 1000) : null);
		$revision->setPinned(0);
		$revision->setCreatedAt($now);
		$revision->setUpdatedAt($now);
		return $this->mapper->insert($revision);
	}

	public function head(Page $page): ?Revision {
		$id = $page->getHeadRevId();
		if ($id === null) {
			return null;
		}
		try {
			return $this->mapper->find($id);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * @throws NotFoundException
	 */
	public function get(Page $page, int $revisionId): Revision {
		try {
			$revision = $this->mapper->find($revisionId);
		} catch (DoesNotExistException) {
			throw new NotFoundException('Revision not found');
		}
		if ($revision->getPageId() !== $page->getId()) {
			throw new NotFoundException('Revision not found');
		}
		return $revision;
	}

	public function content(Revision $revision): string {
		return $this->blobs->get($revision->getBlobHash());
	}

	/**
	 * @return list<Revision>
	 */
	public function history(Page $page, int $limit = 200, int $offset = 0): array {
		return $this->mapper->findByPage($page->getId(), $limit, $offset);
	}

	public function pin(Revision $revision, ?string $message): Revision {
		$revision->setPinned(1);
		if ($message !== null && trim($message) !== '') {
			$revision->setMessage(mb_substr(trim($message), 0, 1000));
		}
		return $this->mapper->update($revision);
	}
}
