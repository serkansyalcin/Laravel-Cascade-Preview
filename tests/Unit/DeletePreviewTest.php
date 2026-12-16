<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Unit;

use CascadePreview\Reports\DeleteBlocker;
use CascadePreview\Reports\DeletePreview;
use CascadePreview\Reports\TableImpact;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeletePreviewTest extends TestCase
{
    public function test_blocker_details_serialize_without_changing_cascade_totals(): void
    {
        $blocker = new DeleteBlocker('holds_fk', 'holds', 'users', 'RESTRICT', 4);
        $report = new DeletePreview('mysql', 'users', 15, [new TableImpact('users', 1)], [$blocker]);
        self::assertTrue($report->hasBlockers());
        self::assertSame(1, $report->totalAffectedRows());
        self::assertSame(0, $report->totalRelatedRows());
        $data = json_decode(json_encode($report, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['constraint' => 'holds_fk', 'table' => 'holds', 'referenced_table' => 'users', 'rule' => 'RESTRICT', 'rows' => 4], $data['blockers'][0]);
    }

    public function test_invalid_blocker_lists_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new DeletePreview('mysql', 'users', 15, [new TableImpact('users', 1)], [new \stdClass]);
    }

    public function test_it_distinguishes_related_rows_from_the_total_including_the_root(): void
    {
        $preview = new DeletePreview('mysql', 'users', 15, [
            new TableImpact('users', 1),
            new TableImpact('orders', 142),
            new TableImpact('order_items', 583),
            new TableImpact('invoices', 142),
            new TableImpact('comments', 38),
            new TableImpact('addresses', 4),
        ]);

        self::assertSame(910, $preview->totalAffectedRows());
        self::assertSame(909, $preview->totalRelatedRows());
        self::assertSame(583, $preview->rowsFor('order_items'));
        self::assertSame(0, $preview->rowsFor('unaffected_table'));
    }

    public function test_it_counts_cascading_rows_in_the_root_table_as_related_rows(): void
    {
        $preview = new DeletePreview('mysql', 'categories', 'root-category', [
            new TableImpact('categories', 3),
            new TableImpact('products', 5),
        ]);

        self::assertSame(8, $preview->totalAffectedRows());
        self::assertSame(7, $preview->totalRelatedRows());
    }

    public function test_a_record_without_dependents_has_no_related_rows(): void
    {
        $preview = new DeletePreview('mysql', 'users', 15, [new TableImpact('users', 1)]);

        self::assertSame(1, $preview->totalAffectedRows());
        self::assertSame(0, $preview->totalRelatedRows());
    }

    public function test_json_preserves_string_keys_and_exposes_the_report_shape(): void
    {
        $preview = new DeletePreview('tenant', 'users', '0015', [
            new TableImpact('users', 1),
            new TableImpact('orders', 2),
        ]);

        $expected = [
            'connection' => 'tenant',
            'root' => ['table' => 'users', 'key' => '0015'],
            'tables' => [
                ['table' => 'users', 'rows' => 1],
                ['table' => 'orders', 'rows' => 2],
            ],
            'total_affected_rows' => 3,
            'total_related_rows' => 2,
            'has_blockers' => false,
            'blockers' => [],
        ];

        self::assertSame($expected, $preview->toArray());
        self::assertSame($expected, json_decode(json_encode($preview, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR));
    }

    #[DataProvider('invalidTables')]
    public function test_it_rejects_ambiguous_or_invalid_counts(array $tables, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new DeletePreview('mysql', 'users', 15, $tables);
    }

    public static function invalidTables(): iterable
    {
        yield 'missing root' => [[new TableImpact('orders', 2)], 'The root table must include the selected record.'];
        yield 'empty root' => [[new TableImpact('users', 0)], 'The root table must include the selected record.'];
        yield 'empty report' => [[], 'The root table must include the selected record.'];
        yield 'duplicate table' => [[new TableImpact('users', 1), new TableImpact('users', 2)], 'Each table must appear only once'];
        yield 'associative input' => [['users' => new TableImpact('users', 1)], 'Table impacts must be a list.'];
        yield 'invalid value' => [[new TableImpact('users', 1), 2], 'Each table impact must be a TableImpact instance.'];
        yield 'overflow' => [[new TableImpact('users', 1), new TableImpact('orders', PHP_INT_MAX)], 'The total affected row count exceeds the integer limit.'];
    }

    #[DataProvider('emptyMetadata')]
    public function test_it_requires_connection_and_root_table_names(string $connection, string $table): void
    {
        $this->expectException(InvalidArgumentException::class);

        new DeletePreview($connection, $table, 15, [new TableImpact('users', 1)]);
    }

    public static function emptyMetadata(): iterable
    {
        yield 'empty connection' => ['', 'users'];
        yield 'blank connection' => [' ', 'users'];
        yield 'empty table' => ['mysql', ''];
        yield 'blank table' => ['mysql', ' '];
    }
}
