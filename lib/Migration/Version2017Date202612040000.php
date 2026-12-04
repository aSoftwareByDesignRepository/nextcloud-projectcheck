<?php

declare(strict_types=1);

/**
 * TicketCheck TimeCapture source metadata columns on pc_time_entries (spec: ticket-timecapture-projectcheck-2026-12-04 §FM-03).
 *
 * Adds source_app, source_key, source_payload_hash columns and nullable composite unique index
 * pc_te_source_uq on (source_app, source_key) to the pc_time_entries table.
 * Idempotent (hasColumn guard); additive only — existing rows keep NULL.
 *
 * @copyright Copyright (c) 2026, Nextcloud DB-Standards
 * @license AGPL-3.0-or-later
 */

namespace OCA\ProjectCheck\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

final class Version2017Date202612040000 extends SimpleMigrationStep
{
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
	{
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('pc_time_entries')) {
			$table = $schema->getTable('pc_time_entries');

			// Add source_app column if not present
			if (!$table->hasColumn('source_app')) {
				$table->addColumn('source_app', Types::STRING, [
					'length' => 32,
					'nullable' => true,
				]);
				$output->info('projectcheck: added source_app column to pc_time_entries');
			}

			// Add source_key column if not present
			if (!$table->hasColumn('source_key')) {
				$table->addColumn('source_key', Types::STRING, [
					'length' => 64,
					'nullable' => true,
				]);
				$output->info('projectcheck: added source_key column to pc_time_entries');
			}

			// Add source_payload_hash column if not present
			if (!$table->hasColumn('source_payload_hash')) {
				$table->addColumn('source_payload_hash', Types::STRING, [
					'length' => 64,
					'nullable' => true,
				]);
				$output->info('projectcheck: added source_payload_hash column to pc_time_entries');
			}

			// Add composite unique index pc_te_source_uq on (source_app, source_key) if not present
			if (!$table->hasIndex('pc_te_source_uq')) {
				$table->addUniqueIndex(['source_app', 'source_key'], 'pc_te_source_uq');
				$output->info('projectcheck: added pc_te_source_uq unique index on pc_time_entries');
			}
		}

		return $schema;
	}
}