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
 * @method ?string getSettings()
 * @method void setSettings(?string $settings)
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
	protected $settings = null;
	/** Not stored: the current user's access level, set by WikiService. */
	private ?string $access = null;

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
		$this->addType('settings', 'string');
	}

	public function withAccess(string $access): self {
		$this->access = $access;
		return $this;
	}

	public function getAccess(): ?string {
		return $this->access;
	}

	public function canEdit(): bool {
		return $this->access === 'edit';
	}

	public const FOLDER_NOTES_BESIDE = 'beside';
	public const FOLDER_NOTES_INSIDE = 'inside';

	/**
	 * Settings kept as JSON: folderNotes (beside or inside), exportFolder
	 * (path of the static export folder), propertyFiles (data files that
	 * add properties to other files), approvedScripts (path => SHA-256 of
	 * the script version an editor approved).
	 *
	 * @return array<string, mixed>
	 */
	public function getSettingsArray(): array {
		$settings = json_decode($this->getSettings() ?? '{}', true);
		$settings = is_array($settings) ? $settings : [];
		return $settings + [
			'folderNotes' => self::FOLDER_NOTES_BESIDE,
			'exportFolder' => null,
			'propertyFiles' => [],
			'approvedScripts' => [],
			'autoPublish' => false,
			'historyRetention' => 'all',
		];
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	public function setSettingsArray(array $settings): void {
		$this->setSettings(json_encode($settings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}');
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
			'settings' => $this->getSettingsArray(),
			'access' => $this->access,
			'canEdit' => $this->canEdit(),
		];
	}
}
