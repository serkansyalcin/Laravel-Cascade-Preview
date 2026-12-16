<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Laravel;

use CascadePreview\CascadePreview;
use CascadePreview\CascadePreviewServiceProvider;
use CascadePreview\Facades\CascadePreview as PreviewFacade;
use CascadePreview\Tests\Support\LaravelTestCase;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\PackageManifest;

final class ServiceProviderTest extends LaravelTestCase
{
    public function test_it_resolves_the_service_and_facade_in_a_booted_laravel_application(): void
    {
        $service = $this->app->make(CascadePreview::class);

        self::assertInstanceOf(CascadePreview::class, $service);
        self::assertSame($service, PreviewFacade::getFacadeRoot());
        self::assertTrue($this->app->providerIsLoaded(CascadePreviewServiceProvider::class));
    }

    public function test_the_configuration_can_be_published_through_artisan(): void
    {
        $this->artisan('vendor:publish', ['--tag' => 'cascade-preview-config', '--force' => true])->assertSuccessful();

        $path = $this->app->configPath('cascade-preview.php');
        self::assertFileExists($path);
        self::assertSame(require dirname(__DIR__, 2).'/config/cascade-preview.php', require $path);
    }

    public function test_laravel_discovers_the_provider_and_facade_from_composer_metadata(): void
    {
        $base = $this->temporaryPath.'/consumer';
        mkdir($base.'/vendor/composer', 0777, true);
        $package = json_decode(file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
        file_put_contents($base.'/composer.json', '{}');
        file_put_contents($base.'/vendor/composer/installed.json', json_encode(['packages' => [$package]], JSON_THROW_ON_ERROR));
        $manifest = new PackageManifest(new Filesystem, $base, $base.'/packages.php');
        // Keep this fixture independent of any custom vendor directory in the host environment.
        $manifest->vendorPath = $base.'/vendor';

        self::assertContains(CascadePreviewServiceProvider::class, $manifest->providers());
        self::assertSame(PreviewFacade::class, $manifest->aliases()['CascadePreview']);
    }

    public function test_the_package_configuration_can_be_cached_by_artisan(): void
    {
        $this->artisan('config:cache')->assertSuccessful();

        $path = $this->app->getCachedConfigPath();
        self::assertFileExists($path);
        self::assertSame(10000, (require $path)['cascade-preview']['max_rows']);
    }
}
