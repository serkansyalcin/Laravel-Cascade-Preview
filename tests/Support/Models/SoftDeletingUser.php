<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Support\Models;

use Illuminate\Database\Eloquent\SoftDeletes;

class SoftDeletingUser extends User
{
    use SoftDeletes;
}
