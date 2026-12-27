<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Initial schema: wikis, pages (with their metadata index), revisions and
 * personal editor drafts. File contents of revisions live in app data as
 * content-addressed blobs, not in the database.
 */
class Version000100Date20261227000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('nw_wikis')) {
			$table = $schema->createTable('nw_wikis');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('owner_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('root_file_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('root_path', Types::STRING, ['notnull' => true, 'length' => 4000]);
			$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('home_page', Types::STRING, ['notnull' => false, 'length' => 4000]);
			$table->addColumn('public_enabled', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('public_slug', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('publish_default', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'opt-in']);
			$table->addColumn('settings', Types::TEXT, ['notnull' => false]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['owner_id'], 'nw_wikis_owner');
			$table->addIndex(['root_file_id'], 'nw_wikis_root');
			$table->addUniqueIndex(['public_slug'], 'nw_wikis_slug');
		}

		if (!$schema->hasTable('nw_pages')) {
			$table = $schema->createTable('nw_pages');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('wiki_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('file_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('path', Types::STRING, ['notnull' => true, 'length' => 4000]);
			$table->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('title', Types::STRING, ['notnull' => true, 'length' => 255]);
			$table->addColumn('frontmatter', Types::TEXT, ['notnull' => false]);
			$table->addColumn('tags', Types::TEXT, ['notnull' => false]);
			$table->addColumn('links', Types::TEXT, ['notnull' => false]);
			$table->addColumn('content_hash', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('size', Types::BIGINT, ['notnull' => true, 'default' => 0, 'unsigned' => true]);
			$table->addColumn('mtime', Types::BIGINT, ['notnull' => true, 'default' => 0, 'unsigned' => true]);
			$table->addColumn('head_rev_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('published_rev_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('published_at', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('published_by', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('published_path', Types::STRING, ['notnull' => false, 'length' => 4000]);
			$table->addColumn('published_title', Types::STRING, ['notnull' => false, 'length' => 255]);
			$table->addColumn('published_frontmatter', Types::TEXT, ['notnull' => false]);
			$table->addColumn('publish_flag', Types::SMALLINT, ['notnull' => false]);
			$table->addColumn('published_manifest', Types::TEXT, ['notnull' => false]);
			$table->addColumn('deleted_at', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['wiki_id'], 'nw_pages_wiki');
			$table->addIndex(['file_id'], 'nw_pages_file');
		}

		if (!$schema->hasTable('nw_revisions')) {
			$table = $schema->createTable('nw_revisions');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('page_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('parent_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('blob_hash', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('path', Types::STRING, ['notnull' => true, 'length' => 4000]);
			$table->addColumn('author_id', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('source', Types::STRING, ['notnull' => true, 'length' => 16]);
			$table->addColumn('message', Types::STRING, ['notnull' => false, 'length' => 1000]);
			$table->addColumn('pinned', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['page_id'], 'nw_revs_page');
		}

		if (!$schema->hasTable('nw_drafts')) {
			$table = $schema->createTable('nw_drafts');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
			$table->addColumn('page_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->addColumn('base_rev_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
			$table->addColumn('base_etag', Types::STRING, ['notnull' => false, 'length' => 64]);
			$table->addColumn('content', Types::TEXT, ['notnull' => false]);
			$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['user_id', 'page_id'], 'nw_drafts_user_page');
		}

		return $schema;
	}
}
