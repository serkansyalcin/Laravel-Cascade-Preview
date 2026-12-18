<?php

declare(strict_types=1);

namespace CascadePreview\PostgreSql;

use CascadePreview\Analysis\ForeignKey;
use CascadePreview\Analysis\SchemaInspector as SchemaInspectorContract;
use CascadePreview\Analysis\TableDefinition;
use CascadePreview\Exceptions\UnsupportedSchema;

/** @internal Single-schema ordinary tables with enforced, immediate foreign keys. */
final readonly class SchemaInspector implements SchemaInspectorContract
{
    public function __construct(private ReadConnection $connection) {}

    public function inspect(string $table): TableDefinition
    {
        $oid = $this->relation($table);
        $primary = $this->connection->select(
            'SELECT a.attname, t.typname, i.indnkeyatts, i.indimmediate::int,
                    i.indisvalid::int, i.indisready::int, (t.typnamespace = 11)::int
             FROM pg_catalog.pg_index i
             JOIN pg_catalog.pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = i.indkey[0]
             JOIN pg_catalog.pg_type t ON t.oid = a.atttypid
             WHERE i.indrelid = ?::oid AND i.indisprimary',
            [$oid],
        );

        if (count($primary) !== 1 || (int) $primary[0][2] !== 1
            || ! in_array($primary[0][1], ['int2', 'int4', 'int8', 'text', 'varchar', 'bpchar', 'uuid'], true)
            || array_map('intval', array_slice($primary[0], 3)) !== [1, 1, 1, 1]) {
            throw new UnsupportedSchema("Table [{$table}] must have a valid, non-deferrable, single integer, text, or UUID primary key.");
        }

        $children = [];
        $blockers = [];

        foreach ($this->connection->select(
            "SELECT f.conname, n.nspname, c.relname, ca.attname, pa.attname, f.confdeltype,
                    cardinality(f.conkey), cardinality(f.confkey), f.condeferrable::int,
                    f.convalidated::int, op.oprname, ons.nspname,
                    (EXISTS (
                        SELECT 1 FROM pg_catalog.pg_trigger t
                        WHERE t.tgconstraint = f.oid AND t.tgrelid = f.confrelid
                          AND (t.tgtype & 8) = 8 AND t.tgenabled IN ('O', 'A')
                    ) AND NOT EXISTS (
                        SELECT 1 FROM pg_catalog.pg_trigger t
                        WHERE t.tgconstraint = f.oid AND t.tgenabled NOT IN ('O', 'A')
                    ))::int
             FROM pg_catalog.pg_constraint f
             JOIN pg_catalog.pg_class c ON c.oid = f.conrelid
             JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
             JOIN pg_catalog.pg_attribute ca ON ca.attrelid = f.conrelid AND ca.attnum = f.conkey[1]
             JOIN pg_catalog.pg_attribute pa ON pa.attrelid = f.confrelid AND pa.attnum = f.confkey[1]
             JOIN pg_catalog.pg_operator op ON op.oid = f.conpfeqop[1]
             JOIN pg_catalog.pg_namespace ons ON ons.oid = op.oprnamespace
             WHERE f.contype = 'f' AND f.confrelid = ?::oid AND f.confdeltype IN ('c', 'r', 'a')
             ORDER BY n.nspname, c.relname, f.conname, f.oid",
            [$oid],
        ) as $foreignKey) {
            [$name, $schema, $childTable, $childColumn, $parentColumn, $action] = $foreignKey;

            if ($schema !== $this->connection->schema) {
                throw new UnsupportedSchema("Cross-schema foreign key [{$name}] is not supported.");
            }

            if ((int) $foreignKey[6] !== 1 || (int) $foreignKey[7] !== 1) {
                throw new UnsupportedSchema("Composite foreign key [{$name}] is not supported.");
            }

            if ((int) $foreignKey[8] !== 0) {
                throw new UnsupportedSchema("Deferrable foreign key [{$name}] is not supported. Its current transaction check timing cannot be inferred by a read-only preview.");
            }

            if ((int) $foreignKey[9] !== 1 || (int) $foreignKey[12] !== 1) {
                throw new UnsupportedSchema("Foreign key [{$name}] must be validated and have enabled enforcement triggers.");
            }

            if ($foreignKey[10] !== '=' || $foreignKey[11] !== 'pg_catalog') {
                throw new UnsupportedSchema("Foreign key [{$name}] must use a built-in equality operator.");
            }

            // Blocker tables need readable rows and ordinary table semantics, but no primary key.
            $this->relation($childTable);
            $rule = match ($action) {
                'c' => 'CASCADE',
                'r' => 'RESTRICT',
                'a' => 'NO ACTION',
            };
            $edge = new ForeignKey($name, $childTable, $childColumn, $parentColumn, $rule);

            if ($rule === 'CASCADE') {
                $children[] = $edge;
            } else {
                $blockers[] = $edge;
            }
        }

        return new TableDefinition($table, $primary[0][0], $children, $blockers);
    }

    private function relation(string $table): string
    {
        $rows = $this->connection->select(
            'SELECT c.oid::text, c.relkind,
                    EXISTS (SELECT 1 FROM pg_catalog.pg_inherits i WHERE i.inhrelid = c.oid OR i.inhparent = c.oid)::int,
                    pg_catalog.row_security_active(c.oid)::int, pg_catalog.has_table_privilege(c.oid, \'SELECT\')::int
             FROM pg_catalog.pg_class c
             JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
             WHERE n.nspname = ? AND c.relname = ?',
            [$this->connection->schema, $table],
        );

        if (count($rows) !== 1 || $rows[0][1] !== 'r' || (int) $rows[0][2] !== 0) {
            throw new UnsupportedSchema("Table [{$table}] must be an ordinary PostgreSQL table without partitioning or inheritance.");
        }

        if ((int) $rows[0][3] !== 0 || (int) $rows[0][4] !== 1) {
            throw new UnsupportedSchema("Table [{$table}] must allow complete SELECT access without active row-level security.");
        }

        return $rows[0][0];
    }
}
