<?php

declare(strict_types=1);

namespace CascadePreview\Reports;

use InvalidArgumentException;
use JsonSerializable;

final readonly class TableImpact implements JsonSerializable
{
    public function __construct(
        public string $table,
        public int $rows,
    ) {
        if (trim($table) === '') {
            throw new InvalidArgumentException('The table name must not be empty.');
        }

        if ($rows < 0) {
            throw new InvalidArgumentException('The affected row count must not be negative.');
        }
    }

    /** @return array{table: string, rows: int} */
    public function toArray(): array
    {
        return ['table' => $this->table, 'rows' => $this->rows];
    }

    /** @return array{table: string, rows: int} */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
