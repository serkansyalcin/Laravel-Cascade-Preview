<?php

declare(strict_types=1);

namespace CascadePreview\MySql;

use CascadePreview\Analysis\AnalysisLimits;
use CascadePreview\Exceptions\AnalysisLimitExceeded;
use CascadePreview\Exceptions\PreviewException;
use CascadePreview\Exceptions\UnsupportedDatabase;
use PDO;
use PDOException;

/** @internal A fresh query budget and schema context are created for each preview. */
final class ReadConnection
{
    public readonly string $schema;

    private int $queries = 0;

    public function __construct(
        private readonly PDO $pdo,
        private readonly AnalysisLimits $limits,
    ) {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new UnsupportedDatabase('Cascade previews require a MySQL PDO connection.');
        }

        [$schema, $version, $checks] = $this->select('SELECT DATABASE(), VERSION(), @@SESSION.foreign_key_checks')[0];

        if (stripos($version, 'mariadb') !== false || version_compare($version, '8.0.0', '<')) {
            throw new UnsupportedDatabase('Cascade previews require MySQL 8.0 or newer; MariaDB is not supported.');
        }

        if (! is_string($schema) || $schema === '') {
            throw new UnsupportedDatabase('Select a database on the MySQL connection before requesting a preview.');
        }

        if ((int) $checks !== 1) {
            throw new UnsupportedDatabase('Enable foreign_key_checks before requesting a cascade preview.');
        }

        $this->schema = $schema;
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
        return '`'.str_replace('`', '``', $identifier).'`';
    }
}
