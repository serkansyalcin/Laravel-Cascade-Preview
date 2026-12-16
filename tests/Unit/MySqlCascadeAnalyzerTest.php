<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Unit;

use CascadePreview\Exceptions\UnsupportedDatabase;
use CascadePreview\MySqlCascadeAnalyzer;
use PDO;
use PHPUnit\Framework\TestCase;

final class MySqlCascadeAnalyzerTest extends TestCase
{
    public function test_it_rejects_a_non_mysql_connection(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('pdo_sqlite is required for the unsupported-driver test.');
        }

        $this->expectException(UnsupportedDatabase::class);
        $this->expectExceptionMessage('MySQL PDO connection');

        (new MySqlCascadeAnalyzer(new PDO('sqlite::memory:')))->preview('users', 15);
    }
}
