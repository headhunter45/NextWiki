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
 * @method string getOwnerId()
 * @method void setOwnerId(string $ownerId)
 * @method int getRootFileId()
 * @method void setRootFileId(int $rootFileId)
 * @method string getRootPath()
 * @method void setRootPath(string $rootPath)
 * @method string getTitle()
 * @method void setTitle(string $title)
 * @method string|null getHomePage()
 * @method void setHomePage(?string $homePage)
 * @method int getPublicEnabled()
 * @method void setPublicEnabled(int $publicEnabled)
 * @method string|null getPublicSlug()
 * @method void setPublicSlug(?string $publicSlug)
 * @method string getPublishDefault()
 * @method void setPublishDefault(string $publishDefault)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 */
class Wiki extends Entity implements JsonSerializable {
	public const PUBLISH_OPT_IN = 'opt-in';
	public const PUBLISH_ALL = 'all';

	protected $ownerId = '';
	protected $rootFileId = 0;
	protected $rootPath = '';
	protected $title = '';
	protected $homePage = null;
	protected $publicEnabled = 0;
	protected $publicSlug = null;
	protected $publishDefault = self::PUBLISH_OPT_IN;
	protected $createdAt = 0;

	public function __construct() {
		$this->addType('ownerId', 'string');
		$this->addType('rootFileId', 'integer');
		$this->addType('rootPath', 'string');
		$this->addType('title', 'string');
		$this->addType('homePage', 'string');
		$this->addType('publicEnabled', 'integer');
		$this->addType('publicSlug', 'string');
		$this->addType('publishDefault', 'string');
		$this->addType('createdAt', 'integer');
	}

	public function isPublic(): bool {
		return $this->getPublicEnabled() === 1 && $this->getPublicSlug() !== null && $this->getPublicSlug() !== '';
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'title' => $this->getTitle(),
			'rootFileId' => $this->getRootFileId(),
			'homePage' => $this->getHomePage(),
			'publicEnabled' => $this->getPublicEnabled() === 1,
			'publicSlug' => $this->getPublicSlug(),
			'publishDefault' => $this->getPublishDefault(),
			'createdAt' => $this->getCreatedAt(),
		];
	}
}
