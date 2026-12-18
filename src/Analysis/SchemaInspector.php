<?php

declare(strict_types=1);

namespace CascadePreview\Analysis;

/** @internal */
interface SchemaInspector
{
    public function inspect(string $table): TableDefinition;
}
