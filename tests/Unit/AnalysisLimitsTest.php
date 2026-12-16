<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Unit;

use CascadePreview\Analysis\AnalysisLimits;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AnalysisLimitsTest extends TestCase
{
    #[DataProvider('invalidLimits')]
    public function test_limits_reject_unbounded_or_invalid_analysis_settings(array $settings): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AnalysisLimits(...$settings);
    }

    public static function invalidLimits(): iterable
    {
        yield 'no rows' => [['maxRows' => 0]];
        yield 'negative rows' => [['maxRows' => -1]];
        yield 'overflowing SQL limit' => [['maxRows' => PHP_INT_MAX]];
        yield 'no queries' => [['maxQueries' => 0]];
        yield 'negative depth' => [['maxDepth' => -1]];
        yield 'exceeds MySQL depth' => [['maxDepth' => 16]];
        yield 'empty batches' => [['batchSize' => 0]];
        yield 'oversized batches' => [['batchSize' => 1001]];
    }
}
