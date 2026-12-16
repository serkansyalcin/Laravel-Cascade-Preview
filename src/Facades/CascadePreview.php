<?php

declare(strict_types=1);

namespace CascadePreview\Facades;

use CascadePreview\Reports\DeletePreview;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Facade;

/**
 * @method static DeletePreview previewDelete(Model $model)
 * @method static DeletePreview previewForceDelete(Model $model)
 *
 * @see \CascadePreview\CascadePreview
 */
final class CascadePreview extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \CascadePreview\CascadePreview::class;
    }
}
