<?php

declare(strict_types=1);

namespace CascadePreview\Reports;

use InvalidArgumentException;
use JsonSerializable;

final readonly class DeleteBlocker implements JsonSerializable
{
    public function __construct(
        public string $constraint,
        public string $table,
        public string $referencedTable,
        public string $rule,
        public int $rows,
    ) {
        if (trim($constraint) === '' || trim($table) === '' || trim($referencedTable) === '' || $rows < 1 || ! in_array($rule, ['RESTRICT', 'NO ACTION'], true)) {
            throw new InvalidArgumentException('A blocker requires table/constraint names, a restrictive delete rule, and a positive row count.');
        }
    }

    /** @return array<string, int|string> */
    public function toArray(): array
    {
        return ['constraint' => $this->constraint, 'table' => $this->table, 'referenced_table' => $this->referencedTable, 'rule' => $this->rule, 'rows' => $this->rows];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
