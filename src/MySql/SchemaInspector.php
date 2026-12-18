<?php

declare(strict_types=1);

namespace CascadePreview\MySql;

use CascadePreview\Analysis\ForeignKey;
use CascadePreview\Analysis\SchemaInspector as SchemaInspectorContract;
use CascadePreview\Analysis\TableDefinition;
use CascadePreview\Exceptions\PreviewException;
use CascadePreview\Exceptions\UnsupportedSchema;

/** @internal Inspects only tables reachable through ON DELETE CASCADE. */
final readonly class SchemaInspector implements SchemaInspectorContract
{
    public function __construct(private ReadConnection $connection) {}

    public function inspect(string $table): TableDefinition
    {
        $tables = $this->connection->select(
            'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [$this->connection->schema, $table],
        );

        if (count($tables) !== 1 || $tables[0][0] !== $table || strtoupper($tables[0][1] ?? '') !== 'INNODB') {
            throw new UnsupportedSchema("Table [{$table}] must be an existing InnoDB table, using its exact physical name.");
        }

        $indexes = [];

        foreach ($this->connection->select(
            'SELECT s.INDEX_NAME, s.COLUMN_NAME, c.DATA_TYPE, s.SUB_PART
             FROM information_schema.STATISTICS s
             JOIN information_schema.COLUMNS c
               ON c.TABLE_SCHEMA = s.TABLE_SCHEMA AND c.TABLE_NAME = s.TABLE_NAME AND c.COLUMN_NAME = s.COLUMN_NAME
             WHERE s.TABLE_SCHEMA = ? AND s.TABLE_NAME = ? AND s.NON_UNIQUE = 0
             ORDER BY s.INDEX_NAME, s.SEQ_IN_INDEX',
            [$this->connection->schema, $table],
        ) as $index) {
            $indexes[$index[0]][] = [$index[1], $index[2], $index[3]];
        }

        $primary = $indexes['PRIMARY'] ?? [];

        if (count($primary) !== 1 || ! in_array($primary[0][1], ['tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'char', 'varchar', 'binary', 'varbinary'], true)) {
            throw new UnsupportedSchema("Table [{$table}] must have a single integer or string primary key. Composite or missing primary keys are not supported.");
        }

        $uniqueColumns = [];

        foreach ($indexes as $columns) {
            if (count($columns) === 1 && $columns[0][2] === null) {
                $uniqueColumns[] = $columns[0][0];
            }
        }

        $constraints = [];

        foreach ($this->connection->select(
            'SELECT k.CONSTRAINT_SCHEMA, k.CONSTRAINT_NAME, k.TABLE_NAME, k.COLUMN_NAME, k.REFERENCED_COLUMN_NAME, r.DELETE_RULE
             FROM information_schema.KEY_COLUMN_USAGE k
             LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS r
               ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
             WHERE k.REFERENCED_TABLE_SCHEMA = ? AND k.REFERENCED_TABLE_NAME = ?
               AND (r.DELETE_RULE IN (\'CASCADE\', \'RESTRICT\', \'NO ACTION\') OR r.DELETE_RULE IS NULL)
             ORDER BY k.CONSTRAINT_SCHEMA, k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION',
            [$this->connection->schema, $table],
        ) as $column) {
            if ($column[5] === null) {
                throw new PreviewException("The delete rule for constraint [{$column[1]}] is not visible. Ensure foreign key metadata is readable; MariaDB may require REFERENCES privileges. No complete report was produced.");
            }

            if ($column[0] !== $this->connection->schema) {
                throw new UnsupportedSchema("Cross-schema cascade constraint [{$column[1]}] is not supported.");
            }

            // MariaDB 12.1+ permits the same constraint name in different tables.
            $constraints[$column[2]."\0".$column[1]][] = $column;
        }

        $children = [];
        $blockers = [];

        foreach ($constraints as $columns) {
            if (count($columns) !== 1) {
                throw new UnsupportedSchema("Composite cascade constraint [{$columns[0][1]}] is not supported.");
            }

            [, $name, $childTable, $childColumn, $parentColumn, $rule] = $columns[0];

            if (! in_array($parentColumn, $uniqueColumns, true)) {
                throw new UnsupportedSchema("Cascade constraint [{$name}] must reference a single-column unique key.");
            }

            $edge = new ForeignKey($name, $childTable, $childColumn, $parentColumn, $rule);
            if ($rule === 'CASCADE') {
                $children[] = $edge;
            } else {
                $blockers[] = $edge;
            }
        }

        return new TableDefinition($table, $primary[0][0], $children, $blockers);
    }
}
