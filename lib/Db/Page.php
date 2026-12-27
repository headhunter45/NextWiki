<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * One markdown page of a wiki, together with its metadata index entry and
 * the pointer to its published revision.
 *
 * @method string|null getPublishedPath()
 * @method void setPublishedPath(?string $publishedPath)
 * @method int getWikiId()
 * @method void setWikiId(int $wikiId)
 * @method int getFileId()
 * @method void setFileId(int $fileId)
 * @method string getPath()
 * @method void setPath(string $path)
 * @method string getName()
 * @method void setName(string $name)
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method string|null getFrontmatter()
 * @method void setFrontmatter(?string $frontmatter)
 * @method string|null getTags()
 * @method void setTags(?string $tags)
 * @method string|null getLinks()
 * @method void setLinks(?string $links)
 * @method string|null getContentHash()
 * @method void setContentHash(?string $contentHash)
 * @method int getSize()
 * @method void setSize(int $size)
 * @method int getMtime()
 * @method void setMtime(int $mtime)
 * @method int|null getHeadRevId()
 * @method void setHeadRevId(?int $headRevId)
 * @method int|null getPublishedRevId()
 * @method void setPublishedRevId(?int $publishedRevId)
 * @method int|null getPublishedAt()
 * @method void setPublishedAt(?int $publishedAt)
 * @method string|null getPublishedBy()
 * @method void setPublishedBy(?string $publishedBy)
 * @method string|null getPublishedTitle()
 * @method void setPublishedTitle(?string $publishedTitle)
 * @method string|null getPublishedFrontmatter()
 * @method void setPublishedFrontmatter(?string $publishedFrontmatter)
 * @method int|null getPublishFlag()
 * @method void setPublishFlag(?int $publishFlag)
 * @method string|null getPublishedManifest()
 * @method void setPublishedManifest(?string $publishedManifest)
 * @method int|null getDeletedAt()
 * @method void setDeletedAt(?int $deletedAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
class Page extends Entity implements JsonSerializable {
	protected $wikiId = 0;
	protected $fileId = 0;
	protected $path = '';
	protected $name = '';
	protected $title = '';
	protected $frontmatter = null;
	protected $tags = null;
	protected $links = null;
	protected $contentHash = null;
	protected $size = 0;
	protected $mtime = 0;
	protected $headRevId = null;
	protected $publishedRevId = null;
	protected $publishedAt = null;
	protected $publishedBy = null;
	protected $publishedPath = null;
	protected $publishedTitle = null;
	protected $publishedFrontmatter = null;
	protected $publishFlag = null;
	protected $publishedManifest = null;
	protected $deletedAt = null;
	protected $updatedAt = 0;

	public function __construct() {
		foreach (['wikiId', 'fileId', 'size', 'mtime', 'headRevId', 'publishedRevId', 'publishedAt', 'publishFlag', 'deletedAt', 'updatedAt'] as $field) {
			$this->addType($field, 'integer');
		}
		foreach (['path', 'name', 'title', 'frontmatter', 'tags', 'links', 'contentHash', 'publishedBy', 'publishedPath', 'publishedTitle', 'publishedFrontmatter', 'publishedManifest'] as $field) {
			$this->addType($field, 'string');
		}
	}

	public function isPublished(): bool {
		return $this->getPublishedRevId() !== null;
	}

	/**
	 * Whether the page has changes newer than its published revision.
	 */
	/**
	 * Renamed or moved since it was published. Readers keep seeing it at the
	 * old path until the move is published.
	 */
	public function isMoved(): bool {
		return $this->getPublishedRevId() !== null && $this->getPublishedPath() !== null && $this->getPublishedPath() !== $this->getPath();
	}

	/**
	 * What publishing this page would change for readers, or null when
	 * nothing: new (never published), edited, moved or deleted.
	 */
	public function pendingChange(): ?string {
		if ($this->getDeletedAt() !== null) {
			return $this->getPublishedRevId() !== null ? 'deleted' : null;
		}
		if ($this->getPublishedRevId() === null) {
			return 'new';
		}
		if ($this->getPublishedRevId() !== $this->getHeadRevId()) {
			return 'edited';
		}
		return $this->isMoved() ? 'moved' : null;
	}

	public function hasUnpublishedChanges(): bool {
		return $this->getPublishedRevId() === null || $this->getPublishedRevId() !== $this->getHeadRevId();
	}

	/**
	 * @return list<string>
	 */
	public function getTagList(): array {
		$tags = json_decode($this->getTags() ?? '[]', true);
		return is_array($tags) ? array_values(array_map('strval', $tags)) : [];
	}

	/**
	 * @return list<array{target: string, embed: bool}>
	 */
	public function getLinkList(): array {
		$links = json_decode($this->getLinks() ?? '[]', true);
		return is_array($links) ? array_values($links) : [];
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'wikiId' => $this->getWikiId(),
			'fileId' => $this->getFileId(),
			'path' => $this->getPath(),
			'name' => $this->getName(),
			'title' => $this->getTitle(),
			'frontmatter' => $this->getFrontmatter(),
			'tags' => $this->getTagList(),
			'links' => $this->getLinkList(),
			'size' => $this->getSize(),
			'mtime' => $this->getMtime(),
			'headRevId' => $this->getHeadRevId(),
			'publishedRevId' => $this->getPublishedRevId(),
			'publishedAt' => $this->getPublishedAt(),
			'publishedBy' => $this->getPublishedBy(),
			'publishedPath' => $this->getPublishedPath(),
			'publishedTitle' => $this->getPublishedTitle(),
			'publishFlag' => $this->getPublishFlag() === null ? null : $this->getPublishFlag() === 1,
			'unpublishedChanges' => $this->hasUnpublishedChanges() || $this->isMoved(),
			'pendingChange' => $this->pendingChange(),
			'deleted' => $this->getDeletedAt() !== null,
		];
	}
}
