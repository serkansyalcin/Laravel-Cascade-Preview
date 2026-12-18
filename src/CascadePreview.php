<?php

declare(strict_types=1);

namespace CascadePreview;

use CascadePreview\Analysis\AnalysisLimits;
use CascadePreview\Analysis\AnalyzerFactory;
use CascadePreview\Exceptions\InvalidModel;
use CascadePreview\Exceptions\SoftDeleteNotSupported;
use CascadePreview\Exceptions\UnsupportedDatabase;
use CascadePreview\Exceptions\UnsupportedSchema;
use CascadePreview\Reports\DeletePreview;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

final readonly class CascadePreview
{
    public function __construct(private Repository $config) {}

    public function previewDelete(Model $model): DeletePreview
    {
        if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
            throw new SoftDeleteNotSupported('A soft delete does not trigger database cascades. Use previewForceDelete() to preview a physical deletion.');
        }

        return $this->previewPhysicalDelete($model);
    }

    public function previewForceDelete(Model $model): DeletePreview
    {
        return $this->previewPhysicalDelete($model);
    }

    private function previewPhysicalDelete(Model $model): DeletePreview
    {
        if (! $model->exists) {
            throw new InvalidModel('Only persisted model instances can be previewed.');
        }

        $keyName = $model->getKeyName();

        if (! is_string($keyName) || $keyName === '') {
            throw new InvalidModel('The model must define a single primary key column.');
        }

        // Eloquent deletes by the original persisted key when the key has unsaved changes.
        $key = $model->getRawOriginal($keyName) ?? $model->getKey();

        if (! is_int($key) && ! is_string($key)) {
            throw new InvalidModel('The persisted model key must be an integer or string.');
        }

        $table = $model->getTable();

        if (str_contains($table, '.')) {
            throw new UnsupportedSchema('Schema-qualified model tables are not supported. Select the database through the model connection.');
        }

        $connection = $model->getConnection();

        if (! AnalyzerFactory::supports($connection->getDriverName())) {
            throw new UnsupportedDatabase('Cascade previews require a Laravel MySQL, MariaDB, PostgreSQL, or SQLite connection.');
        }

        $limits = new AnalysisLimits(
            maxRows: $this->integerOption('max_rows', 10000),
            maxQueries: $this->integerOption('max_queries', 1000),
            maxDepth: $this->integerOption('max_depth', 15),
            batchSize: $this->integerOption('batch_size', 500),
        );

        // Resolve the write PDO for each call; do not retain tenant connections in this singleton.
        $analyzer = AnalyzerFactory::make(
            pdo: $connection->getPdo(),
            name: $connection->getName() ?? $model->getConnectionName() ?? $connection->getDriverName(),
            limits: $limits,
        );

        return $analyzer->preview($connection->getTablePrefix().$table, $key, keyColumn: $keyName);
    }

    private function integerOption(string $name, int $default): int
    {
        $value = $this->config->get('cascade-preview.'.$name, $default);

        if (! is_int($value)) {
            throw new InvalidArgumentException("The cascade-preview.{$name} option must be an integer.");
        }

        return $value;
    }
}
