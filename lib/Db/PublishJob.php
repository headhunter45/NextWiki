<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * A large publish that runs in chunks: in a background job, and while
 * someone has Changes to publish open.
 *
 * @method int getWikiId()
 * @method void setWikiId(int $wikiId)
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string|null getMessage()
 * @method void setMessage(?string $message)
 * @method string getPageIds()
 * @method void setPageIds(string $pageIds)
 * @method int getTotal()
 * @method void setTotal(int $total)
 * @method int getDone()
 * @method void setDone(int $done)
 * @method int getPublished()
 * @method void setPublished(int $published)
 * @method string getState()
 * @method void setState(string $state)
 * @method string|null getError()
 * @method void setError(?string $error)
 * @method int|null getLeaseUntil()
 * @method void setLeaseUntil(?int $leaseUntil)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $updatedAt)
 */
class PublishJob extends Entity implements JsonSerializable {
	public const QUEUED = 'queued';
	public const RUNNING = 'running';
	public const DONE = 'done';
	public const FAILED = 'failed';

	protected $wikiId = 0;
	protected $userId = '';
	protected $message = null;
	protected $pageIds = '[]';
	protected $total = 0;
	protected $done = 0;
	protected $published = 0;
	protected $state = self::QUEUED;
	protected $error = null;
	protected $leaseUntil = null;
	protected $createdAt = 0;
	protected $updatedAt = 0;

	public function __construct() {
		$this->addType('wikiId', 'integer');
		$this->addType('userId', 'string');
		$this->addType('message', 'string');
		$this->addType('pageIds', 'string');
		$this->addType('total', 'integer');
		$this->addType('done', 'integer');
		$this->addType('published', 'integer');
		$this->addType('state', 'string');
		$this->addType('error', 'string');
		$this->addType('leaseUntil', 'integer');
		$this->addType('createdAt', 'integer');
		$this->addType('updatedAt', 'integer');
	}

	/**
	 * @return list<int>
	 */
	public function getPageIdList(): array {
		$ids = json_decode($this->getPageIds(), true);
		return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
	}

	/**
	 * @param list<int> $ids
	 */
	public function setPageIdList(array $ids): void {
		$this->setPageIds(json_encode($ids) ?: '[]');
		$this->setTotal(count($ids));
	}

	public function isActive(): bool {
		return $this->getState() === self::QUEUED || $this->getState() === self::RUNNING;
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'wikiId' => $this->getWikiId(),
			'state' => $this->getState(),
			'total' => $this->getTotal(),
			'done' => $this->getDone(),
			'published' => $this->getPublished(),
			'skipped' => $this->getDone() - $this->getPublished(),
			'error' => $this->getError(),
			// The pages still to publish, so the list can show them as publishing.
			'pageIds' => array_slice($this->getPageIdList(), $this->getDone()),
		];
	}
}
