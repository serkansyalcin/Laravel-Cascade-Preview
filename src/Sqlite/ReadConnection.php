<?php

declare(strict_types=1);

namespace CascadePreview\Sqlite;

use CascadePreview\Analysis\AnalysisLimits;
use CascadePreview\Analysis\ReadConnection as ReadConnectionContract;
use CascadePreview\Exceptions\AnalysisLimitExceeded;
use CascadePreview\Exceptions\PreviewException;
use CascadePreview\Exceptions\UnsupportedDatabase;
use CascadePreview\Exceptions\UnsupportedSchema;
use PDO;
use PDOException;

/** @internal Reads main without changing foreign-key or transaction settings. */
final class ReadConnection implements ReadConnectionContract
{
    private int $queries = 0;

    public function __construct(private readonly PDO $pdo, private readonly AnalysisLimits $limits)
    {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            throw new UnsupportedDatabase('Cascade previews require a SQLite PDO connection.');
        }
        if (version_compare($this->select('SELECT sqlite_version()')[0][0], '3.37.0', '<')) {
            throw new UnsupportedDatabase('Cascade previews require SQLite 3.37 or newer.');
        }
        if ((int) ($this->select('PRAGMA foreign_keys')[0][0] ?? 0) !== 1) {
            throw new UnsupportedDatabase('Enable SQLite foreign_keys before requesting a cascade preview.');
        }
        foreach ($this->select('PRAGMA database_list') as $database) {
            if (! in_array($database[1], ['main', 'temp'], true)) {
                throw new UnsupportedSchema('Attached SQLite databases are not supported.');
            }
        }
        if ($this->select("SELECT 1 FROM temp.sqlite_schema WHERE type IN ('table', 'view') LIMIT 1") !== []) {
            throw new UnsupportedSchema('SQLite temporary tables and views are not supported.');
        }
    }

    /**
     * Numeric fetches avoid depending on the caller's PDO column-case setting.
     *
     * @param  list<int|string>  $bindings
     * @return list<list<mixed>>
     */
    public function select(string $sql, array $bindings = []): array
    {
        if (++$this->queries > $this->limits->maxQueries) {
            throw new AnalysisLimitExceeded('The preview exceeded its query limit. No complete report was produced.');
        }

        try {
            $statement = $this->pdo->prepare($sql);

            if ($statement === false || ! $statement->execute($bindings)) {
                throw new PreviewException('A preview read query failed. No complete report was produced.');
            }

            try {
                $rows = $statement->fetchAll(PDO::FETCH_NUM);

                if ($statement->errorCode() !== '00000') {
                    throw new PreviewException('Fetching preview rows failed. No complete report was produced.');
                }

                return $rows;
            } finally {
                $statement->closeCursor();
            }
        } catch (PDOException $exception) {
            throw new PreviewException('A preview read query failed. No complete report was produced.', previous: $exception);
        }
    }

    public function table(string $name): string
    {
        return '"main".'.self::quote($name);
    }

    public static function quote(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
}
