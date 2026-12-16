<?php

declare(strict_types=1);

namespace CascadePreview;

use CascadePreview\Console\PreviewCommand;
use Illuminate\Support\ServiceProvider;

final class CascadePreviewServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cascade-preview.php', 'cascade-preview');

        $this->app->singleton(CascadePreview::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'cascade-preview');

        if ($this->app->runningInConsole()) {
            $this->commands([PreviewCommand::class]);

            $this->publishes([
                __DIR__.'/../config/cascade-preview.php' => config_path('cascade-preview.php'),
            ], 'cascade-preview-config');
        }
    }
}
