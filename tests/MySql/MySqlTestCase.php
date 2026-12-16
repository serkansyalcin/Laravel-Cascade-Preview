<?php

declare(strict_types=1);

namespace CascadePreview\Tests\MySql;

use CascadePreview\MySql\ReadConnection;
use PDO;
use PHPUnit\Framework\TestCase;

abstract class MySqlTestCase extends TestCase
{
    protected PDO $pdo;

    protected PDO $admin;

    protected string $schema;

    /** @var list<string> */
    private array $schemas = [];

    protected function setUp(): void
    {
        parent::setUp();

        $dsn = getenv('CASCADE_PREVIEW_MYSQL_DSN');

        if (! $dsn || ! extension_loaded('pdo_mysql')) {
            self::markTestSkipped('Set CASCADE_PREVIEW_MYSQL_DSN and enable pdo_mysql to run real MySQL tests.');
        }

        $this->admin = new PDO($dsn, getenv('CASCADE_PREVIEW_MYSQL_USER') ?: 'root', getenv('CASCADE_PREVIEW_MYSQL_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->schema = $this->createSchema();
        $this->pdo = new PDO($dsn, getenv('CASCADE_PREVIEW_MYSQL_USER') ?: 'root', getenv('CASCADE_PREVIEW_MYSQL_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
        $this->pdo->exec('USE '.ReadConnection::quote($this->schema));
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo) && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }

        if (isset($this->admin)) {
            // Only schemas created by this test are ever dropped.
            $this->admin->exec('SET FOREIGN_KEY_CHECKS = 0');

            foreach (array_reverse($this->schemas) as $schema) {
                $this->admin->exec('DROP DATABASE '.ReadConnection::quote($schema));
            }
        }

        parent::tearDown();
    }

    protected function createSchema(): string
    {
        $schema = 'cascade_preview_test_'.bin2hex(random_bytes(8));
        $this->admin->exec('CREATE DATABASE '.ReadConnection::quote($schema).' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->schemas[] = $schema;

        return $schema;
    }

    protected function createBasicCascade(): void
    {
        $this->pdo->exec('CREATE TABLE users (id BIGINT PRIMARY KEY) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE orders (id BIGINT PRIMARY KEY, user_id BIGINT, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('CREATE TABLE items (id BIGINT PRIMARY KEY, order_id BIGINT, FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE) ENGINE=InnoDB');
        $this->pdo->exec('INSERT INTO users VALUES (15), (16)');
        $this->pdo->exec('INSERT INTO orders VALUES (1, 15), (2, 15), (3, 16)');
        $this->pdo->exec('INSERT INTO items VALUES (1, 1), (2, 1), (3, 2), (4, 3)');
    }

    /** @return array<string, int> */
    protected function rowCounts(array $tables): array
    {
        $counts = [];

        foreach ($tables as $table) {
            $counts[$table] = (int) $this->pdo->query('SELECT COUNT(*) FROM '.ReadConnection::quote($table))->fetchColumn();
        }

        return $counts;
    }
}
