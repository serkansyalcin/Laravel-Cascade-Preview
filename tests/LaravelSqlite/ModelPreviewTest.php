<?php

declare(strict_types=1);

namespace CascadePreview\Tests\LaravelSqlite;

use CascadePreview\CascadePreview;
use CascadePreview\Exceptions\AnalysisLimitExceeded;
use CascadePreview\Exceptions\RecordNotFound;
use CascadePreview\Exceptions\UnsupportedSchema;
use CascadePreview\Facades\CascadePreview as PreviewFacade;
use CascadePreview\Tests\Support\LaravelSqliteTestCase;
use CascadePreview\Tests\Support\Models\Account;
use CascadePreview\Tests\Support\Models\DecoratedKeyUser;
use CascadePreview\Tests\Support\Models\ScopedOrder;
use CascadePreview\Tests\Support\Models\SoftDeletingUser;
use CascadePreview\Tests\Support\Models\User;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

final class ModelPreviewTest extends LaravelSqliteTestCase
{
    public function test_the_model_trait_facade_and_service_produce_the_same_report_without_events_or_writes(): void
    {
        $this->createBasicCascade();
        $model = User::findOrFail(15);
        $attributes = $model->getAttributes();
        $original = $model->getRawOriginal();
        $before = $this->rowCounts(['users', 'orders', 'items']);
        $events = [];
        $this->app['events']->listen('eloquent.*', static function (string $name) use (&$events): void {
            $events[] = $name;
        });

        $preview = $model->previewDelete();

        self::assertSame(6, $preview->totalAffectedRows());
        self::assertSame(5, $preview->totalRelatedRows());
        self::assertSame('preview', $preview->connection);
        self::assertSame($preview->toArray(), PreviewFacade::previewDelete($model)->toArray());
        self::assertSame($preview->toArray(), $this->app->make(CascadePreview::class)->previewDelete($model)->toArray());
        self::assertSame([], $events);
        self::assertSame($attributes, $model->getAttributes());
        self::assertSame($original, $model->getRawOriginal());
        self::assertTrue($model->exists);
        self::assertSame($before, $this->rowCounts(['users', 'orders', 'items']));
    }

    public function test_the_service_does_not_require_a_trait_on_the_model(): void
    {
        $this->createBasicCascade();
        $model = new class extends Model
        {
            protected $table = 'users';
        };
        $model = $model->findOrFail(15);

        self::assertSame(6, PreviewFacade::previewDelete($model)->totalAffectedRows());
    }

    public function test_unsaved_primary_key_changes_use_the_original_delete_target(): void
    {
        $this->createBasicCascade();
        $model = User::findOrFail(15);
        $model->id = 16;

        $preview = $model->previewDelete();

        self::assertSame(15, $preview->rootKey);
        self::assertSame(6, $preview->totalAffectedRows());
        self::assertSame(16, $model->id);
        self::assertTrue($model->isDirty('id'));

        // Verify that Eloquent itself deletes the original key in this scenario.
        $this->pdo->beginTransaction();
        $model->delete();
        self::assertNull(User::find(15));
        self::assertNotNull(User::find(16));
        $this->pdo->rollBack();
    }

    public function test_primary_key_accessors_do_not_replace_the_raw_persisted_key(): void
    {
        $this->createBasicCascade();
        $model = DecoratedKeyUser::findOrFail(15);
        self::assertSame('user-15', $model->getKey());

        $preview = $model->previewDelete();

        self::assertSame(15, $preview->rootKey);
        self::assertSame(6, $preview->totalAffectedRows());
    }

    public function test_non_standard_string_primary_key_columns_are_supported(): void
    {
        $this->pdo->exec('CREATE TABLE accounts (uuid VARCHAR(50) NOT NULL PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE subscriptions (id INT NOT NULL PRIMARY KEY, account_uuid VARCHAR(50), FOREIGN KEY (account_uuid) REFERENCES accounts(uuid) ON DELETE CASCADE)');
        $this->pdo->exec("INSERT INTO accounts VALUES ('0015')");
        $this->pdo->exec("INSERT INTO subscriptions VALUES (1, '0015'), (2, '0015')");

        $preview = Account::findOrFail('0015')->previewDelete();

        self::assertSame('0015', $preview->rootKey);
        self::assertSame(3, $preview->totalAffectedRows());
    }

    public function test_the_model_key_must_match_the_database_primary_key(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('ALTER TABLE users ADD code VARCHAR(50)');
        $this->pdo->exec('CREATE UNIQUE INDEX users_code ON users(code)');
        $this->pdo->exec("UPDATE users SET code = 'customer-15' WHERE id = 15");
        $model = User::findOrFail(15);
        $model->setKeyName('code');
        $this->expectException(UnsupportedSchema::class);
        $this->expectExceptionMessage('model key column');

        $model->previewDelete();
    }

    public function test_the_connection_prefix_is_applied_exactly_once(): void
    {
        $this->pdo->exec('CREATE TABLE app_users (id INT NOT NULL PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE app_orders (id INT NOT NULL PRIMARY KEY, user_id INT, FOREIGN KEY (user_id) REFERENCES app_users(id) ON DELETE CASCADE)');
        $this->pdo->exec('INSERT INTO app_users VALUES (15)');
        $this->pdo->exec('INSERT INTO app_orders VALUES (1, 15), (2, 15)');
        $this->connect('prefixed', $this->pdo, $this->schema, prefix: 'app_');

        $preview = User::on('prefixed')->findOrFail(15)->previewDelete();

        self::assertSame('app_users', $preview->rootTable);
        self::assertSame(2, $preview->rowsFor('app_orders'));
        self::assertSame('prefixed', $preview->connection);
    }

