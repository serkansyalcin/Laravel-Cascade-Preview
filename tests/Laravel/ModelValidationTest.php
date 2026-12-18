<?php

declare(strict_types=1);

namespace CascadePreview\Tests\Laravel;

use CascadePreview\CascadePreview;
use CascadePreview\Exceptions\InvalidModel;
use CascadePreview\Exceptions\SoftDeleteNotSupported;
use CascadePreview\Exceptions\UnsupportedDatabase;
use CascadePreview\Exceptions\UnsupportedSchema;
use CascadePreview\Tests\Support\LaravelTestCase;
use CascadePreview\Tests\Support\Models\SoftDeletingUser;
use CascadePreview\Tests\Support\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

final class ModelValidationTest extends LaravelTestCase
{
    public function test_an_unsaved_model_cannot_produce_a_delete_preview(): void
    {
        $this->expectException(InvalidModel::class);

        (new User(['id' => 15]))->previewDelete();
    }

    public function test_a_model_without_a_key_cannot_produce_a_preview(): void
    {
        $model = (new User)->newFromBuilder([]);
        $this->expectException(InvalidModel::class);

        $model->previewDelete();
    }

    public function test_a_model_without_a_valid_key_column_cannot_produce_a_preview(): void
    {
        $model = (new User)->newFromBuilder(['id' => 15]);
        $model->setKeyName(null);
        $this->expectException(InvalidModel::class);

        $model->previewDelete();
    }

    public function test_soft_deletion_is_explicitly_distinguished_from_a_physical_delete(): void
    {
        $model = (new SoftDeletingUser)->newFromBuilder(['id' => 15]);
        $this->expectException(SoftDeleteNotSupported::class);
        $this->expectExceptionMessage('previewForceDelete()');

        $model->previewDelete();
    }

    public function test_the_service_checks_soft_deletes_without_requiring_the_model_trait(): void
    {
        $model = new class extends Model
        {
            use SoftDeletes;
        };
        $this->expectException(SoftDeleteNotSupported::class);

        $this->app->make(CascadePreview::class)->previewDelete($model);
    }

    public function test_force_delete_previews_still_require_a_supported_connection(): void
    {
        $model = (new SoftDeletingUser)->newFromBuilder(['id' => 15]);
        $model->getConnection()->getPdo()->exec('PRAGMA foreign_keys = OFF');
        $this->expectException(UnsupportedDatabase::class);
        $this->expectExceptionMessage('foreign_keys');

        $model->previewForceDelete();
    }

    public function test_schema_qualified_tables_fail_explicitly(): void
    {
        $model = (new User)->newFromBuilder(['id' => 15]);
        $model->setTable('another_database.users');
        $this->expectException(UnsupportedSchema::class);

        $model->previewDelete();
    }
}
