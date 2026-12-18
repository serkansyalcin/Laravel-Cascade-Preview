<?php

declare(strict_types=1);

namespace CascadePreview\Analysis;

use CascadePreview\Exceptions\AnalysisLimitExceeded;
use CascadePreview\Exceptions\RecordNotFound;
use CascadePreview\Exceptions\UnsupportedSchema;
use CascadePreview\Reports\DeleteBlocker;
use CascadePreview\Reports\DeletePreview;
use CascadePreview\Reports\TableImpact;
use InvalidArgumentException;

/** @internal Shared counting rules; metadata and identifier rules belong to each engine. */
final readonly class CascadeAnalyzer
{
    public function __construct(
        private ReadConnection $connection,
        private SchemaInspector $inspector,
        private string $connectionName,
        private AnalysisLimits $limits,
    ) {}

    public function preview(string $table, int|string $key, ?string $keyColumn = null): DeletePreview
    {
        if (trim($table) === '' || str_contains($table, "\0")) {
            throw new InvalidArgumentException('The table name must not be empty or contain null bytes.');
        }

        $connection = $this->connection;
        $definitions = $this->definitions($table);

        if ($keyColumn !== null && $keyColumn !== $definitions[$table]->primaryKey) {
            throw new UnsupportedSchema('The model key column must match the database table primary key.');
        }

        $primary = $connection::quote($definitions[$table]->primaryKey);
        $root = $connection->select("SELECT {$primary} FROM {$connection->table($table)} WHERE {$primary} = ? LIMIT 1", [$key]);

        if ($root === []) {
            throw new RecordNotFound("The selected record does not exist in table [{$table}].");
        }

        $affected = [$table => ['key:'.(string) $root[0][0] => $root[0][0]]];
        $total = 1;

        // Parents precede children, so every incoming path is counted before a table is traversed.
        foreach ($definitions as $parent) {
            $keys = array_values($affected[$parent->name] ?? []);

            foreach ($parent->children as $foreignKey) {
                $child = $definitions[$foreignKey->childTable];

                foreach (array_chunk($keys, $this->limits->batchSize) as $batch) {
                    $placeholders = implode(', ', array_fill(0, count($batch), '?'));
                    $childPrimary = $connection::quote($child->primaryKey);
                    $parentPrimary = $connection::quote($parent->primaryKey);
                    $childColumn = $connection::quote($foreignKey->childColumn);
                    $parentColumn = $connection::quote($foreignKey->parentColumn);
                    $limit = $this->limits->maxRows + 1;
                    $rows = $connection->select(
                        "SELECT c.{$childPrimary} FROM {$connection->table($child->name)} c
                         JOIN {$connection->table($parent->name)} p ON p.{$parentColumn} = c.{$childColumn}
                         WHERE p.{$parentPrimary} IN ({$placeholders}) LIMIT {$limit}",
                        $batch,
                    );

                    foreach ($rows as [$childKey]) {
                        $identity = 'key:'.(string) $childKey;

                        if (isset($affected[$child->name][$identity])) {
                            continue;
                        }

                        if (++$total > $this->limits->maxRows) {
                            throw new AnalysisLimitExceeded('The preview exceeded its affected row limit. No complete report was produced.');
                        }

                        $affected[$child->name][$identity] = $childKey;
                    }
                }
            }
        }

        $blockers = $this->findBlockers($connection, $definitions, $affected);
        $tables = [new TableImpact($table, 1)];
        unset($affected[$table]);
        ksort($affected, SORT_STRING);

        foreach ($affected as $name => $rows) {
            $tables[] = new TableImpact((string) $name, count($rows));
        }

        return new DeletePreview($this->connectionName, $table, $key, $tables, $blockers);
    }

    /** @return list<DeleteBlocker> */
    private function findBlockers(ReadConnection $connection, array $definitions, array $affected): array
    {
        $blockers = [];
        foreach ($definitions as $parent) {
            $keys = array_values($affected[$parent->name] ?? []);
            foreach ($parent->blockers as $edge) {
                $total = 0;
                foreach (array_chunk($keys, $this->limits->batchSize) as $batch) {
                    $placeholders = implode(', ', array_fill(0, count($batch), '?'));
                    $parentColumn = $connection::quote($edge->parentColumn);
                    $childColumn = $connection::quote($edge->childColumn);
                    $primary = $connection::quote($parent->primaryKey);
                    $result = $connection->select(
                        "SELECT COUNT(*) FROM {$connection->table($edge->childTable)} c
                         JOIN {$connection->table($parent->name)} p ON p.{$parentColumn} = c.{$childColumn}
                         WHERE p.{$primary} IN ({$placeholders})", $batch,
                    );
                    $count = filter_var($result[0][0], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                    if ($count === false || $count > PHP_INT_MAX - $total) {
                        throw new AnalysisLimitExceeded('The blocker reference count exceeds the integer limit.');
                    }
                    $total += $count;
                }
                if ($total > 0) {
                    $blockers[] = new DeleteBlocker($edge->name, $edge->childTable, $parent->name, $edge->deleteRule, $total);
                }
            }
        }
        usort($blockers, static fn (DeleteBlocker $a, DeleteBlocker $b): int => [$a->table, $a->constraint] <=> [$b->table, $b->constraint]);

        return $blockers;
    }

    /** @return array<string, TableDefinition> Tables in topological order. */
    private function definitions(string $rootTable): array
    {
        $inspector = $this->inspector;
        $definitions = [];
        $visiting = [];
        $heights = [];

        $visit = function (string $table, int $depth) use (&$visit, &$definitions, &$visiting, &$heights, $inspector): int {
            if (isset($visiting[$table])) {
                throw new UnsupportedSchema("Cyclic cascade relationships involving table [{$table}] are not supported.");
            }

            if ($depth > $this->limits->maxDepth || (isset($heights[$table]) && $depth + $heights[$table] > $this->limits->maxDepth)) {
                throw new AnalysisLimitExceeded('The preview exceeded its cascade depth limit. No complete report was produced.');
            }

            if (isset($heights[$table])) {
                return $heights[$table];
            }

            $visiting[$table] = true;
            $definition = $inspector->inspect($table);
            $height = 0;

            foreach ($definition->children as $foreignKey) {
                $height = max($height, 1 + $visit($foreignKey->childTable, $depth + 1));
            }

            unset($visiting[$table]);
            $definitions[$table] = $definition;

            return $heights[$table] = $height;
        };

        $visit($rootTable, 0);

        return array_reverse($definitions, preserve_keys: true);
    }
}
