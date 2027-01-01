<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<PublishJob>
 */
class PublishJobMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'nw_publish_jobs', PublishJob::class);
	}

	/**
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 */
	public function find(int $id): PublishJob {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * Jobs of the wiki that are queued or running, oldest first.
	 *
	 * @return list<PublishJob>
	 */
	public function findActive(int $wikiId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('wiki_id', $qb->createNamedParameter($wikiId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('state', $qb->createNamedParameter([PublishJob::QUEUED, PublishJob::RUNNING], IQueryBuilder::PARAM_STR_ARRAY)))
			->orderBy('id');
		return $this->findEntities($qb);
	}

	/**
	 * Takes the job for one worker until the lease ends. Only one of the
	 * background job and an open Changes to publish page works on a job at
	 * a time.
	 */
	public function claim(int $id, int $now, int $until): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('lease_until', $qb->createNamedParameter($until, IQueryBuilder::PARAM_INT))
			->set('state', $qb->createNamedParameter(PublishJob::RUNNING))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('state', $qb->createNamedParameter([PublishJob::QUEUED, PublishJob::RUNNING], IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNull('lease_until'),
				$qb->expr()->lt('lease_until', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)),
			));
		return $qb->executeStatement() === 1;
	}
}
