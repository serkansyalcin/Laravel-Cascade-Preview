<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Support;

use CascadePreview\PostgreSql\ReadConnection;
use PDO;

trait InteractsWithPostgreSql
{
    protected PDO $pdo;

    protected PDO $admin;

    protected string $schema;

    private array $schemas = [];

    protected function initializePostgreSql(): void
    {
        if (! getenv('CASCADE_PREVIEW_PGSQL_DSN') || ! extension_loaded('pdo_pgsql')) {
            self::markTestSkipped('Set CASCADE_PREVIEW_PGSQL_DSN and enable pdo_pgsql for real PostgreSQL tests.');
        }

        $this->admin = $this->newPdo();
        $this->schema = $this->createSchema();
        $this->pdo = $this->pdoForSchema($this->schema);
    }

    protected function newPdo(): PDO
    {
        return new PDO(getenv('CASCADE_PREVIEW_PGSQL_DSN'), getenv('CASCADE_PREVIEW_PGSQL_USER') ?: 'postgres', getenv('CASCADE_PREVIEW_PGSQL_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
    }

    protected function createSchema(string $suffix = ''): string
    {
        $schema = 'cascade_preview_test_'.bin2hex(random_bytes(8)).$suffix;
        $this->admin->exec('CREATE SCHEMA '.ReadConnection::quote($schema));
        $this->schemas[] = $schema;

        return $schema;
    }

    protected function pdoForSchema(string $schema): PDO
    {
        $pdo = $this->newPdo();
        $pdo->exec('SET search_path TO '.ReadConnection::quote($schema));

        return $pdo;
    }

    protected function createBasicCascade(): void
    {
        $this->pdo->exec('CREATE TABLE users (id BIGINT PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE orders (id BIGINT PRIMARY KEY, user_id BIGINT REFERENCES users(id) ON DELETE CASCADE)');
        $this->pdo->exec('CREATE TABLE items (id BIGINT PRIMARY KEY, order_id BIGINT REFERENCES orders(id) ON DELETE CASCADE)');
        $this->pdo->exec('INSERT INTO users VALUES (15), (16)');
        $this->pdo->exec('INSERT INTO orders VALUES (1, 15), (2, 15), (3, 16)');
        $this->pdo->exec('INSERT INTO items VALUES (1, 1), (2, 1), (3, 2), (4, 3)');
    }

    protected function rowCounts(array $tables): array
    {
        $counts = [];
        foreach ($tables as $table) {
            $counts[$table] = (int) $this->pdo->query('SELECT COUNT(*) FROM '.ReadConnection::quote($table))->fetchColumn();
        }

        return $counts;
    }

    protected function cleanupPostgreSql(): void
    {
        if (isset($this->pdo) && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }

        if (isset($this->admin)) {
            foreach (array_reverse($this->schemas) as $schema) {
                $this->admin->exec('DROP SCHEMA '.ReadConnection::quote($schema).' CASCADE');
            }
        }

        unset($this->pdo, $this->admin);
    }
}
