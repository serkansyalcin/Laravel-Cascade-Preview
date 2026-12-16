<?php

declare(strict_types=1);

namespace CascadePreview\Tests\MySql;

use CascadePreview\Tests\Support\InteractsWithMySql;
use PHPUnit\Framework\TestCase;

abstract class MySqlTestCase extends TestCase
{
    use InteractsWithMySql;

    protected function setUp(): void
    {
        parent::setUp();
        $this->initializeMySql();
    }

    protected function tearDown(): void
    {
        try {
            $this->cleanupMySql();
        } finally {
            parent::tearDown();
        }
    }
}
