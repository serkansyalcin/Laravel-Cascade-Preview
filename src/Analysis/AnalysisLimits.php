<?php

declare(strict_types=1);

namespace CascadePreview\Analysis;

use InvalidArgumentException;

final readonly class AnalysisLimits
{
    public function __construct(
        public int $maxRows = 10000,
        public int $maxQueries = 1000,
        public int $maxDepth = 15,
        public int $batchSize = 500,
    ) {
        if ($maxRows < 1 || $maxRows === PHP_INT_MAX || $maxQueries < 1) {
            throw new InvalidArgumentException('Row and query limits must be positive; the row limit must be below PHP_INT_MAX.');
        }

        if ($maxDepth < 0 || $maxDepth > 15) {
            throw new InvalidArgumentException('The cascade depth limit must be between 0 and 15.');
        }

        if ($batchSize < 1 || $batchSize > 1000) {
            throw new InvalidArgumentException('The batch size must be between 1 and 1000.');
        }
    }
}
