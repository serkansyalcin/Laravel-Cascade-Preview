<?php

declare(strict_types=1);

namespace CascadePreview\Reports;

use InvalidArgumentException;
use JsonSerializable;

final readonly class DeletePreview implements JsonSerializable
{
    private int $total;

    /**
     * Each table appears once, with the number of distinct affected rows.
     * The root table includes the selected record and any cascading rows in that table.
     *
     * @param  list<TableImpact>  $tables
     * @param  list<DeleteBlocker>  $blockers
     */
    public function __construct(
        public string $connection,
        public string $rootTable,
        public int|string $rootKey,
        public array $tables,
        public array $blockers = [],
    ) {
        if (trim($connection) === '' || trim($rootTable) === '') {
            throw new InvalidArgumentException('The connection and root table must not be empty.');
        }

        if (! array_is_list($tables)) {
            throw new InvalidArgumentException('Table impacts must be a list.');
        }

        if (! array_is_list($blockers)) {
            throw new InvalidArgumentException('Blockers must be a list.');
        }
        foreach ($blockers as $blocker) {
            if (! $blocker instanceof DeleteBlocker) {
                throw new InvalidArgumentException('Each blocker must be a DeleteBlocker instance.');
            }
        }

        $seen = [];
        $total = 0;

        foreach ($tables as $impact) {
            if (! $impact instanceof TableImpact) {
                throw new InvalidArgumentException('Each table impact must be a TableImpact instance.');
            }

            if (isset($seen[$impact->table])) {
                throw new InvalidArgumentException('Each table must appear only once in a preview.');
            }

            if ($impact->rows > PHP_INT_MAX - $total) {
                throw new InvalidArgumentException('The total affected row count exceeds the integer limit.');
            }

            $seen[$impact->table] = true;
            $total += $impact->rows;
        }

        if ($this->rowsFor($rootTable) < 1) {
            throw new InvalidArgumentException('The root table must include the selected record.');
        }

        $this->total = $total;
    }

    public function hasBlockers(): bool
    {
        return $this->blockers !== [];
    }

    public function totalAffectedRows(): int
    {
        return $this->total;
    }

    public function totalRelatedRows(): int
    {
        return $this->total - 1;
    }

    public function rowsFor(string $table): int
    {
        foreach ($this->tables as $impact) {
            if ($impact->table === $table) {
                return $impact->rows;
            }
        }

        return 0;
    }

    /**
     * @return array{
     *     connection: string,
     *     root: array{table: string, key: int|string},
     *     tables: list<array{table: string, rows: int}>,
     *     total_affected_rows: int,
     *     total_related_rows: int,
     *     has_blockers: bool,
     *     blockers: list<array<string, int|string>>
     * }
     */
    public function toArray(): array
    {
        return [
            'connection' => $this->connection,
            'root' => ['table' => $this->rootTable, 'key' => $this->rootKey],
            'tables' => array_map(static fn (TableImpact $impact): array => $impact->toArray(), $this->tables),
            'total_affected_rows' => $this->totalAffectedRows(),
            'total_related_rows' => $this->totalRelatedRows(),
            'has_blockers' => $this->hasBlockers(),
            'blockers' => array_map(static fn (DeleteBlocker $blocker): array => $blocker->toArray(), $this->blockers),
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
