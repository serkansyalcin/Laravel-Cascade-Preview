<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Support\Models;

use CascadePreview\Concerns\PreviewsCascadeDeletes;
use Illuminate\Database\Eloquent\Model;

class User extends Model
{
    use PreviewsCascadeDeletes;

    protected $table = 'users';

    protected $guarded = [];

    public $timestamps = false;
}
