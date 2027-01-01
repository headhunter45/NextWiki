<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Tom Hicks <headhunter3@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\NextWiki\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Publish jobs: large publishes that run in chunks, in the background and
 * while Changes to publish is open.
 */
class Version000101Date20270101000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();
		if ($schema->hasTable('nw_publish_jobs')) {
			return null;
		}
		$table = $schema->createTable('nw_publish_jobs');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
		$table->addColumn('wiki_id', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('user_id', Types::STRING, ['notnull' => true, 'length' => 64]);
		$table->addColumn('message', Types::TEXT, ['notnull' => false]);
		$table->addColumn('page_ids', Types::TEXT, ['notnull' => true]);
		$table->addColumn('total', Types::INTEGER, ['notnull' => true, 'default' => 0, 'unsigned' => true]);
		$table->addColumn('done', Types::INTEGER, ['notnull' => true, 'default' => 0, 'unsigned' => true]);
		$table->addColumn('published', Types::INTEGER, ['notnull' => true, 'default' => 0, 'unsigned' => true]);
		$table->addColumn('state', Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'queued']);
		$table->addColumn('error', Types::TEXT, ['notnull' => false]);
		$table->addColumn('lease_until', Types::BIGINT, ['notnull' => false, 'unsigned' => true]);
		$table->addColumn('created_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->addColumn('updated_at', Types::BIGINT, ['notnull' => true, 'unsigned' => true]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['wiki_id', 'state'], 'nw_pubjobs_wiki_state');
		return $schema;
	}
}
