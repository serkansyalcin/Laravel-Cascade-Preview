<?php

declare(strict_types=1);

namespace CascadePreview\Analysis;

/** @internal */
interface ReadConnection
{
    /** @return list<list<mixed>> */
    public function select(string $sql, array $bindings = []): array;

    public function table(string $name): string;

    public static function quote(string $identifier): string;
}
