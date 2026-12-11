<?php

declare(strict_types=1);

namespace OCA\ProjectCheck\Tests\Unit\Migration;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use OCA\ProjectCheck\Migration\LegacyTableRenamer;
use OCA\ProjectCheck\Migration\PcCoreSchemaBootstrap;
use OCA\ProjectCheck\Migration\ProjectCheckSchemaEnsurer;
use OCA\ProjectCheck\Migration\ProjectCheckTableCatalog;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ColumnType;
use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\IForeignKeyConstraint;
use OCP\DB\Schema\IIndex;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use PHPUnit\Framework\TestCase;

class PcCoreSchemaBootstrapTest extends TestCase
{
	public function testRequiredTablesCoverRenamedCore(): void
	{
		$renamed = array_values(LegacyTableRenamer::RENAMES);
		foreach (['pc_customers', 'pc_projects', 'pc_project_members', 'pc_time_entries'] as $required) {
			self::assertContains($required, $renamed);
			self::assertContains($required, ProjectCheckTableCatalog::REQUIRED_TABLES);
			self::assertContains($required, ProjectCheckSchemaEnsurer::REQUIRED_TABLES);
		}
	}

	public function testFreshTimeEntriesSchemaIncludesNullableSourceIdentity(): void
	{
		$schema = new FakeSchemaWrapper();

		self::assertTrue(PcCoreSchemaBootstrap::apply($schema));

		$table = $schema->getTable('pc_time_entries');
		foreach (['source_app' => 32, 'source_key' => 64, 'source_payload_hash' => 64] as $column => $length) {
			self::assertTrue($table->hasColumn($column), $column);
			self::assertFalse($table->getColumn($column)->getNotnull(), $column);
			self::assertSame($length, $table->getColumn($column)->getLength(), $column);
		}
		self::assertTrue($table->hasIndex('pc_te_source_uq'));
		$index = $table->getIndex('pc_te_source_uq');
		self::assertTrue($index->isUnique());
		self::assertSame(['source_app', 'source_key'], array_map('strtolower', $index->getColumns()));

		self::assertFalse(PcCoreSchemaBootstrap::apply($schema), 'schema creation/repair must be idempotent');
	}

	public function testExistingDriftedTimeEntriesSchemaIsHealed(): void
	{
		$schema = new FakeSchemaWrapper();
		$table = $schema->createTable('pc_time_entries');
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
		$table->setPrimaryKey(['id'], 'pc_time_entries_pk');
		$table->addColumn('source_app', Types::STRING, ['length' => 16, 'notnull' => true]);
		$table->addColumn('source_key', Types::STRING, ['length' => 32, 'notnull' => true]);

		self::assertTrue(PcCoreSchemaBootstrap::apply($schema));

		$healed = $schema->getTable('pc_time_entries');
		foreach (['source_app' => 32, 'source_key' => 64, 'source_payload_hash' => 64] as $column => $length) {
			self::assertTrue($healed->hasColumn($column), $column);
			self::assertFalse($healed->getColumn($column)->getNotnull(), $column);
			self::assertSame($length, $healed->getColumn($column)->getLength(), $column);
		}
		self::assertTrue($healed->hasIndex('pc_te_source_uq'));
		self::assertTrue($healed->getIndex('pc_te_source_uq')->isUnique());
	}
}

final class FakeSchemaWrapper implements ISchemaWrapper
{
	/** @var array<string,ITable> */
	private array $tables = [];

	public function getTable(string $tableName): ITable
	{
		if (!isset($this->tables[$tableName])) {
			throw new \RuntimeException('missing table ' . $tableName);
		}
		return $this->tables[$tableName];
	}

	public function hasTable(string $tableName): bool
	{
		return isset($this->tables[$tableName]);
	}

	public function createTable(string $tableName): ITable
	{
		$table = new FakeTable($tableName);
		$this->tables[$tableName] = $table;
		return $table;
	}

