<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Support;

use Illuminate\Database\Connection;
use PDO;

abstract class LaravelSqliteTestCase extends LaravelTestCase
{
    use InteractsWithSqlite;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = $this->newPdo();
        $this->connect('preview', $this->pdo, $this->schema);
        $this->app['db']->setDefaultConnection('preview');
    }

    protected function connect(string $name, PDO $pdo, string $schema, string $prefix = ''): Connection
    {
        $this->app['config']->set('database.connections.'.$name, [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'foreign_key_constraints' => true,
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
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        } finally {
            foreach ($this->app['db']->getConnections() as $connection) {
                $connection->disconnect();
            }
            parent::tearDown();
        }
    }
}
