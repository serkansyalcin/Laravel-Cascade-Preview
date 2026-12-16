<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Support\Models;

final class Account extends User
{
    protected $table = 'accounts';

    protected $primaryKey = 'uuid';

    protected $keyType = 'string';

    public $incrementing = false;
}
