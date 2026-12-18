<?php

declare(strict_types=1);

namespace CascadePreview\Sqlite;

use CascadePreview\Analysis\ForeignKey;
use CascadePreview\Analysis\SchemaInspector as SchemaInspectorContract;
use CascadePreview\Analysis\TableDefinition;
use CascadePreview\Exceptions\UnsupportedSchema;

/** @internal SQLite main tables with non-null integer/text primary key columns. */
final readonly class SchemaInspector implements SchemaInspectorContract
{
    public function __construct(private ReadConnection $connection) {}

    public function inspect(string $table): TableDefinition
    {
        $this->ordinaryTable($table);
        $columns = $this->connection->select('SELECT name, type, "notnull", pk, hidden FROM pragma_table_xinfo(?, \'main\')', [$table]);
        $primary = array_values(array_filter($columns, static fn (array $column): bool => (int) $column[3] > 0));
        $indexes = $this->connection->select('SELECT origin FROM pragma_index_list(?, \'main\') WHERE origin = \'pk\'', [$table]);
        if ($primary === []) {
            throw new UnsupportedSchema("Table [{$table}] must have an integer/text primary key.");
        }
        usort($primary, static fn (array $a, array $b): int => (int) $a[3] <=> (int) $b[3]);
        foreach ($primary as $column) {
            $type = strtoupper(trim($column[1]));
            $integer = in_array($type, ['INTEGER', 'INT', 'BIGINT', 'SMALLINT', 'TINYINT', 'MEDIUMINT', 'INT2', 'INT8'], true);
            $text = preg_match('/^(TEXT|CHAR|VARCHAR|NCHAR|NVARCHAR|CLOB)(\s*\(\s*\d+\s*\))?$/', $type) === 1;
            $rowidAlias = count($primary) === 1 && $type === 'INTEGER' && $indexes === [];
            if ((! $integer && ! $text) || (int) $column[4] !== 0 || ((int) $column[2] !== 1 && ! $rowidAlias)) {
                throw new UnsupportedSchema("Table [{$table}] must have non-null integer/text primary key columns.");
            }
            $storage = $integer ? 'integer' : 'text';
            if ($this->connection->select('SELECT 1 FROM '.$this->connection->table($table).' WHERE typeof('.ReadConnection::quote($column[0]).') <> ? LIMIT 1', [$storage]) !== []) {
                throw new UnsupportedSchema("Table [{$table}] contains primary keys outside its declared integer/text storage type.");
            }
        }
        $keys = array_column($primary, 0);
        $key = $keys[0];

        $constraints = [];
        foreach ($this->connection->select(
            'SELECT s.name, f.id, f.seq, f."from", f."to", f.on_delete
             FROM main.sqlite_schema s JOIN pragma_foreign_key_list(s.name, \'main\') f
             WHERE s.type = \'table\' AND f."table" = ? COLLATE NOCASE
               AND f.on_delete IN (\'CASCADE\', \'RESTRICT\', \'NO ACTION\')
             ORDER BY s.name, f.id, f.seq', [$table],
        ) as $row) {
            $constraints[$row[0]."\0".$row[1]][] = $row;
        }

        $children = [];
        $blockers = [];
        foreach ($constraints as $rows) {
            [$child, $id, , $childColumn, $parentColumn, $rule] = $rows[0];
            if (count($rows) !== 1) {
                throw new UnsupportedSchema("Composite SQLite foreign key on [{$child}] is not supported.");
            }
            $this->ordinaryTable($child);
            if ($parentColumn === null && count($keys) !== 1) {
                throw new UnsupportedSchema("Implicit composite referenced keys on [{$child}] are not supported.");
            }
            $parentColumn ??= $key;
            $parentTypes = array_column($columns, 1, 0);
            $childTypes = array_column($this->connection->select('SELECT name, type FROM pragma_table_xinfo(?, \'main\')', [$child]), 1, 0);
            $parentTypes = array_change_key_case($parentTypes, CASE_LOWER);
            $childTypes = array_change_key_case($childTypes, CASE_LOWER);
            if (! isset($parentTypes[strtolower($parentColumn)], $childTypes[strtolower($childColumn)])) {
                throw new UnsupportedSchema("SQLite foreign key on [{$child}] must reference existing columns.");
            }
            if ($this->affinity($parentTypes[strtolower($parentColumn)]) !== $this->affinity($childTypes[strtolower($childColumn)])) {
                throw new UnsupportedSchema("SQLite foreign key on [{$child}] must use matching parent/child type affinities.");
            }
            // Also detects unusable referenced indexes/collations and pre-existing violations.
            if ($this->connection->select('SELECT 1 FROM pragma_foreign_key_check(?, \'main\') LIMIT 1', [$child]) !== []) {
                throw new UnsupportedSchema("Table [{$child}] contains foreign key violations.");
            }
            $edge = new ForeignKey('sqlite_fk_'.$id, $child, $childColumn, $parentColumn, $rule);
            if ($rule === 'CASCADE') {
                $children[] = $edge;
            } else {
                $blockers[] = $edge;
            }
        }

        return new TableDefinition($table, count($keys) === 1 ? $key : $keys, $children, $blockers);
    }

    private function ordinaryTable(string $table): void
    {
        $rows = $this->connection->select('SELECT type FROM pragma_table_list WHERE schema = \'main\' AND name = ?', [$table]);
        if (count($rows) !== 1 || $rows[0][0] !== 'table' || str_starts_with(strtolower($table), 'sqlite_')) {
            throw new UnsupportedSchema("Table [{$table}] must be an ordinary SQLite main table, using its exact name.");
        }
    }

    private function affinity(string $type): string
    {
        $type = strtoupper($type);
        if (str_contains($type, 'INT')) {
            return 'INTEGER';
        }
        foreach (['CHAR', 'CLOB', 'TEXT'] as $fragment) {
            if (str_contains($type, $fragment)) {
                return 'TEXT';
            }
        }
        if ($type === '' || str_contains($type, 'BLOB')) {
            return 'BLOB';
        }
        foreach (['REAL', 'FLOA', 'DOUB'] as $fragment) {
            if (str_contains($type, $fragment)) {
                return 'REAL';
            }
        }

        return 'NUMERIC';
    }
}
