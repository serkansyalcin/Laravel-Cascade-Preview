<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Laravel;

use CascadePreview\Tests\Support\LaravelTestCase;
use CascadePreview\Tests\Support\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;

final class PreviewCommandTest extends LaravelTestCase
{
    public function test_invalid_model_produces_a_machine_readable_error(): void
    {
        self::assertSame(1, Artisan::call('cascade:preview', ['model' => 'MissingModel', 'id' => '15', '--format' => 'json']));
        $error = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('InvalidArgumentException', $error['error']['type']);
    }

    public function test_invalid_format_returns_invalid_usage(): void
    {
        $this->artisan('cascade:preview', ['model' => User::class, 'id' => '15', '--format' => 'xml'])->expectsOutputToContain('text or json')->assertExitCode(2);
    }

    public function test_unsupported_connections_fail_before_querying_a_table(): void
    {
        $this->app['db']->extend('unsupported', static fn () => new Connection(new \PDO('sqlite::memory:'), config: ['driver' => 'unsupported']));
        $this->app['config']->set('database.connections.unsupported', ['driver' => 'unsupported']);
        $this->artisan('cascade:preview', ['model' => User::class, 'id' => '15', '--connection' => 'unsupported'])->expectsOutputToContain('MySQL, MariaDB, PostgreSQL, or SQLite connection')->assertFailed();
    }
}
