<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Support;

use CascadePreview\Sqlite\ReadConnection;
use PDO;

trait InteractsWithSqlite
{
    protected PDO $pdo;

    protected string $schema = 'main';

    protected function newPdo(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA foreign_keys = ON');

        return $pdo;
    }

    protected function createSchema(): string
    {
        return 'memory_'.bin2hex(random_bytes(6));
    }

    protected function pdoForSchema(string $schema): PDO
    {
        return $this->newPdo();
    }

    protected function createBasicCascade(): void
    {
        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, user_id INTEGER REFERENCES users(id) ON DELETE CASCADE)');
        $this->pdo->exec('CREATE TABLE items (id INTEGER PRIMARY KEY, order_id INTEGER REFERENCES orders(id) ON DELETE CASCADE)');
        $this->pdo->exec('INSERT INTO users VALUES (15), (16)');
        $this->pdo->exec('INSERT INTO orders VALUES (1, 15), (2, 15), (3, 16)');
        $this->pdo->exec('INSERT INTO items VALUES (1, 1), (2, 1), (3, 2), (4, 3)');
    }

    protected function rowCounts(array $tables): array
    {
        $counts = [];
        foreach ($tables as $table) {
            $quoted = ReadConnection::quote($table);
            $counts[$table] = (int) $this->pdo->query('SELECT COUNT(*) FROM "main".'.$quoted)->fetchColumn();
        }

        return $counts;
    }
}
