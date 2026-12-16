<?php

declare(strict_types=1);

namespace CascadePreview\MySql;

/** @internal */
final readonly class TableDefinition
{
    /**
     * @param  list<ForeignKey>  $children
     * @param  list<ForeignKey>  $blockers
     */
    public function __construct(
        public string $name,
        public string $primaryKey,
        public array $children,
        public array $blockers = [],
    ) {}
}
