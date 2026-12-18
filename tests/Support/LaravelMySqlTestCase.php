<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Support;

use Illuminate\Database\Connection;
use PDO;

abstract class LaravelMySqlTestCase extends LaravelTestCase
{
    use InteractsWithMySql;

    protected function setUp(): void
    {
        parent::setUp();
        $this->initializeMySql();
        $this->connect('preview', $this->pdo, $this->schema);
        $this->app['db']->setDefaultConnection('preview');
    }

    protected function connect(string $name, PDO $pdo, string $schema, string $prefix = ''): Connection
    {
        $this->app['config']->set('database.connections.'.$name, [
            'driver' => getenv('CASCADE_PREVIEW_TEST_DRIVER') ?: 'mysql',
            'database' => $schema,
            'prefix' => $prefix,
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ]);

        $connection = $this->app['db']->connection($name);
        $connection->setPdo($pdo);

        return $connection;
    }

    protected function pdoForSchema(string $schema): PDO
    {
        $pdo = new PDO(getenv('CASCADE_PREVIEW_MYSQL_DSN'), getenv('CASCADE_PREVIEW_MYSQL_USER') ?: 'root', getenv('CASCADE_PREVIEW_MYSQL_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('USE `'.$schema.'`');

        return $pdo;
    }

    protected function tearDown(): void
    {
        try {
            $this->cleanupMySql();
        } finally {
            parent::tearDown();
        }
    }
}
