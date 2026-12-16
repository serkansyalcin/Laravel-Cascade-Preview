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

        $preview = $this->cascadeImpact();

        if ($preview === null || $preview->hasBlockers()) {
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

        $preview = $this->cascadeImpact();

        if ($preview === null || $preview->hasBlockers()) {
            Notification::make()->danger()->title($preview?->hasBlockers() ? 'Deletion blockers detected' : 'Cascade preview unavailable')->body('Deletion was stopped. Review the preview and database constraints.')->send();

            $this->halt(shouldRollBackDatabaseTransaction: true);
        }

        return $result;
    }
}
