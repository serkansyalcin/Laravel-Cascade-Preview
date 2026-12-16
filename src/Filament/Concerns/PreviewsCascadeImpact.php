<?php

declare(strict_types=1);

namespace CascadePreview\Filament\Concerns;

use CascadePreview\CascadePreview;
use CascadePreview\Exceptions\PreviewException;
use CascadePreview\Reports\DeletePreview;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use PDOException;

trait PreviewsCascadeImpact
{
    protected function configureCascadePreview(): void
    {
        $this->modalContent(fn (): View => view('cascade-preview::impact', ['preview' => $this->cascadeImpact()]));
    }

    abstract protected function previewsForceDeletion(): bool;

    protected function cascadeImpact(): ?DeletePreview
    {
        if (! $this->isAuthorized() || ! $this->getRecord()) {
            return null;
        }

        try {
            $service = app(CascadePreview::class);

            return $this->previewsForceDeletion()
                ? $service->previewForceDelete($this->getRecord())
                : $service->previewDelete($this->getRecord());
        } catch (PreviewException|InvalidArgumentException|PDOException) {
            return null;
        }
    }

    public function getModalSubmitAction(): ?Action
    {
        $submit = parent::getModalSubmitAction();

        if ($this->cascadeImpact() === null) {
            $submit?->disabled();
        }

        return $submit;
    }

    public function callBefore(): mixed
    {
        if (! $this->isAuthorized()) {
            $this->halt(shouldRollBackDatabaseTransaction: true);
        }

        $result = parent::callBefore();

        if ($this->cascadeImpact() === null) {
            Notification::make()->danger()->title('Cascade preview unavailable')->body('A complete preview could not be generated. Deletion was stopped.')->send();

            $this->halt(shouldRollBackDatabaseTransaction: true);
        }

        return $result;
    }
}
