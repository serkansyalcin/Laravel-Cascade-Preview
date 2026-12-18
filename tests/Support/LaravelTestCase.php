<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Support;

use CascadePreview\CascadePreviewServiceProvider;
use Illuminate\Filesystem\Filesystem;
use Orchestra\Testbench\TestCase;

abstract class LaravelTestCase extends TestCase
{
    protected string $temporaryPath;

    protected function resolveApplication()
    {
        $app = parent::resolveApplication();
        $this->temporaryPath = sys_get_temp_dir().'/cascade-preview-laravel-'.bin2hex(random_bytes(8));

        foreach (['bootstrap/cache', 'config', 'resources/views', 'storage/framework/views', 'storage/logs'] as $directory) {
            mkdir($this->temporaryPath.'/'.$directory, 0777, true);
        }

        $app->setBasePath($this->temporaryPath);
        $app->useBootstrapPath($this->temporaryPath.'/bootstrap');
        $app->useConfigPath($this->temporaryPath.'/config');
        $app->useStoragePath($this->temporaryPath.'/storage');

        file_put_contents($this->temporaryPath.'/composer.json', '{"autoload":{"psr-4":{"App\\\\":"app/"}}}');
        file_put_contents($this->temporaryPath.'/bootstrap/app.php', '<?php return Illuminate\\Foundation\\Application::configure(basePath: dirname(__DIR__))->withProviders([CascadePreview\\CascadePreviewServiceProvider::class])->create();');

        if ($this->packageConfig() !== []) {
            file_put_contents($this->temporaryPath.'/config/cascade-preview.php', '<?php return '.var_export($this->packageConfig(), true).';');
        }

        return $app;
    }

    protected function getPackageProviders($app): array
    {
        return [CascadePreviewServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        // Older Testbench versions can resolve the default compiled path to false.
        $app['config']->set('view.compiled', $this->temporaryPath.'/storage/framework/views');
        $app['config']->set('view.paths', [$this->temporaryPath.'/resources/views']);
        $app['config']->set('session.driver', 'array');
        $app['config']->set('session.lifetime', 120);
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }

    protected function packageConfig(): array
    {
        return [];
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            if (isset($this->temporaryPath)) {
                (new Filesystem)->deleteDirectory($this->temporaryPath);
            }
        }
    }
}
