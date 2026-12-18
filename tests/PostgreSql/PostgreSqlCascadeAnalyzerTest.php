<?php

declare(strict_types=1);

namespace CascadePreview\Tests\PostgreSql;

use CascadePreview\Analysis\AnalysisLimits;
use CascadePreview\Exceptions\AnalysisLimitExceeded;
use CascadePreview\Exceptions\RecordNotFound;
use CascadePreview\Exceptions\UnsupportedDatabase;
use CascadePreview\Exceptions\UnsupportedSchema;
use CascadePreview\PostgreSql\ReadConnection;
use CascadePreview\PostgreSqlCascadeAnalyzer;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;

final class PostgreSqlCascadeAnalyzerTest extends PostgreSqlTestCase
{
    public function test_nested_counts_match_a_real_delete_without_mutating_data_or_pdo_settings(): void
    {
        $this->createBasicCascade();
        $before = $this->rowCounts(['users', 'orders', 'items']);
        $this->pdo->setAttribute(PDO::ATTR_CASE, PDO::CASE_UPPER);
        $this->pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
        $this->pdo->beginTransaction();
        $preview = (new PostgreSqlCascadeAnalyzer($this->pdo, 'tenant'))->preview('users', 15);

        self::assertSame('tenant', $preview->connection);
        self::assertSame(6, $preview->totalAffectedRows());
        self::assertSame(5, $preview->totalRelatedRows());
        self::assertTrue($this->pdo->inTransaction());
        self::assertSame(PDO::CASE_UPPER, $this->pdo->getAttribute(PDO::ATTR_CASE));
        self::assertTrue($this->pdo->getAttribute(PDO::ATTR_STRINGIFY_FETCHES));
        self::assertSame($before, $this->rowCounts(array_keys($before)));

        $this->pdo->exec('DELETE FROM users WHERE id = 15');
        $after = $this->rowCounts(array_keys($before));
        $this->pdo->rollBack();
        foreach ($before as $table => $count) {
            self::assertSame($count - $after[$table], $preview->rowsFor($table));
        }
    }

    public function test_overlapping_paths_are_deduplicated_before_descendants_are_counted(): void
    {
        $this->pdo->exec('CREATE TABLE roots (id INT PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE parents (id INT PRIMARY KEY, root_id INT REFERENCES roots(id) ON DELETE CASCADE)');
        $this->pdo->exec('CREATE TABLE children (id INT PRIMARY KEY, root_id INT REFERENCES roots(id) ON DELETE CASCADE, parent_id INT REFERENCES parents(id) ON DELETE CASCADE)');
        $this->pdo->exec('CREATE TABLE leaves (id INT PRIMARY KEY, child_id INT REFERENCES children(id) ON DELETE CASCADE)');
        $this->pdo->exec('INSERT INTO roots VALUES (1), (2)');
        $this->pdo->exec('INSERT INTO parents VALUES (1, 1), (2, 2)');
        $this->pdo->exec('INSERT INTO children VALUES (1, 1, 1), (2, 2, 1), (3, 2, 2)');
        $this->pdo->exec('INSERT INTO leaves VALUES (1, 1), (2, 2), (3, 3)');
        $before = $this->rowCounts(['roots', 'parents', 'children', 'leaves']);
        $preview = (new PostgreSqlCascadeAnalyzer($this->pdo, limits: new AnalysisLimits(batchSize: 1)))->preview('roots', 1);

        self::assertSame(6, $preview->totalAffectedRows());
        self::assertSame(2, $preview->rowsFor('children'));
        self::assertSame(2, $preview->rowsFor('leaves'));
        $this->pdo->beginTransaction();
        $this->pdo->exec('DELETE FROM roots WHERE id = 1');
        $after = $this->rowCounts(array_keys($before));
        $this->pdo->rollBack();
        foreach ($before as $table => $count) {
            self::assertSame($count - $after[$table], $preview->rowsFor($table));
        }
    }

