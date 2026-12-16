<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Support\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

final class ScopedOrder extends Model
{
    use SoftDeletes;

    protected $table = 'orders';

    protected static function booted(): void
    {
        self::addGlobalScope('visible', static fn (Builder $query) => $query->where('visible', true));
    }
}
