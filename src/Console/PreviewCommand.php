<?php

declare(strict_types=1);

namespace CascadePreview\Console;

use CascadePreview\Analysis\AnalyzerFactory;
use CascadePreview\CascadePreview;
use CascadePreview\Exceptions\PreviewException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;
use JsonException;
use PDOException;
use ReflectionClass;

final class PreviewCommand extends Command
{
    protected $signature = 'cascade:preview
        {model : Fully qualified Eloquent model class}
        {id : Primary key of the record}
        {--connection= : Override the model connection}
        {--force : Preview physical deletion, including soft-deleted roots}
        {--format=text : Output format: text or json}';

    protected $description = 'Preview database cascade deletions without deleting any records';

    public function handle(CascadePreview $previewer): int
    {
        $format = $this->option('format');

        if (! in_array($format, ['text', 'json'], true)) {
            $this->error('The format must be text or json.');

            return self::INVALID;
        }

        try {
            $class = $this->argument('model');

            if (! is_string($class) || ! is_subclass_of($class, Model::class) || ! (new ReflectionClass($class))->isInstantiable()) {
                throw new InvalidArgumentException('Specify a concrete, fully qualified Eloquent model class.');
            }

            $model = new $class;

            if (! is_string($model->getKeyName()) || $model->getKeyName() === '') {
                throw new InvalidArgumentException('The model must define a single primary key column.');
            }

            if ($this->option('connection') !== null) {
                if ($this->option('connection') === '') {
                    throw new InvalidArgumentException('The connection name must not be empty.');
                }

                $model->setConnection($this->option('connection'));
            }

            if (! AnalyzerFactory::supports($model->getConnection()->getDriverName())) {
                throw new InvalidArgumentException('Cascade previews require a Laravel MySQL, MariaDB, PostgreSQL, or SQLite connection.');
            }

            $query = $model->newQuery()->useWritePdo();

            if ($this->option('force') && in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
                $query->withTrashed();
            }

            $record = $query->find($this->argument('id'));

            if ($record === null) {
                throw new InvalidArgumentException('No record matching the supplied key is visible to this model query.');
            }

            $preview = $this->option('force') ? $previewer->previewForceDelete($record) : $previewer->previewDelete($record);

            if ($format === 'json') {
                $this->line(json_encode($preview, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
            } else {
                $this->line('Cascade preview');
                $this->table(['Connection', 'Table', 'Key'], [[$preview->connection, $preview->rootTable, (string) $preview->rootKey]]);
                $this->table(['Table', 'Affected rows'], array_map(static fn ($impact): array => [$impact->table, $impact->rows], $preview->tables));
                if ($preview->hasBlockers()) {
                    $this->table(['Blocker table', 'Constraint', 'Rule', 'References'], array_map(static fn ($blocker): array => [$blocker->table, $blocker->constraint, $blocker->rule, $blocker->rows], $preview->blockers));
                }
                $this->line('Related rows: '.$preview->totalRelatedRows());
                $this->line('Total affected rows: '.$preview->totalAffectedRows());
                $this->line('Read-only preview. Counts may change; other constraints can still prevent deletion.');
            }

            return $preview->hasBlockers() ? 3 : self::SUCCESS;
        } catch (PDOException) {
            return $this->failureOutput($format, 'DatabaseError', 'A database read failed. Check the connection and permissions.');
        } catch (JsonException) {
            return $this->failureOutput($format, 'EncodingError', 'The report cannot be encoded as JSON. Binary keys require application encoding.');
        } catch (PreviewException|InvalidArgumentException $exception) {
            return $this->failureOutput($format, class_basename($exception), $exception->getMessage());
        }
    }

    private function failureOutput(string $format, string $type, string $message): int
    {
        if ($format === 'json') {
            $this->line(json_encode(['error' => ['type' => $type, 'message' => $message]], JSON_INVALID_UTF8_SUBSTITUTE));
        } else {
            $this->error($message);
        }

        return self::FAILURE;
    }
}
