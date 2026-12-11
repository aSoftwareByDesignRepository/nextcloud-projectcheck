<?php

declare(strict_types=1);

namespace OCA\ProjectCheck\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/** Repairs nullable provenance columns for installs that ran the first integration migration. */
final class Version2018Date202612040001 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        /** @var ISchemaWrapper $schema */
        $schema = $schemaClosure();
        if (!$schema->hasTable('pc_time_entries')) {
            return $schema;
        }
        $table = $schema->getTable('pc_time_entries');
        foreach (['source_app', 'source_key', 'source_payload_hash'] as $column) {
            if ($table->hasColumn($column)) {
                $table->modifyColumn($column, ['notnull' => false]);
            }
        }
        return $schema;
    }
}
