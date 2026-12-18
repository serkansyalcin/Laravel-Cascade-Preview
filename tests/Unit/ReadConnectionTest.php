<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Unit;

use CascadePreview\Analysis\AnalysisLimits;
use CascadePreview\Exceptions\PreviewException;
use CascadePreview\Exceptions\UnsupportedDatabase;
use CascadePreview\MySql\ReadConnection;
use CascadePreview\MySql\SchemaInspector;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReadConnectionTest extends TestCase
{
    #[DataProvider('supportedVersions')]
    public function test_supported_server_versions_select_the_database(string $version): void
    {
        $connection = new ReadConnection($this->pdo([[['app', $version, 1]]]), new AnalysisLimits);

        self::assertSame('app', $connection->schema);
    }

    public static function supportedVersions(): iterable
    {
        yield 'MySQL minimum' => ['8.0.0'];
        yield 'MySQL LTS' => ['8.4.8'];
        yield 'MariaDB minimum' => ['10.11.0-MariaDB'];
        yield 'MariaDB distribution suffix' => ['11.4.5-MariaDB-ubu2404'];
        yield 'MariaDB compatibility prefix' => ['5.5.5-10.11.6-MariaDB'];
        yield 'MariaDB table-scoped constraint names' => ['12.1.2-MariaDB'];
    }

    #[DataProvider('unsupportedVersions')]
    public function test_unsupported_server_versions_fail_explicitly(string $version): void
    {
        $this->expectException(UnsupportedDatabase::class);

        new ReadConnection($this->pdo([[['app', $version, 1]]]), new AnalysisLimits);
    }

    public static function unsupportedVersions(): iterable
    {
        yield 'old MySQL' => ['5.7.44'];
        yield 'old MariaDB' => ['10.10.9-MariaDB'];
        yield 'old MariaDB with compatibility prefix' => ['5.5.5-10.6.22-MariaDB'];
        yield 'unrecognized MariaDB version' => ['unknown-MariaDB'];
    }

    #[DataProvider('invalidSessions')]
    public function test_mariadb_still_requires_a_database_and_foreign_key_checks(?string $schema, int $checks): void
    {
        $this->expectException(UnsupportedDatabase::class);

        new ReadConnection($this->pdo([[[$schema, '11.4.5-MariaDB', $checks]]]), new AnalysisLimits);
    }

    public static function invalidSessions(): iterable
    {
        yield 'no database' => [null, 1];
        yield 'foreign keys disabled' => ['app', 0];
    }

    public function test_identically_named_constraints_on_different_tables_remain_separate(): void
    {
        $pdo = $this->pdo([
            [['app', '12.1.2-MariaDB', 1]],
            [['users', 'InnoDB']],
            [['PRIMARY', 'id', 'bigint', null]],
            [
                ['app', 'user_fk', 'orders', 'user_id', 'id', 'CASCADE'],
                ['app', 'user_fk', 'holds', 'user_id', 'id', 'RESTRICT'],
            ],
        ]);

        $definition = (new SchemaInspector(new ReadConnection($pdo, new AnalysisLimits)))->inspect('users');

        self::assertCount(1, $definition->children);
        self::assertCount(1, $definition->blockers);
        self::assertSame('orders', $definition->children[0]->childTable);
        self::assertSame('holds', $definition->blockers[0]->childTable);
    }

    public function test_invisible_delete_rules_fail_instead_of_omitting_foreign_keys(): void
    {
        $pdo = $this->pdo([
            [['app', '11.4.14-MariaDB', 1]],
            [['users', 'InnoDB']],
            [['PRIMARY', 'id', 'bigint', null]],
            [['app', 'user_fk', 'orders', 'user_id', 'id', null]],
        ]);
        $this->expectException(PreviewException::class);
        $this->expectExceptionMessage('REFERENCES privileges');

        (new SchemaInspector(new ReadConnection($pdo, new AnalysisLimits)))->inspect('users');
    }

    private function pdo(array $results): PDO
    {
        $statements = [];

        foreach ($results as $rows) {
            $statement = $this->createStub(PDOStatement::class);
            $statement->method('execute')->willReturn(true);
            $statement->method('fetchAll')->willReturn($rows);
            $statement->method('errorCode')->willReturn('00000');
            $statements[] = $statement;
        }

        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->with(PDO::ATTR_DRIVER_NAME)->willReturn('mysql');
        $pdo->expects(self::exactly(count($statements)))->method('prepare')->willReturnOnConsecutiveCalls(...$statements);

        return $pdo;
    }
}
