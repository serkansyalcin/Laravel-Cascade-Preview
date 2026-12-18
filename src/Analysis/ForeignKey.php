<?php

declare(strict_types=1);

namespace CascadePreview\Analysis;

/** @internal A single-column cascade or restrictive foreign key. */
final readonly class ForeignKey
{
    public function __construct(
        public string $name,
        public string $childTable,
        public string $childColumn,
        public string $parentColumn,
        public string $deleteRule = 'CASCADE',
    ) {}
}
