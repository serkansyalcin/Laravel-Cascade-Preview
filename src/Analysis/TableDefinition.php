<?php

declare(strict_types=1);

namespace CascadePreview\Analysis;

/** @internal */
final readonly class TableDefinition
{
    /**
     * @param  string|list<string>  $primaryKey
     * @param  list<ForeignKey>  $children
     * @param  list<ForeignKey>  $blockers
     */
    public function __construct(
        public string $name,
        public string|array $primaryKey,
        public array $children,
        public array $blockers = [],
    ) {}

    /** @return list<string> */
    public function primaryKeys(): array
    {
        return is_array($this->primaryKey) ? $this->primaryKey : [$this->primaryKey];
    }
}