    public function test_quoted_schema_table_columns_and_string_keys_match_an_actual_delete(): void
    {
        $this->pdo = $this->pdoForSchema($this->createSchema('"tenant'));
        $this->pdo->exec('CREATE TABLE "app_Us""ers" ("Key""Id" TEXT PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE "app_Ord""ers" (id INT PRIMARY KEY, "User""Key" TEXT REFERENCES "app_Us""ers"("Key""Id") ON DELETE CASCADE)');
        $key = "0015' OR 1=1 --";
        $this->pdo->prepare('INSERT INTO "app_Us""ers" VALUES (?), (?)')->execute([$key, 'other']);
        $this->pdo->prepare('INSERT INTO "app_Ord""ers" VALUES (1, ?)')->execute([$key]);
        $preview = (new PostgreSqlCascadeAnalyzer($this->pdo))->preview('app_Us"ers', $key);
        self::assertSame($key, $preview->rootKey);
        self::assertSame(2, $preview->totalAffectedRows());

        $this->pdo->beginTransaction();
        $this->pdo->prepare('DELETE FROM "app_Us""ers" WHERE "Key""Id" = ?')->execute([$key]);
        self::assertSame(0, $this->rowCounts(['app_Ord"ers'])['app_Ord"ers']);
        self::assertSame(1, $this->rowCounts(['app_Us"ers'])['app_Us"ers']);
        $this->pdo->rollBack();
    }

    public function test_root_resolution_uses_the_visible_table_even_when_it_is_not_in_the_first_schema(): void
    {
        $this->createBasicCascade();
        $other = $this->createSchema();
        $this->admin->exec('CREATE TABLE '.ReadConnection::quote($other).'.orders (id INT PRIMARY KEY)');
        $this->pdo->exec('SET search_path TO '.ReadConnection::quote($other).', '.ReadConnection::quote($this->schema));

        self::assertSame(6, (new PostgreSqlCascadeAnalyzer($this->pdo))->preview('users', 15)->totalAffectedRows());
    }

    #[DataProvider('stringKeys')]
    public function test_native_key_types_and_alternate_unique_references_use_database_comparisons(string $type, string $key): void
    {
        $this->pdo->exec("CREATE TABLE users (id {$type} PRIMARY KEY, code TEXT UNIQUE)");
        $this->pdo->exec('CREATE TABLE orders (id INT PRIMARY KEY, code TEXT REFERENCES users(code) ON DELETE CASCADE)');
        $this->pdo->prepare("INSERT INTO users VALUES (?, 'Customer')")->execute([$key]);
        $this->pdo->exec("INSERT INTO orders VALUES (1, 'Customer'), (2, NULL)");
        $preview = (new PostgreSqlCascadeAnalyzer($this->pdo))->preview('users', $key);
        self::assertSame($key, $preview->rootKey);
        self::assertSame(2, $preview->totalAffectedRows());
    }

    public static function stringKeys(): iterable
    {
        yield 'UUID' => ['UUID', '2a75ca29-5921-4eb3-912e-4a9219b370a6'];
        yield 'text' => ['TEXT', '0015'];
        yield 'BIGINT' => ['BIGINT', '9223372036854775807'];
    }

    #[DataProvider('limits')]
    public function test_limits_fail_without_partial_reports_or_mutations(AnalysisLimits $limits): void
    {
        $this->createBasicCascade();
        $before = $this->rowCounts(['users', 'orders', 'items']);
        try {
            (new PostgreSqlCascadeAnalyzer($this->pdo, limits: $limits))->preview('users', 15);
            self::fail('The limit must stop this preview.');
        } catch (AnalysisLimitExceeded) {
            self::assertSame($before, $this->rowCounts(array_keys($before)));
        }
    }

    public static function limits(): iterable
    {
        yield 'rows' => [new AnalysisLimits(maxRows: 5)];
        yield 'queries' => [new AnalysisLimits(maxQueries: 2)];
        yield 'depth' => [new AnalysisLimits(maxDepth: 1)];
    }

    public function test_exact_limits_and_a_read_only_transaction_allow_a_complete_report(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('BEGIN READ ONLY');
        self::assertSame(6, (new PostgreSqlCascadeAnalyzer($this->pdo, limits: new AnalysisLimits(maxRows: 6, batchSize: 1)))->preview('users', 15)->totalAffectedRows());
        self::assertTrue($this->pdo->inTransaction());
        $this->pdo->rollBack();
    }

