<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Unit;

use CascadePreview\Reports\TableImpact;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TableImpactTest extends TestCase
{
    #[DataProvider('invalidImpacts')]
    public function test_it_rejects_invalid_table_impacts(string $table, int $rows): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TableImpact($table, $rows);
    }

    public static function invalidImpacts(): iterable
    {
        yield 'negative count' => ['orders', -1];
        yield 'empty table' => ['', 1];
        yield 'blank table' => [' ', 1];
    }

    public function test_zero_rows_is_a_valid_table_impact(): void
    {
        $impact = new TableImpact('orders', 0);

        self::assertSame(['table' => 'orders', 'rows' => 0], $impact->toArray());
        self::assertSame('{"table":"orders","rows":0}', json_encode($impact, JSON_THROW_ON_ERROR));
    }
}
