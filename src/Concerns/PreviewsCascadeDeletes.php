<?php

declare(strict_types=1);

namespace CascadePreview\Concerns;

use CascadePreview\CascadePreview;
use CascadePreview\Reports\DeletePreview;
use Illuminate\Database\Eloquent\Model;

/** @mixin Model */
trait PreviewsCascadeDeletes
{
    public function previewDelete(): DeletePreview
    {
        return app(CascadePreview::class)->previewDelete($this);
    }

    public function previewForceDelete(): DeletePreview
    {
        return app(CascadePreview::class)->previewForceDelete($this);
    }
}