    public function test_the_singleton_resolves_each_models_current_connection(): void
    {
        $this->createBasicCascade();
        $otherSchema = $this->createSchema();
        $otherPdo = $this->pdoForSchema($otherSchema);
        $otherPdo->exec('CREATE TABLE users (id INT NOT NULL PRIMARY KEY)');
        $otherPdo->exec('INSERT INTO users VALUES (15)');
        $this->connect('tenant', $otherPdo, $otherSchema);
        $model = User::findOrFail(15);
        $service = $this->app->make(CascadePreview::class);
        self::assertSame(6, $service->previewDelete($model)->totalAffectedRows());

        $model->setConnection('tenant');
        $preview = $service->previewDelete($model);

        self::assertSame(1, $preview->totalAffectedRows());
        self::assertSame('tenant', $preview->connection);
        $model->setConnection('preview');
        self::assertSame(6, $service->previewDelete($model)->totalAffectedRows());
    }

    public function test_it_uses_the_write_pdo_instead_of_a_read_replica(): void
    {
        $this->createBasicCascade();
        $otherPdo = $this->pdoForSchema($this->createSchema());
        $otherPdo->exec('CREATE TABLE users (id INT NOT NULL PRIMARY KEY)');
        $otherPdo->exec('INSERT INTO users VALUES (15)');
        $model = User::findOrFail(15);
        $this->app['db']->connection('preview')->setReadPdo($otherPdo);

        self::assertSame(6, $model->previewDelete()->totalAffectedRows());
    }

    public function test_child_scopes_and_soft_deletes_do_not_hide_physical_cascades(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('ALTER TABLE orders ADD deleted_at TIMESTAMP NULL');
        $this->pdo->exec('ALTER TABLE orders ADD visible BOOLEAN DEFAULT FALSE');
        $this->pdo->exec("UPDATE orders SET deleted_at = '2026-01-01 00:00:00'");
        self::assertSame(0, ScopedOrder::count());

        self::assertSame(2, User::findOrFail(15)->previewDelete()->rowsFor('orders'));
    }

    public function test_force_delete_previews_match_eloquent_force_delete_cascades(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('ALTER TABLE users ADD deleted_at TIMESTAMP NULL');
        $model = SoftDeletingUser::findOrFail(15);
        $before = $this->rowCounts(['users', 'orders', 'items']);

        $preview = $model->previewForceDelete();

        self::assertSame(6, $preview->totalAffectedRows());
        self::assertSame($before, $this->rowCounts(['users', 'orders', 'items']));
        $this->pdo->beginTransaction();
        $model->forceDelete();
        $after = $this->rowCounts(['users', 'orders', 'items']);
        $this->pdo->rollBack();

        foreach ($before as $table => $count) {
            self::assertSame($count - $after[$table], $preview->rowsFor($table));
        }
    }

    public function test_already_soft_deleted_roots_can_be_previewed_for_force_deletion(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('ALTER TABLE users ADD deleted_at TIMESTAMP NULL');
        $this->pdo->exec("UPDATE users SET deleted_at = '2026-01-01 00:00:00' WHERE id = 15");
        $model = SoftDeletingUser::withTrashed()->findOrFail(15);

        self::assertSame(6, $model->previewForceDelete()->totalAffectedRows());
        self::assertTrue($model->trashed());
    }

    public function test_stale_model_instances_raise_record_not_found(): void
    {
        $this->createBasicCascade();
        $model = User::findOrFail(15);
        $this->pdo->exec('DELETE FROM users WHERE id = 15');
        $this->expectException(RecordNotFound::class);

        $model->previewDelete();
    }

    #[DataProvider('limits')]
    public function test_configuration_limits_reach_the_database_analyzer(string $option, int $value): void
    {
        $this->createBasicCascade();
        $model = User::findOrFail(15);
        $this->app['config']->set('cascade-preview.'.$option, $value);
        $this->expectException(AnalysisLimitExceeded::class);

        $model->previewDelete();
    }

    public static function limits(): iterable
    {
        yield 'row limit' => ['max_rows', 5];
        yield 'query limit' => ['max_queries', 2];
        yield 'depth limit' => ['max_depth', 1];
    }

    public function test_config_changes_are_read_even_after_the_service_was_resolved(): void
    {
        $this->createBasicCascade();
        $model = User::findOrFail(15);
        $service = $this->app->make(CascadePreview::class);
        $this->app['config']->set('cascade-preview.batch_size', 1);
        self::assertSame(6, $service->previewDelete($model)->totalAffectedRows());
        $this->app['config']->set('cascade-preview.max_rows', 5);
        $this->expectException(AnalysisLimitExceeded::class);

        $service->previewDelete($model);
    }

    public function test_non_integer_config_values_fail_before_analysis(): void
    {
        $this->createBasicCascade();
        $this->app['config']->set('cascade-preview.max_rows', '5');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('max_rows option must be an integer');

        User::findOrFail(15)->previewDelete();
    }

    public function test_it_preserves_a_caller_owned_transaction(): void
    {
        $this->createBasicCascade();
        $model = User::findOrFail(15);
        $connection = $this->app['db']->connection('preview');
        $connection->beginTransaction();
        $this->pdo->exec('INSERT INTO orders VALUES (4, 15)');

        $preview = $model->previewDelete();

        self::assertSame(7, $preview->totalAffectedRows());
        self::assertSame(1, $connection->transactionLevel());
        $connection->rollBack();
        self::assertSame(6, $model->previewDelete()->totalAffectedRows());
    }
}
