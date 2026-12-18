<?php

declare(strict_types=1);

namespace CascadePreview\Tests\PostgreSql;

use CascadePreview\Tests\Support\InteractsWithPostgreSql;
use PHPUnit\Framework\TestCase;

abstract class PostgreSqlTestCase extends TestCase
{
    use InteractsWithPostgreSql;

    protected function setUp(): void
    {
        parent::setUp();
        $this->initializePostgreSql();
    }

    protected function tearDown(): void
    {
        try {
            $this->cleanupPostgreSql();
        } finally {
            parent::tearDown();
        }
    }
}
