<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Laravel;

use CascadePreview\Tests\Support\LaravelTestCase;

final class ConfigurationOverrideTest extends LaravelTestCase
{
    protected function packageConfig(): array
    {
        return ['max_rows' => 37];
    }

    public function test_application_config_overrides_defaults_while_other_options_are_merged(): void
    {
        self::assertSame(37, $this->app['config']->get('cascade-preview.max_rows'));
        self::assertSame(500, $this->app['config']->get('cascade-preview.batch_size'));
    }
}
