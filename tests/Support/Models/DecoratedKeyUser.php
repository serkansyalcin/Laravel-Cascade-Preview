<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Support\Models;

final class DecoratedKeyUser extends User
{
    public function getIdAttribute(mixed $value): string
    {
        return 'user-'.$value;
    }
}
