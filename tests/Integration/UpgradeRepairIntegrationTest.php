<?php

declare(strict_types=1);

namespace OCA\ProjectCheck\Tests\Integration;

use OCA\ProjectCheck\Repair\BackupBeforeUpdate;
use OCA\ProjectCheck\Repair\EnsureProjectCheckSchema;
use OCA\ProjectCheck\Repair\UninstallDropTables;
use OCA\ProjectCheck\Service\UpgradeBackupService;
use OC\DB\Connection;
use OC\DB\ConnectionAdapter;
use OC\DB\SchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use Test\TestCase;

class UpgradeRepairIntegrationTest extends TestCase
{
	public function testRepairStepsResolveFromContainer(): void
	{
		foreach ([
			UpgradeBackupService::class,
			BackupBeforeUpdate::class,
			EnsureProjectCheckSchema::class,
			UninstallDropTables::class,
		] as $class) {
			$step = \OC::$server->get($class);
			$this->assertInstanceOf($class, $step);
		}
	}

	public function testEnsureProjectCheckSchemaRunsWithoutFatal(): void
	{
		/** @var EnsureProjectCheckSchema $step */
		$step = \OC::$server->get(EnsureProjectCheckSchema::class);
		$output = $this->createMock(IOutput::class);
		$output->method('info');

		$step->run($output);
		$this->addToAssertionCount(1);
	}

	public function testEnsureProjectCheckSchemaHealsTimeEntrySourceDrift(): void
	{
		/** @var EnsureProjectCheckSchema $step */
		$step = \OC::$server->get(EnsureProjectCheckSchema::class);
		$db = \OC::$server->get(IDBConnection::class);
		$healed = false;

		try {
			$schema = $this->createSchemaWrapper($db);
			$table = $schema->getTable('pc_time_entries');
			if ($table->hasIndex('pc_te_source_uq')) {
				$table->dropIndex('pc_te_source_uq');
			}
			foreach (['source_app', 'source_key', 'source_payload_hash'] as $column) {
				if ($table->hasColumn($column)) {
					$table->dropColumn($column);
				}
			}
			$db->migrateToSchema($schema->getWrappedSchema());

			$drifted = $this->createSchemaWrapper($db)->getTable('pc_time_entries');
			foreach (['source_app', 'source_key', 'source_payload_hash'] as $column) {
				$this->assertFalse($drifted->hasColumn($column), 'drift fixture must remove ' . $column);
			}
			$this->assertFalse($drifted->hasIndex('pc_te_source_uq'));

			$output = $this->createMock(IOutput::class);
			$output->method('info');
			$step->run($output);
			$healed = true;

			$table = $this->createSchemaWrapper($db)->getTable('pc_time_entries');
			foreach (['source_app' => 32, 'source_key' => 64, 'source_payload_hash' => 64] as $column => $length) {
				$this->assertTrue($table->hasColumn($column), $column);
				$this->assertFalse($table->getColumn($column)->getNotnull(), $column);
				$this->assertSame($length, $table->getColumn($column)->getLength(), $column);
			}
			$this->assertTrue($table->hasIndex('pc_te_source_uq'));
			$index = $table->getIndex('pc_te_source_uq');
			$this->assertTrue($index->isUnique());
			$this->assertSame(['source_app', 'source_key'], array_map('strtolower', $index->getColumns()));

			$qb = $db->getQueryBuilder();
			$qb->select('source_app', 'source_key', 'source_payload_hash')
				->from('pc_time_entries')
				->setMaxResults(1);
			$result = $qb->executeQuery();
			$result->closeCursor();
			$this->addToAssertionCount(1);
		} finally {
			if (!$healed) {
				try {
					$recoveryOutput = $this->createMock(IOutput::class);
					$recoveryOutput->method('info');
					$step->run($recoveryOutput);
				} catch (\Throwable) {
				}
			}
		}
	}

	private function createSchemaWrapper(IDBConnection $db): SchemaWrapper
	{
		$connection = $db;
		if ($connection instanceof ConnectionAdapter) {
			$connection = $connection->getInner();
		}
		$this->assertInstanceOf(Connection::class, $connection);
		return new SchemaWrapper($connection);
	}
}
