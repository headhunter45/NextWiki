<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<Page>
 */
class PageMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'nw_pages', Page::class);
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function find(int $id): Page {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		return $this->findEntity($qb);
	}

	/**
	 * Live (not deleted) pages of a wiki, ordered by path.
	 *
	 * @return list<Page>
	 */
	public function findByWiki(int $wikiId, bool $includeDeleted = false): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('wiki_id', $qb->createNamedParameter($wikiId, IQueryBuilder::PARAM_INT)))
			->orderBy('path', 'ASC');
		if (!$includeDeleted) {
			$qb->andWhere($qb->expr()->isNull('deleted_at'));
		}
		return $this->findEntities($qb);
	}

	/**
	 * Pages whose title, path or tags contain the term, for Nextcloud search.
	 * Editors search the working pages; readers only the published ones, by
	 * their published title and path.
	 *
	 * @param list<int> $editWikiIds
	 * @param list<int> $readWikiIds
	 * @return list<Page>
	 */
	public function search(array $editWikiIds, array $readWikiIds, string $term, int $limit, int $offset): array {
		if (($editWikiIds === [] && $readWikiIds === []) || trim($term) === '') {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$like = $qb->createNamedParameter('%' . $this->db->escapeLikeParameter(trim($term)) . '%');
		$either = [];
		if ($editWikiIds !== []) {
			$either[] = $qb->expr()->andX(
				$qb->expr()->in('wiki_id', $qb->createNamedParameter($editWikiIds, IQueryBuilder::PARAM_INT_ARRAY)),
				$qb->expr()->isNull('deleted_at'),
				$qb->expr()->orX(
					$qb->expr()->iLike('title', $like),
					$qb->expr()->iLike('path', $like),
					$qb->expr()->iLike('tags', $like),
				),
			);
		}
		if ($readWikiIds !== []) {
			$either[] = $qb->expr()->andX(
				$qb->expr()->in('wiki_id', $qb->createNamedParameter($readWikiIds, IQueryBuilder::PARAM_INT_ARRAY)),
				$qb->expr()->isNotNull('published_rev_id'),
				$qb->expr()->orX(
					$qb->expr()->iLike('published_title', $like),
					$qb->expr()->iLike('published_path', $like),
				),
			);
		}
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->orX(...$either))
			->orderBy('title', 'ASC')
			->addOrderBy('id', 'ASC')
			->setMaxResults($limit)
			->setFirstResult($offset);
		return $this->findEntities($qb);
	}

	/**
	 * Pages with a published revision, including deleted ones that are still
	 * published until someone unpublishes them.
	 *
	 * @return list<Page>
	 */
	public function findPublishedByWiki(int $wikiId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('wiki_id', $qb->createNamedParameter($wikiId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('published_rev_id'))
			->orderBy('path', 'ASC');
		return $this->findEntities($qb);
	}

	public function findByFileId(int $wikiId, int $fileId): ?Page {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('wiki_id', $qb->createNamedParameter($wikiId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		$pages = $this->findEntities($qb);
		return $pages[0] ?? null;
	}

	public function findByPath(int $wikiId, string $path, bool $includeDeleted = false): ?Page {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('wiki_id', $qb->createNamedParameter($wikiId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('path', $qb->createNamedParameter($path)))
			->orderBy('deleted_at', 'ASC')
			->setMaxResults(1);
		if (!$includeDeleted) {
			$qb->andWhere($qb->expr()->isNull('deleted_at'));
		}
		$pages = $this->findEntities($qb);
		return $pages[0] ?? null;
	}

	/**
	 * Recently deleted pages with the given content, used to reconnect history
	 * when a sync tool renames by deleting and re-uploading.
	 *
	 * @return list<Page>
	 */
	public function findRecentlyDeletedByHash(int $wikiId, string $hash, int $since): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('wiki_id', $qb->createNamedParameter($wikiId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('content_hash', $qb->createNamedParameter($hash)))
			->andWhere($qb->expr()->isNotNull('deleted_at'))
			->andWhere($qb->expr()->gte('deleted_at', $qb->createNamedParameter($since, IQueryBuilder::PARAM_INT)))
			->orderBy('deleted_at', 'DESC');
		return $this->findEntities($qb);
	}

	public function deleteByWiki(int $wikiId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('wiki_id', $qb->createNamedParameter($wikiId, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}

	/**
	 * A published page by the path readers see it at, which differs from its
	 * file path after a move that isn't published yet.
	 */
	public function findByPublishedPath(int $wikiId, string $path): ?Page {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')->from($this->getTableName())
			->where($qb->expr()->eq('wiki_id', $qb->createNamedParameter($wikiId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('published_path', $qb->createNamedParameter($path)))
			->andWhere($qb->expr()->isNotNull('published_rev_id'))
			->setMaxResults(1);
		$found = $this->findEntities($qb);
		return $found[0] ?? null;
	}

	/** Whether a published page pins this stored file as an attachment. */
	public function manifestsMention(string $hash): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')->from($this->getTableName())
			->where($qb->expr()->like('published_manifest', $qb->createNamedParameter('%' . $this->db->escapeLikeParameter($hash) . '%')))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$found = $result->fetch() !== false;
		$result->closeCursor();
		return $found;
	}
}
