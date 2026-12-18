<?php

declare(strict_types=1);

namespace CascadePreview\Analysis;

use CascadePreview\Exceptions\UnsupportedDatabase;
use CascadePreview\MySqlCascadeAnalyzer;
use CascadePreview\PostgreSqlCascadeAnalyzer;
use CascadePreview\SqliteCascadeAnalyzer;
use PDO;

/** @internal Selects the engine implementation without retaining connections. */
final class AnalyzerFactory
{
    public static function supports(string $driver): bool
    {
        return in_array($driver, ['mysql', 'mariadb', 'pgsql', 'sqlite'], true);
    }

    public static function make(PDO $pdo, string $name, AnalysisLimits $limits): MySqlCascadeAnalyzer|PostgreSqlCascadeAnalyzer|SqliteCascadeAnalyzer
    {
        return match ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) {
            'mysql' => new MySqlCascadeAnalyzer($pdo, $name, $limits),
            'sqlite' => new SqliteCascadeAnalyzer($pdo, $name, $limits),
            'pgsql' => new PostgreSqlCascadeAnalyzer($pdo, $name, $limits),
            default => throw new UnsupportedDatabase('Cascade previews require MySQL, MariaDB, PostgreSQL, or SQLite.'),
        };
    }
}
