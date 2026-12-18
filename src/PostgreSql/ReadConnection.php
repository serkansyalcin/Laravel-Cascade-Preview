<?php

declare(strict_types=1);

namespace CascadePreview\PostgreSql;

use CascadePreview\Analysis\AnalysisLimits;
use CascadePreview\Analysis\ReadConnection as ReadConnectionContract;
use CascadePreview\Exceptions\AnalysisLimitExceeded;
use CascadePreview\Exceptions\PreviewException;
use CascadePreview\Exceptions\UnsupportedDatabase;
use CascadePreview\Exceptions\UnsupportedSchema;
use PDO;
use PDOException;

/** @internal Resolves a visible root once and qualifies every subsequent read. */
final class ReadConnection implements ReadConnectionContract
{
    public readonly string $schema;

    private int $queries = 0;

    public function __construct(
        private readonly PDO $pdo,
        private readonly AnalysisLimits $limits,
        string $rootTable,
    ) {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql') {
            throw new UnsupportedDatabase('Cascade previews require a PostgreSQL PDO connection.');
        }

        [$version, $role] = $this->select("SELECT pg_catalog.current_setting('server_version_num'), pg_catalog.current_setting('session_replication_role')")[0];

        if ((int) $version < 150000) {
            throw new UnsupportedDatabase('Cascade previews require PostgreSQL 15 or newer.');
        }

        if (! in_array($role, ['origin', 'local'], true)) {
            throw new UnsupportedDatabase('PostgreSQL foreign key triggers must be enabled; session_replication_role=replica is not supported.');
        }

        $tables = $this->select(
            'SELECT n.nspname FROM pg_catalog.pg_class c
             JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
             WHERE c.relname = ? AND pg_catalog.pg_table_is_visible(c.oid)',
            [$rootTable],
        );

        if (count($tables) !== 1) {
            throw new UnsupportedSchema("Table [{$rootTable}] must be visible in the PostgreSQL search_path, using its exact physical name.");
        }

        $this->schema = $tables[0][0];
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
        return self::quote($this->schema).'.'.self::quote($name);
    }

    public static function quote(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
}
