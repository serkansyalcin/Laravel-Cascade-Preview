<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Support;

use Illuminate\Database\Connection;
use PDO;

abstract class LaravelPostgreSqlTestCase extends LaravelTestCase
{
    use InteractsWithPostgreSql;

    protected function setUp(): void
    {
        parent::setUp();
        $this->initializePostgreSql();
        $this->connect('preview', $this->pdo, $this->schema);
        $this->app['db']->setDefaultConnection('preview');
    }

    protected function connect(string $name, PDO $pdo, string $schema, string $prefix = ''): Connection
    {
        $this->app['config']->set('database.connections.'.$name, [
            'driver' => 'pgsql',
            'database' => 'cascade_preview_tests',
            'search_path' => $schema,
            'prefix' => $prefix,
            'charset' => 'utf8',
        ]);
        $connection = $this->app['db']->connection($name);
        $connection->setPdo($pdo);

        return $connection;
    }

    protected function tearDown(): void
    {
        try {
            $this->cleanupPostgreSql();
        } finally {
            foreach ($this->app['db']->getConnections() as $connection) {
                $connection->disconnect();
            }
            parent::tearDown();
        }
    }
}
