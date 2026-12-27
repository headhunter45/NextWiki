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
 * @method int getPageId()
 * @method void setPageId(int $pageId)
 * @method int|null getParentId()
 * @method void setParentId(?int $parentId)
 * @method string getBlobHash()
 * @method void setBlobHash(string $blobHash)
 * @method string getPath()
 * @method void setPath(string $path)
 * @method string|null getAuthorId()
 * @method void setAuthorId(?string $authorId)
 * @method string getSource()
 * @method void setSource(string $source)
 * @method string|null getMessage()
 * @method void setMessage(?string $message)
 * @method int getPinned()
 * @method void setPinned(int $pinned)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
class Revision extends Entity implements JsonSerializable {
	/** Saved from the wiki editor. */
	public const SOURCE_WEB = 'web';
	/** Written by anything else: Files, WebDAV, the desktop client, Obsidian sync. */
	public const SOURCE_SYNC = 'sync';
	/** Recorded when a wiki is first indexed. */
	public const SOURCE_IMPORT = 'import';
	/** An older revision written back. */
	public const SOURCE_RESTORE = 'restore';
	/** A plugin changed properties through the property API. */
	public const SOURCE_PLUGIN = 'plugin';

	protected $pageId = 0;
	protected $parentId = null;
	protected $blobHash = '';
	protected $path = '';
	protected $authorId = null;
	protected $source = self::SOURCE_SYNC;
	protected $message = null;
	protected $pinned = 0;
	protected $createdAt = 0;
	protected $updatedAt = 0;

	public function __construct() {
		foreach (['pageId', 'parentId', 'pinned', 'createdAt', 'updatedAt'] as $field) {
			$this->addType($field, 'integer');
		}
		foreach (['blobHash', 'path', 'authorId', 'source', 'message'] as $field) {
			$this->addType($field, 'string');
		}
	}

	public function isPinned(): bool {
		return $this->getPinned() === 1;
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'pageId' => $this->getPageId(),
			'parentId' => $this->getParentId(),
			'hash' => $this->getBlobHash(),
			'path' => $this->getPath(),
			'author' => $this->getAuthorId(),
			'source' => $this->getSource(),
			'message' => $this->getMessage(),
			'pinned' => $this->isPinned(),
			'createdAt' => $this->getCreatedAt(),
			'updatedAt' => $this->getUpdatedAt(),
		];
	}
}
