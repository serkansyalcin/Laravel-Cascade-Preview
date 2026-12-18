<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Unit;

use CascadePreview\Analysis\AnalysisLimits;
use CascadePreview\Exceptions\UnsupportedDatabase;
use CascadePreview\PostgreSql\ReadConnection;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PostgreSqlReadConnectionTest extends TestCase
{
    #[DataProvider('unsupportedSessions')]
    public function test_old_servers_and_replica_sessions_fail_before_schema_resolution(string $version, string $role): void
    {
        $this->expectException(UnsupportedDatabase::class);
        new ReadConnection($this->pdo([[[$version, $role]]]), new AnalysisLimits, 'users');
    }

    public static function unsupportedSessions(): iterable
    {
        yield 'old server' => ['140000', 'origin'];
        yield 'disabled triggers' => ['180000', 'replica'];
    }

    public function test_visible_schema_and_identifiers_are_quoted_independently(): void
    {
        $connection = new ReadConnection($this->pdo([[['150000', 'origin']], [['tenant"schema']]]), new AnalysisLimits, 'app_users');
        self::assertSame('"tenant""schema"."app_use""rs"', $connection->table('app_use"rs'));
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
        $pdo->method('getAttribute')->with(PDO::ATTR_DRIVER_NAME)->willReturn('pgsql');
        $pdo->expects(self::exactly(count($statements)))->method('prepare')->willReturnOnConsecutiveCalls(...$statements);

        return $pdo;
    }
}