    public function test_it_does_not_reuse_counts_or_schema_between_previews(): void
    {
        $this->createBasicCascade();
        $analyzer = new PostgreSqlCascadeAnalyzer($this->pdo);
        self::assertSame(6, $analyzer->preview('users', 15)->totalAffectedRows());
        $this->pdo->exec('CREATE TABLE notes (id INT PRIMARY KEY, user_id BIGINT REFERENCES users(id) ON DELETE CASCADE)');
        $this->pdo->exec('INSERT INTO notes VALUES (1, 15)');
        self::assertSame(7, $analyzer->preview('users', 15)->totalAffectedRows());
        $this->expectException(RecordNotFound::class);
        $analyzer->preview('users', 999);
    }

    public function test_no_action_references_are_conservative_when_the_same_rows_also_cascade(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('CREATE TABLE holds (id INT PRIMARY KEY, user_id BIGINT REFERENCES users(id) ON DELETE CASCADE, order_id BIGINT REFERENCES orders(id) ON DELETE NO ACTION)');
        $this->pdo->exec('INSERT INTO holds VALUES (1, 15, 1)');
        $preview = (new PostgreSqlCascadeAnalyzer($this->pdo))->preview('users', 15);
        self::assertSame(1, $preview->blockers[0]->rows);
        self::assertSame('NO ACTION', $preview->blockers[0]->rule);
        self::assertSame(7, $preview->totalAffectedRows());

        // Immediate NO ACTION is checked after the statement: both rows can disappear.
        $this->pdo->beginTransaction();
        $this->pdo->exec('DELETE FROM users WHERE id = 15');
        self::assertSame(0, $this->rowCounts(['holds'])['holds']);
        $this->pdo->rollBack();
    }

    #[DataProvider('deferralModes')]
    public function test_deferrable_constraints_fail_explicitly_without_changing_the_callers_timing(string $mode): void
    {
        $this->createBasicCascade();
        $this->pdo->exec("CREATE TABLE holds (user_id BIGINT REFERENCES users(id) ON DELETE NO ACTION DEFERRABLE INITIALLY {$mode})");
        $this->pdo->exec('INSERT INTO holds VALUES (15)');
        $this->pdo->beginTransaction();
        $this->pdo->exec('SET CONSTRAINTS ALL DEFERRED');
        try {
            (new PostgreSqlCascadeAnalyzer($this->pdo))->preview('users', 15);
            self::fail('Deferrable foreign keys must be explicit unsupported cases.');
        } catch (UnsupportedSchema $exception) {
            self::assertStringContainsString('Deferrable foreign key', $exception->getMessage());
        }
        self::assertTrue($this->pdo->inTransaction());
        $this->pdo->exec('DELETE FROM users WHERE id = 15');
        $this->pdo->exec('DELETE FROM holds WHERE user_id = 15');
        $this->pdo->exec('SET CONSTRAINTS ALL IMMEDIATE');
        $this->pdo->rollBack();
    }

    public static function deferralModes(): iterable
    {
        yield ['IMMEDIATE'];
        yield ['DEFERRED'];
    }

    #[DataProvider('unsupportedSchemas')]
    public function test_unsupported_schema_shapes_fail_explicitly(array $statements, string $table, string $message): void
    {
        foreach ($statements as $sql) {
            $this->pdo->exec($sql);
        }
        $this->expectException(UnsupportedSchema::class);
        $this->expectExceptionMessage($message);
        (new PostgreSqlCascadeAnalyzer($this->pdo))->preview($table, 1);
    }

