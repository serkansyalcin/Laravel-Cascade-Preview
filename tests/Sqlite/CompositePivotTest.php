<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Sqlite;

use CascadePreview\Analysis\AnalysisLimits;
use CascadePreview\Exceptions\AnalysisLimitExceeded;
use CascadePreview\Exceptions\UnsupportedSchema;
use CascadePreview\SqliteCascadeAnalyzer;
use CascadePreview\Tests\Support\InteractsWithSqlite;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CompositePivotTest extends TestCase
{
    use InteractsWithSqlite;

    protected function setUp(): void
    {
        $this->pdo = $this->newPdo();
    }

    #[DataProvider('pivotParents')]
    public function test_existing_pivot_schema_matches_deletes_from_either_parent(bool $withoutRowid, string $parent, int $id): void
    {
        $this->pdo->exec('CREATE TABLE components (id INTEGER PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE incidents (id INTEGER PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE component_incident (
            component_id INTEGER NOT NULL REFERENCES components(id) ON DELETE CASCADE,
            incident_id INTEGER NOT NULL REFERENCES incidents(id) ON DELETE CASCADE,
            impact_status TEXT,
            PRIMARY KEY(incident_id, component_id)
        )'.($withoutRowid ? ' WITHOUT ROWID' : ''));
        $this->pdo->exec('INSERT INTO components VALUES (1),(2)');
        $this->pdo->exec('INSERT INTO incidents VALUES (10),(11)');
        $this->pdo->exec("INSERT INTO component_incident VALUES (1,10,'partial'),(2,10,'major'),(1,11,NULL)");
        $schema = $this->pdo->query('SELECT sql FROM sqlite_schema ORDER BY name')->fetchAll();
        $rows = $this->pdo->query('SELECT * FROM component_incident ORDER BY component_id,incident_id')->fetchAll();
        $before = $this->rowCounts(['components', 'incidents', 'component_incident']);
        $this->pdo->beginTransaction();
        $report = (new SqliteCascadeAnalyzer($this->pdo, limits: new AnalysisLimits(batchSize: 1)))->preview($parent, $id);
        self::assertSame(3, $report->totalAffectedRows());
        self::assertSame(2, $report->totalRelatedRows());
        self::assertSame(2, $report->rowsFor('component_incident'));
        self::assertTrue($this->pdo->inTransaction());
        self::assertSame($schema, $this->pdo->query('SELECT sql FROM sqlite_schema ORDER BY name')->fetchAll());
        self::assertSame($rows, $this->pdo->query('SELECT * FROM component_incident ORDER BY component_id,incident_id')->fetchAll());
        self::assertSame(1, (int) $this->pdo->query('PRAGMA foreign_keys')->fetchColumn());
        $this->pdo->exec("DELETE FROM {$parent} WHERE id = {$id}");
        $after = $this->rowCounts(array_keys($before));
        $this->pdo->rollBack();
        foreach ($before as $table => $count) {
            self::assertSame($count - $after[$table], $report->rowsFor($table));
        }
    }

    public static function pivotParents(): iterable
    {
        foreach ([false, true] as $withoutRowid) {
            yield [$withoutRowid, 'incidents', 10];
            yield [$withoutRowid, 'components', 1];
        }
    }

    private function overlappingGraph(bool $withoutRowid): void
    {
        $this->pdo->exec('CREATE TABLE roots (id INTEGER PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE branches (id INTEGER PRIMARY KEY, root_id INTEGER REFERENCES roots(id) ON DELETE CASCADE)');
        $this->pdo->exec('CREATE TABLE links (
            "part""key" TEXT NOT NULL, n INTEGER NOT NULL,
            root_id INTEGER REFERENCES roots(id) ON DELETE CASCADE,
            branch_id INTEGER REFERENCES branches(id) ON DELETE CASCADE,
            code TEXT UNIQUE, PRIMARY KEY(n,"part""key")
        )'.($withoutRowid ? ' WITHOUT ROWID' : ''));
        $this->pdo->exec('CREATE TABLE leaves (id INTEGER PRIMARY KEY, code TEXT REFERENCES links(code) ON DELETE CASCADE)');
        $this->pdo->exec('INSERT INTO roots VALUES (1),(2)');
        $this->pdo->exec('INSERT INTO branches VALUES (1,1),(2,2)');
        // Concatenating individual tuple values would conflate ("1",23) with ("12",3).
        $this->pdo->exec("INSERT INTO links VALUES ('1',23,1,1,'a'),('12',3,1,1,'b'),('1',3,2,1,'c'),('other',3,2,2,'d')");
        $this->pdo->exec("INSERT INTO leaves VALUES (1,'a'),(2,'b'),(3,'c'),(4,'d')");
    }

    #[DataProvider('layouts')]
    public function test_typed_tuples_overlap_and_descendants_match_actual_deletion(bool $withoutRowid, int $batchSize): void
    {
        $this->overlappingGraph($withoutRowid);
        $before = $this->rowCounts(['roots', 'branches', 'links', 'leaves']);
        $this->pdo->exec('PRAGMA query_only = ON');
        $report = (new SqliteCascadeAnalyzer($this->pdo, limits: new AnalysisLimits(batchSize: $batchSize, maxRows: 8)))->preview('roots', 1);
        self::assertSame(3, $report->rowsFor('links'));
        self::assertSame(3, $report->rowsFor('leaves'));
        self::assertSame(8, $report->totalAffectedRows());
        self::assertSame($before, $this->rowCounts(array_keys($before)));
        $this->pdo->exec('PRAGMA query_only = OFF');
        $this->pdo->exec('DELETE FROM roots WHERE id=1');
        $after = $this->rowCounts(array_keys($before));
        foreach ($before as $table => $count) {
            self::assertSame($count - $after[$table], $report->rowsFor($table));
        }
    }

    public static function layouts(): iterable
    {
        foreach ([false, true] as $layout) {
            foreach ([1, 2, 1000] as $batchSize) {
                yield [$layout, $batchSize];
            }
        }
    }

    #[DataProvider('blockerRules')]
    public function test_composite_parents_report_only_matching_blockers_across_batches(string $rule): void
    {
        $this->overlappingGraph(true);
        $this->pdo->exec("CREATE TABLE holds (code TEXT REFERENCES links(code) ON DELETE {$rule})");
        $this->pdo->exec("INSERT INTO holds VALUES ('a'),('a'),('c'),('d'),(NULL)");
        $before = $this->rowCounts(['roots', 'branches', 'links', 'leaves', 'holds']);
        $report = (new SqliteCascadeAnalyzer($this->pdo, limits: new AnalysisLimits(batchSize: 1)))->preview('roots', 1);
        self::assertSame(3, $report->blockers[0]->rows);
        self::assertSame('links', $report->blockers[0]->referencedTable);
        self::assertSame($rule, $report->blockers[0]->rule);
        self::assertSame(8, $report->totalAffectedRows());
        try {
            $this->pdo->exec('DELETE FROM roots WHERE id=1');
            self::fail('The real delete must be blocked.');
        } catch (PDOException $exception) {
            self::assertSame('23000', $exception->getCode());
        }
        self::assertSame($before, $this->rowCounts(array_keys($before)));
    }

    public static function blockerRules(): iterable
    {
        yield ['RESTRICT'];
        yield ['NO ACTION'];
    }

    #[DataProvider('limits')]
    public function test_tuple_graphs_obey_limits_without_mutating_data(AnalysisLimits $limits): void
    {
        $this->overlappingGraph(true);
        $before = $this->rowCounts(['roots', 'branches', 'links', 'leaves']);
        try {
            (new SqliteCascadeAnalyzer($this->pdo, limits: $limits))->preview('roots', 1);
            self::fail('Expected an explicit limit failure.');
        } catch (AnalysisLimitExceeded) {
            self::assertSame($before, $this->rowCounts(array_keys($before)));
        }
    }

    public static function limits(): iterable
    {
        yield [new AnalysisLimits(maxRows: 7, batchSize: 1)];
        yield [new AnalysisLimits(maxQueries: 2, batchSize: 1)];
        yield [new AnalysisLimits(maxDepth: 1)];
    }

    public function test_large_composite_parent_batches_bind_the_full_tuple(): void
    {
        $this->overlappingGraph(true);
        $link = $this->pdo->prepare('INSERT INTO links VALUES (?, ?, 1, 1, ?)');
        $leaf = $this->pdo->prepare('INSERT INTO leaves VALUES (?, ?)');
        for ($i = 10; $i < 1010; $i++) {
            $link->execute(['batch', $i, 'code-'.$i]);
            $leaf->execute([$i, 'code-'.$i]);
        }
        $before = $this->rowCounts(['roots', 'branches', 'links', 'leaves']);
        $report = (new SqliteCascadeAnalyzer($this->pdo, limits: new AnalysisLimits(batchSize: 1000)))->preview('roots', 1);
        self::assertSame(1003, $report->rowsFor('links'));
        self::assertSame(1003, $report->rowsFor('leaves'));
        $this->pdo->exec('DELETE FROM roots WHERE id=1');
        $after = $this->rowCounts(array_keys($before));
        foreach ($before as $table => $count) {
            self::assertSame($count - $after[$table], $report->rowsFor($table));
        }
    }

    public function test_composite_roots_fail_with_an_explicit_api_error(): void
    {
        $this->overlappingGraph(true);
        $this->expectException(UnsupportedSchema::class);
        $this->expectExceptionMessage('Composite root primary keys');
        (new SqliteCascadeAnalyzer($this->pdo))->preview('links', 1);
    }

    public function test_three_column_keys_preserve_text_boundaries_when_traversing_descendants(): void
    {
        $this->pdo->exec('CREATE TABLE roots (id INTEGER PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE links (a TEXT NOT NULL, b TEXT NOT NULL, n INTEGER NOT NULL,
            root_id INTEGER REFERENCES roots(id) ON DELETE CASCADE, code TEXT UNIQUE,
            PRIMARY KEY(a,b,n)) WITHOUT ROWID');
        $this->pdo->exec('CREATE TABLE leaves (id INTEGER PRIMARY KEY, code TEXT REFERENCES links(code) ON DELETE CASCADE)');
        $this->pdo->exec('INSERT INTO roots VALUES (1),(2)');
        $insert = $this->pdo->prepare('INSERT INTO links VALUES (?,?,?,?,?)');
        $insert->execute(["a\0b", 'c', 1, 1, 'first']);
        $insert->execute(['a', "b\0c", 1, 1, 'second']);
        $insert->execute(['a', "b\0c", 2, 2, 'other']);
        $this->pdo->exec("INSERT INTO leaves VALUES (1,'first'),(2,'second'),(3,'other')");
        $before = $this->rowCounts(['roots', 'links', 'leaves']);
        $report = (new SqliteCascadeAnalyzer($this->pdo))->preview('roots', 1);
        self::assertSame(5, $report->totalAffectedRows());
        $this->pdo->exec('DELETE FROM roots WHERE id=1');
        $after = $this->rowCounts(array_keys($before));
        foreach ($before as $table => $count) {
            self::assertSame($count - $after[$table], $report->rowsFor($table));
        }
    }

    public function test_storage_checks_cover_every_composite_key_column(): void
    {
        $this->pdo->exec('CREATE TABLE roots (id INTEGER PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE links (a TEXT NOT NULL, b INTEGER NOT NULL,
            root_id INTEGER REFERENCES roots(id) ON DELETE CASCADE, PRIMARY KEY(a,b))');
        $this->pdo->exec('INSERT INTO roots VALUES (1)');
        $this->pdo->exec("INSERT INTO links VALUES ('valid',1.5,1)");
        $this->expectException(UnsupportedSchema::class);
        $this->expectExceptionMessage('outside its declared integer/text storage type');
        (new SqliteCascadeAnalyzer($this->pdo))->preview('roots', 1);
    }

    public function test_nullable_composite_child_columns_are_rejected(): void
    {
        $this->pdo->exec('CREATE TABLE roots (id INTEGER PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE links (a TEXT, b INTEGER NOT NULL, root_id INTEGER REFERENCES roots(id) ON DELETE CASCADE, PRIMARY KEY(a,b))');
        $this->expectException(UnsupportedSchema::class);
        (new SqliteCascadeAnalyzer($this->pdo))->preview('roots', 1);
    }

    public function test_composite_foreign_keys_still_fail_explicitly(): void
    {
        $this->pdo->exec('CREATE TABLE roots (id INTEGER PRIMARY KEY, a INTEGER, b INTEGER, UNIQUE(a,b))');
        $this->pdo->exec('CREATE TABLE links (a INTEGER NOT NULL, b INTEGER NOT NULL, PRIMARY KEY(a,b), FOREIGN KEY(a,b) REFERENCES roots(a,b) ON DELETE CASCADE) WITHOUT ROWID');
        $this->expectException(UnsupportedSchema::class);
        $this->expectExceptionMessage('Composite SQLite foreign key');
        (new SqliteCascadeAnalyzer($this->pdo))->preview('roots', 1);
    }
}