	public function dropTable(string $tableName): ISchemaWrapper
	{
		unset($this->tables[$tableName]);
		return $this;
	}

	public function getTables(): array
	{
		return array_values($this->tables);
	}

	public function getTableNames(): array
	{
		return array_keys($this->tables);
	}

	public function getTableNamesWithoutPrefix(): array
	{
		return array_keys($this->tables);
	}

	public function getDatabasePlatform(): AbstractPlatform
	{
		throw new \RuntimeException('not needed by this schema test');
	}

	public function dropAutoincrementColumn(string $table, string $column): void
	{
	}
}

final class FakeTable implements ITable
{
	/** @var array<string,IColumn> */
	private array $columns = [];
	/** @var array<string,IIndex> */
	private array $indexes = [];

	public function __construct(private string $name)
	{
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function setPrimaryKey(array $columnNames, string|false $indexName = false): self
	{
		$indexName = $indexName === false ? 'primary' : $indexName;
		$this->indexes[$indexName] = new FakeIndex($indexName, $columnNames, true, true);
		foreach ($columnNames as $columnName) {
			$this->getColumn($columnName)->setNotnull(true);
		}
		return $this;
	}

	public function addIndex(array $columnNames, ?string $indexName = null, array $flags = [], array $options = []): self
	{
		$indexName ??= implode('_', [$this->name, ...$columnNames, 'idx']);
		$this->indexes[$indexName] = new FakeIndex($indexName, $columnNames, false, false);
		return $this;
	}

	public function addUniqueConstraint(array $columnNames, ?string $indexName = null, array $flags = [], array $options = []): self
	{
		return $this->addUniqueIndex($columnNames, $indexName, $options);
	}

	public function hasUniqueConstraint(string $name): bool
	{
		return false;
	}

	public function removeUniqueConstraint(string $name): void
	{
	}

	public function dropPrimaryKey(): self
	{
		foreach ($this->indexes as $name => $index) {
			if ($index->isPrimary()) {
				unset($this->indexes[$name]);
			}
		}
		return $this;
	}

	public function getPrimaryKey(): ?IIndex
	{
		foreach ($this->indexes as $index) {
			if ($index->isPrimary()) {
				return $index;
			}
		}
		return null;
	}

	public function hasPrimaryKey(): bool
	{
		return $this->getPrimaryKey() !== null;
	}

	public function dropIndex(string $name): self
	{
		unset($this->indexes[$name]);
		return $this;
	}

	public function hasIndex(string $name): bool
	{
		return isset($this->indexes[$name]);
	}

	public function addUniqueIndex(array $columnNames, ?string $indexName = null, array $options = []): self
	{
		$indexName ??= implode('_', [$this->name, ...$columnNames, 'uq']);
		$this->indexes[$indexName] = new FakeIndex($indexName, $columnNames, true, false);
		return $this;
	}

	public function renameIndex(string $oldName, ?string $newName = null): self
	{
		$index = $this->getIndex($oldName);
		unset($this->indexes[$oldName]);
		$this->indexes[$newName ?? $oldName] = new FakeIndex($newName ?? $oldName, $index->getColumns(), $index->isUnique(), $index->isPrimary());
		return $this;
	}

	public function addColumn(string $name, string|ColumnType $typeName, array $options = []): IColumn
	{
		$column = new FakeColumn($name, $typeName, $options);
		$this->columns[strtolower($name)] = $column;
		return $column;
	}

	public function modifyColumn(string $name, array $options): self
	{
		$this->getColumn($name)->applyOptions($options);
		return $this;
	}

	public function dropColumn(string $name): self
	{
		unset($this->columns[strtolower($name)]);
		return $this;
	}

	public function hasColumn(string $name): bool
	{
		return isset($this->columns[strtolower($name)]);
	}

	public function getColumn(string $name): IColumn
	{
		$key = strtolower($name);
		if (!isset($this->columns[$key])) {
			throw new \RuntimeException('missing column ' . $name);
		}
		return $this->columns[$key];
	}

	public function getColumns(): array
	{
		return array_values($this->columns);
	}

	public function getIndexes(): array
	{
		return array_values($this->indexes);
	}

	public function getIndex(string $name): IIndex
	{
		if (!isset($this->indexes[$name])) {
			throw new \RuntimeException('missing index ' . $name);
		}
		return $this->indexes[$name];
	}

	public function addForeignKeyConstraint(ITable|string $foreignTable, array $localColumnNames, array $foreignColumnNames, array $options = [], ?string $name = null): self
	{
		return $this;
	}

	public function hasForeignKey(string $name): bool
	{
		return false;
	}

	public function removeForeignKey(string $name): void
	{
	}

	public function getForeignKeys(): array
	{
		return [];
	}
}

final class FakeColumn implements IColumn
{
	private ColumnType $type;
	private ?int $length = null;
	private int $precision = 10;
	private int $scale = 0;
	private bool $unsigned = false;
	private bool $fixed = false;
	private bool $notnull = true;
	private mixed $default = null;
	private bool $autoincrement = false;

