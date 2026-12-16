<?php

declare(strict_types=1);

namespace CascadePreview\MySql;

/** @internal A single-column ON DELETE CASCADE edge. */
final readonly class ForeignKey
{
    public function __construct(
        public string $name,
        public string $childTable,
        public string $childColumn,
        public string $parentColumn,
    ) {}
}
