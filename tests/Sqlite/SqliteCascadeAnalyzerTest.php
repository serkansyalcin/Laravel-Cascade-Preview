<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Sqlite;

use CascadePreview\Analysis\AnalysisLimits;
use CascadePreview\Exceptions\AnalysisLimitExceeded;
use CascadePreview\Exceptions\RecordNotFound;
use CascadePreview\Exceptions\UnsupportedDatabase;
use CascadePreview\Exceptions\UnsupportedSchema;
use CascadePreview\SqliteCascadeAnalyzer;
use CascadePreview\Tests\Support\InteractsWithSqlite;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SqliteCascadeAnalyzerTest extends TestCase
{
    use InteractsWithSqlite;

    protected function setUp(): void
    {
        $this->pdo = $this->newPdo();
    }

    public function test_nested_preview_matches_actual_delete_and_preserves_a_read_only_transaction(): void
    {
        $this->createBasicCascade();
        $before = $this->rowCounts(['users', 'orders', 'items']);
        $this->pdo->exec('PRAGMA query_only = ON');
        $this->pdo->beginTransaction();
        $preview = (new SqliteCascadeAnalyzer($this->pdo, 'tenant'))->preview('users', 15);
        self::assertSame(6, $preview->totalAffectedRows());
        self::assertSame(5, $preview->totalRelatedRows());
        self::assertSame('tenant', $preview->connection);
        self::assertTrue($this->pdo->inTransaction());
        self::assertSame($before, $this->rowCounts(array_keys($before)));
        self::assertSame(1, (int) $this->pdo->query('PRAGMA query_only')->fetchColumn());
        $this->pdo->rollBack();
        $this->pdo->exec('PRAGMA query_only = OFF');
        $this->pdo->beginTransaction();
        $this->pdo->exec('DELETE FROM users WHERE id = 15');
        $after = $this->rowCounts(array_keys($before));
        $this->pdo->rollBack();
        foreach ($before as $table => $count) {
            self::assertSame($count - $after[$table], $preview->rowsFor($table));
        }
    }

    public function test_overlapping_paths_count_each_child_once_before_following_descendants(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('ALTER TABLE items ADD user_id INTEGER REFERENCES users(id) ON DELETE CASCADE');
        $this->pdo->exec('UPDATE items SET user_id = 15 WHERE id IN (1, 2, 4)');
        $this->pdo->exec('CREATE TABLE leaves (id INTEGER PRIMARY KEY, item_id INTEGER REFERENCES items(id) ON DELETE CASCADE)');
        $this->pdo->exec('INSERT INTO leaves VALUES (1, 1), (2, 4)');
        $before = $this->rowCounts(['users', 'orders', 'items', 'leaves']);
        $preview = (new SqliteCascadeAnalyzer($this->pdo, limits: new AnalysisLimits(batchSize: 1)))->preview('users', 15);
        self::assertSame(4, $preview->rowsFor('items'));
        self::assertSame(9, $preview->totalAffectedRows());
        $this->pdo->exec('DELETE FROM users WHERE id = 15');
        $after = $this->rowCounts(array_keys($before));
        foreach ($before as $table => $count) {
            self::assertSame($count - $after[$table], $preview->rowsFor($table));
        }
    }

    public function test_quoted_identifiers_string_keys_and_implicit_referenced_primary_keys(): void
    {
        $this->pdo->exec('CREATE TABLE "app_Us""ers" ("Key""Id" TEXT NOT NULL PRIMARY KEY) WITHOUT ROWID');
        $this->pdo->exec('CREATE TABLE "app_Ord""ers" (id INTEGER PRIMARY KEY, user_id TEXT REFERENCES "app_Us""ers" ON DELETE CASCADE)');
        $key = "0015' OR 1=1 --";
        $this->pdo->prepare('INSERT INTO "app_Us""ers" VALUES (?), (?)')->execute([$key, 'other']);
        $this->pdo->prepare('INSERT INTO "app_Ord""ers" VALUES (1, ?)')->execute([$key]);
        $preview = (new SqliteCascadeAnalyzer($this->pdo))->preview('app_Us"ers', $key);
        self::assertSame($key, $preview->rootKey);
        self::assertSame(2, $preview->totalAffectedRows());
        $this->pdo->prepare('DELETE FROM "app_Us""ers" WHERE "Key""Id" = ?')->execute([$key]);
        self::assertSame(0, $this->rowCounts(['app_Ord"ers'])['app_Ord"ers']);
        self::assertSame(1, $this->rowCounts(['app_Us"ers'])['app_Us"ers']);
    }

    #[DataProvider('affinities')]
    public function test_matching_uses_parent_affinity_and_collation(string $parentType, string $childType, string $target, string $other, string $reference, ?int $expected): void
    {
        $this->pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, code {$parentType} UNIQUE)");
        $this->pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, code {$childType} REFERENCES users(code) ON DELETE CASCADE)");
        $this->pdo->prepare('INSERT INTO users VALUES (1, ?), (2, ?)')->execute([$target, $other]);
        $this->pdo->prepare('INSERT INTO orders VALUES (1, ?)')->execute([$reference]);
        if ($expected === null) {
            $this->expectException(UnsupportedSchema::class);
            $this->expectExceptionMessage('affinities');
        }
        $preview = (new SqliteCascadeAnalyzer($this->pdo))->preview('users', 1);
        self::assertSame($expected, $preview->rowsFor('orders'));
        $this->pdo->exec('DELETE FROM users WHERE id = 1');
        self::assertSame(1 - $expected, $this->rowCounts(['orders'])['orders']);
    }

    public static function affinities(): iterable
    {
        yield 'parent TEXT overrides child INTEGER' => ['TEXT', 'INTEGER', '001', '1', '1', null];
        yield 'parent INTEGER converts child TEXT' => ['INTEGER', 'TEXT', '1', '2', '001', null];
        yield 'parent NOCASE overrides child BINARY' => ['TEXT COLLATE NOCASE', 'TEXT COLLATE BINARY', 'Customer', 'other', 'customer', 1];
    }

    #[DataProvider('deferredRules')]
    public function test_deferred_references_preserve_timing_and_report_potential_blockers(string $rule, bool $pragma): void
    {
        $this->createBasicCascade();
        $this->pdo->exec("CREATE TABLE holds (user_id INTEGER REFERENCES users(id) ON DELETE {$rule} DEFERRABLE INITIALLY DEFERRED)");
        $this->pdo->exec('INSERT INTO holds VALUES (15)');
        $this->pdo->beginTransaction();
        if ($pragma) {
            $this->pdo->exec('PRAGMA defer_foreign_keys = ON');
        }
        $preview = (new SqliteCascadeAnalyzer($this->pdo))->preview('users', 15);
        self::assertSame($rule, $preview->blockers[0]->rule);
        self::assertSame(1, $preview->blockers[0]->rows);
        self::assertSame((int) $pragma, (int) $this->pdo->query('PRAGMA defer_foreign_keys')->fetchColumn());
        if ($rule === 'RESTRICT' && ! $pragma) {
            try {
                $this->pdo->exec('DELETE FROM users WHERE id = 15');
                self::fail('RESTRICT must reject deletion immediately even for a deferred constraint.');
            } catch (PDOException $exception) {
                self::assertSame('23000', $exception->getCode());
            }
        } else {
            $this->pdo->exec('DELETE FROM users WHERE id = 15');
            $this->pdo->exec('DELETE FROM holds');
            $this->pdo->commit();
            self::assertSame(1, $this->rowCounts(['users'])['users']);

            return;
        }
        self::assertTrue($this->pdo->inTransaction());
        $this->pdo->rollBack();
    }

    public static function deferredRules(): iterable
    {
        yield 'deferred NO ACTION' => ['NO ACTION', false];
        yield 'deferred RESTRICT' => ['RESTRICT', false];
        yield 'session deferral' => ['RESTRICT', true];
    }

    public function test_an_unrepaired_deferred_reference_fails_at_commit_and_can_be_rolled_back(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('CREATE TABLE holds (user_id INTEGER REFERENCES users(id) DEFERRABLE INITIALLY DEFERRED)');
        $this->pdo->exec('INSERT INTO holds VALUES (15)');
        $this->pdo->beginTransaction();
        $preview = (new SqliteCascadeAnalyzer($this->pdo))->preview('users', 15);
        self::assertTrue($preview->hasBlockers());
        $this->pdo->exec('DELETE FROM users WHERE id = 15');
        try {
            $this->pdo->commit();
            self::fail('The deferred reference must reject commit.');
        } catch (PDOException $exception) {
            self::assertSame('23000', $exception->getCode());
            self::assertTrue($this->pdo->inTransaction());
            $this->pdo->rollBack();
        }
        self::assertSame(2, $this->rowCounts(['users'])['users']);
    }

    #[DataProvider('limits')]
    public function test_limits_stop_analysis_without_mutations(AnalysisLimits $limits): void
    {
        $this->createBasicCascade();
        $before = $this->rowCounts(['users', 'orders', 'items']);
        try {
            (new SqliteCascadeAnalyzer($this->pdo, limits: $limits))->preview('users', 15);
            self::fail('Expected an explicit analysis limit.');
        } catch (AnalysisLimitExceeded) {
            self::assertSame($before, $this->rowCounts(array_keys($before)));
        }
    }

    public static function limits(): iterable
    {
        yield [new AnalysisLimits(maxRows: 5)];
        yield [new AnalysisLimits(maxQueries: 2)];
        yield [new AnalysisLimits(maxDepth: 1)];
    }

    public function test_enforcement_is_required_and_never_enabled_by_the_analyzer(): void
    {
        $this->pdo->exec('PRAGMA foreign_keys = OFF');
        try {
            (new SqliteCascadeAnalyzer($this->pdo))->preview('users', 1);
            self::fail('Disabled enforcement must fail.');
        } catch (UnsupportedDatabase) {
            self::assertSame(0, (int) $this->pdo->query('PRAGMA foreign_keys')->fetchColumn());
        }
    }

    #[DataProvider('unsupportedSchemas')]
    public function test_unsupported_cases_fail_explicitly(array $statements): void
    {
        foreach ($statements as $sql) {
            $this->pdo->exec($sql);
        }
        $this->expectException(UnsupportedSchema::class);
        (new SqliteCascadeAnalyzer($this->pdo))->preview('users', 1);
    }

    public static function unsupportedSchemas(): iterable
    {
        yield 'nullable text key' => [['CREATE TABLE users (id TEXT PRIMARY KEY)']];
        yield 'nullable INTEGER PRIMARY KEY DESC' => [['CREATE TABLE users (id INTEGER PRIMARY KEY DESC)']];
        yield 'composite key' => [['CREATE TABLE users (id INT, other INT, PRIMARY KEY(id, other))']];
        yield 'BLOB storage' => [['CREATE TABLE users (id TEXT NOT NULL PRIMARY KEY)', "INSERT INTO users VALUES (X'31')"]];
        yield 'cycle' => [['CREATE TABLE users (id INTEGER PRIMARY KEY, parent INTEGER REFERENCES users(id) ON DELETE CASCADE)']];
        yield 'temporary shadow' => [['CREATE TABLE users (id INTEGER PRIMARY KEY)', 'CREATE TEMP TABLE users (id INTEGER PRIMARY KEY)']];
        yield 'attachment' => [["ATTACH ':memory:' AS other"]];
        yield 'view' => [['CREATE VIEW users AS SELECT 1 AS id']];
        yield 'composite foreign key' => [['CREATE TABLE users (id INTEGER PRIMARY KEY, a INT, b INT, UNIQUE(a,b))', 'CREATE TABLE children (id INTEGER PRIMARY KEY, a INT, b INT, FOREIGN KEY(a,b) REFERENCES users(a,b) ON DELETE CASCADE)']];
        yield 'missing referenced column' => [['CREATE TABLE users (id INTEGER PRIMARY KEY)', 'CREATE TABLE children (id INTEGER PRIMARY KEY, parent_id INT REFERENCES users(missing) ON DELETE CASCADE)']];
    }

    public function test_previews_use_fresh_counts_and_missing_records_fail(): void
    {
        $this->createBasicCascade();
        $analyzer = new SqliteCascadeAnalyzer($this->pdo);
        self::assertSame(6, $analyzer->preview('users', 15)->totalAffectedRows());
        $this->pdo->exec('INSERT INTO orders VALUES (4, 15)');
        self::assertSame(7, $analyzer->preview('users', 15)->totalAffectedRows());
        $this->expectException(RecordNotFound::class);
        $analyzer->preview('users', 999);
    }

    public function test_strict_tables_keep_the_same_counting_rules(): void
    {
        $this->pdo->exec('CREATE TABLE users (id TEXT NOT NULL PRIMARY KEY) STRICT');
        $this->pdo->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, user_id TEXT REFERENCES users(id) ON DELETE CASCADE) STRICT');
        $this->pdo->exec("INSERT INTO users VALUES ('0015')");
        $this->pdo->exec("INSERT INTO orders VALUES (1, '0015')");
        self::assertSame(2, (new SqliteCascadeAnalyzer($this->pdo))->preview('users', '0015')->totalAffectedRows());
        $this->pdo->exec("DELETE FROM users WHERE id = '0015'");
        self::assertSame(0, $this->rowCounts(['orders'])['orders']);
    }

    public function test_pre_existing_violations_fail_instead_of_returning_a_complete_report(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('PRAGMA foreign_keys = OFF');
        $this->pdo->exec('INSERT INTO orders VALUES (4, 999)');
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->expectException(UnsupportedSchema::class);
        $this->expectExceptionMessage('foreign key violations');
        (new SqliteCascadeAnalyzer($this->pdo))->preview('users', 15);
    }
}
