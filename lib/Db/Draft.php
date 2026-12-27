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
 * A personal, autosaved editor session. Never written to the vault until the
 * user saves.
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getPageId()
 * @method void setPageId(int $pageId)
 * @method int|null getBaseRevId()
 * @method void setBaseRevId(?int $baseRevId)
 * @method string|null getBaseEtag()
 * @method void setBaseEtag(?string $baseEtag)
 * @method string|null getContent()
 * @method void setContent(?string $content)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
class Draft extends Entity implements JsonSerializable {
	protected $userId = '';
	protected $pageId = 0;
	protected $baseRevId = null;
	protected $baseEtag = null;
	protected $content = null;
	protected $updatedAt = 0;

	public function __construct() {
		$this->addType('userId', 'string');
		$this->addType('pageId', 'integer');
		$this->addType('baseRevId', 'integer');
		$this->addType('baseEtag', 'string');
		$this->addType('content', 'string');
		$this->addType('updatedAt', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'pageId' => $this->getPageId(),
			'baseRevId' => $this->getBaseRevId(),
			'baseEtag' => $this->getBaseEtag(),
			'content' => $this->getContent(),
			'updatedAt' => $this->getUpdatedAt(),
		];
	}
}