	public function __construct(private string $name, string|ColumnType $type, array $options = [])
	{
		$this->setType($type);
		$this->applyOptions($options);
	}

	public function applyOptions(array $options): void
	{
		foreach ($options as $name => $value) {
			$method = 'set' . ucfirst($name);
			if (!method_exists($this, $method)) {
				throw new \RuntimeException('unknown column option ' . $name);
			}
			$this->$method($value);
		}
	}

	public function setType(string|ColumnType $type): self
	{
		$this->type = $type instanceof ColumnType ? $type : ColumnType::from($type);
		return $this;
	}

	public function setLength(?int $length): self
	{
		$this->length = $length;
		return $this;
	}

	public function setPrecision(int $precision): self
	{
		$this->precision = $precision;
		return $this;
	}

	public function setScale(int $scale): self
	{
		$this->scale = $scale;
		return $this;
	}

	public function setUnsigned(bool $unsigned): self
	{
		$this->unsigned = $unsigned;
		return $this;
	}

	public function setFixed(bool $fixed): self
	{
		$this->fixed = $fixed;
		return $this;
	}

	public function setNotnull(bool $notnull): self
	{
		$this->notnull = $notnull;
		return $this;
	}

	public function setDefault(mixed $default): self
	{
		$this->default = $default;
		return $this;
	}

	public function setAutoincrement(bool $autoincrement): self
	{
		$this->autoincrement = $autoincrement;
		return $this;
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function getType(): ColumnType
	{
		return $this->type;
	}

	public function getLength(): ?int
	{
		return $this->length;
	}

	public function getPrecision(): int
	{
		return $this->precision;
	}

	public function getScale(): int
	{
		return $this->scale;
	}

	public function getUnsigned(): bool
	{
		return $this->unsigned;
	}

	public function getFixed(): bool
	{
		return $this->fixed;
	}

	public function getNotnull(): bool
	{
		return $this->notnull;
	}

	public function getDefault(): mixed
	{
		return $this->default;
	}

	public function getAutoincrement(): bool
	{
		return $this->autoincrement;
	}
}

final class FakeIndex implements IIndex
{
	public function __construct(
		private string $name,
		private array $columns,
		private bool $unique,
		private bool $primary,
	) {
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function getColumns(): array
	{
		return $this->columns;
	}

	public function isUnique(): bool
	{
		return $this->unique;
	}

	public function isPrimary(): bool
	{
		return $this->primary;
	}

	public function isSimpleIndex(): bool
	{
		return !$this->unique && !$this->primary;
	}

	public function hasColumnAtPosition(string $name, int $position = 0): bool
	{
		return ($this->columns[$position] ?? null) === $name;
	}

	public function spansColumns(array $columnNames): bool
	{
		$a = $this->columns;
		$b = $columnNames;
		sort($a);
		sort($b);
		return $a === $b;
	}
}