    public static function unsupportedSchemas(): iterable
    {
        yield 'self reference' => [['CREATE TABLE users (id INT PRIMARY KEY, parent_id INT REFERENCES users(id) ON DELETE CASCADE)'], 'users', 'Cyclic cascade'];
        yield 'composite key' => [['CREATE TABLE users (id INT, other INT, PRIMARY KEY(id, other))'], 'users', 'single integer'];
        yield 'missing primary key' => [['CREATE TABLE users (id INT UNIQUE)'], 'users', 'primary key'];
        yield 'deferrable primary key' => [['CREATE TABLE users (id INT PRIMARY KEY DEFERRABLE INITIALLY DEFERRED)'], 'users', 'non-deferrable'];
        yield 'unsupported key type' => [['CREATE TABLE users (id NUMERIC PRIMARY KEY)'], 'users', 'primary key'];
        yield 'partitioned table' => [['CREATE TABLE users (id INT PRIMARY KEY) PARTITION BY RANGE(id)'], 'users', 'ordinary PostgreSQL table'];
        yield 'inherited table' => [['CREATE TABLE users (id INT PRIMARY KEY)', 'CREATE TABLE children () INHERITS (users)'], 'users', 'inheritance'];
        yield 'view' => [['CREATE VIEW users AS SELECT 1 AS id'], 'users', 'ordinary PostgreSQL table'];
        yield 'composite foreign key' => [['CREATE TABLE users (id INT PRIMARY KEY, a INT, b INT, UNIQUE(a,b))', 'CREATE TABLE children (id INT PRIMARY KEY, a INT, b INT, FOREIGN KEY(a,b) REFERENCES users(a,b) ON DELETE CASCADE)'], 'users', 'Composite foreign key'];
        yield 'unvalidated foreign key' => [['CREATE TABLE users (id INT PRIMARY KEY)', 'CREATE TABLE children (id INT PRIMARY KEY, user_id INT)', 'ALTER TABLE children ADD FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE NOT VALID'], 'users', 'validated'];
        yield 'disabled enforcement trigger' => [['CREATE TABLE users (id INT PRIMARY KEY)', 'CREATE TABLE children (id INT PRIMARY KEY, user_id INT REFERENCES users(id) ON DELETE CASCADE)', 'ALTER TABLE users DISABLE TRIGGER ALL'], 'users', 'enforcement triggers'];
    }

    public function test_cross_schema_references_are_rejected_instead_of_merging_table_names(): void
    {
        $this->createBasicCascade();
        $other = ReadConnection::quote($this->createSchema());
        $schema = ReadConnection::quote($this->schema);
        $this->pdo->exec("CREATE TABLE {$other}.holds (user_id BIGINT REFERENCES {$schema}.users(id) ON DELETE RESTRICT)");
        $this->expectException(UnsupportedSchema::class);
        $this->expectExceptionMessage('Cross-schema');
        (new PostgreSqlCascadeAnalyzer($this->pdo))->preview('users', 15);
    }

    public function test_replica_sessions_are_rejected(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('SET session_replication_role = replica');
        $this->expectException(UnsupportedDatabase::class);
        (new PostgreSqlCascadeAnalyzer($this->pdo))->preview('users', 15);
    }

    #[DataProvider('permissionCases')]
    public function test_read_only_accounts_need_complete_child_visibility(bool $rls, bool $childAccess): void
    {
        $this->createBasicCascade();
        $username = 'cp_reader_'.bin2hex(random_bytes(5));
        $this->admin->exec("CREATE ROLE {$username} LOGIN PASSWORD 'test-only'");
        $schema = ReadConnection::quote($this->schema);
        try {
            $this->admin->exec("GRANT USAGE ON SCHEMA {$schema} TO {$username}");
            $this->admin->exec("GRANT SELECT ON {$schema}.users TO {$username}");
            if ($childAccess) {
                $this->admin->exec("GRANT SELECT ON ALL TABLES IN SCHEMA {$schema} TO {$username}");
            }
            if ($rls) {
                $this->pdo->exec('ALTER TABLE orders ENABLE ROW LEVEL SECURITY');
                $this->pdo->exec('CREATE POLICY hidden ON orders USING (false)');
            }
            $pdo = new PDO(getenv('CASCADE_PREVIEW_PGSQL_DSN'), $username, 'test-only', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('SET search_path TO '.$schema);
            if ($rls || ! $childAccess) {
                $this->expectException(UnsupportedSchema::class);
                $this->expectExceptionMessage('complete SELECT access');
            }
            self::assertSame(6, (new PostgreSqlCascadeAnalyzer($pdo))->preview('users', 15)->totalAffectedRows());
        } finally {
            $this->admin->exec("DROP OWNED BY {$username}");
            $this->admin->exec("DROP ROLE {$username}");
        }
    }

    public static function permissionCases(): iterable
    {
        yield 'SELECT only' => [false, true];
        yield 'missing child SELECT' => [false, false];
        yield 'active child RLS' => [true, true];
    }
}
