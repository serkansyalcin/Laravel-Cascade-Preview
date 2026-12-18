<?php

declare(strict_types=1);

namespace CascadePreview;

use CascadePreview\Analysis\AnalysisLimits;
use CascadePreview\Analysis\CascadeAnalyzer;
use CascadePreview\MySql\ReadConnection;
use CascadePreview\MySql\SchemaInspector;
use CascadePreview\Reports\DeletePreview;
use InvalidArgumentException;
use PDO;

final readonly class MySqlCascadeAnalyzer
{
    public function __construct(
        private PDO $pdo,
        private string $connectionName = 'mysql',
        private AnalysisLimits $limits = new AnalysisLimits,
    ) {
        if (trim($connectionName) === '') {
            throw new InvalidArgumentException('The connection name must not be empty.');
        }
    }

    public function preview(string $table, int|string $key, ?string $keyColumn = null): DeletePreview
    {
        if (trim($table) === '' || str_contains($table, "\0")) {
            throw new InvalidArgumentException('The table name must not be empty or contain null bytes.');
        }

        $connection = new ReadConnection($this->pdo, $this->limits);

        return (new CascadeAnalyzer($connection, new SchemaInspector($connection), $this->connectionName, $this->limits))
            ->preview($table, $key, $keyColumn);
    }
}
