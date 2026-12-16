<?php

declare(strict_types=1);

namespace CascadePreview\Filament\Actions;

use CascadePreview\Filament\Concerns\PreviewsCascadeImpact;

class DeleteAction extends \Filament\Actions\DeleteAction
{
    use PreviewsCascadeImpact;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureCascadePreview();
    }

    protected function previewsForceDeletion(): bool
    {
        return false;
    }
}
