<?php

declare(strict_types=1);

namespace CascadePreview\Tests\LaravelSqlite;

use CascadePreview\Tests\Support\LaravelSqliteTestCase;
use CascadePreview\Tests\Support\Models\Account;
use CascadePreview\Tests\Support\Models\SoftDeletingUser;
use CascadePreview\Tests\Support\Models\User;
use Illuminate\Support\Facades\Artisan;

final class PreviewCommandTest extends LaravelSqliteTestCase
{
    public function test_text_preview_reports_counts_without_writes_or_delete_events(): void
    {
        $this->createBasicCascade();
        $before = $this->rowCounts(['users', 'orders', 'items']);
        User::deleting(static function (): void {
            throw new \RuntimeException('Delete event fired');
        });
        $this->artisan('cascade:preview', ['model' => User::class, 'id' => '15'])
            ->expectsOutputToContain('Related rows: 5')->expectsOutputToContain('Total affected rows: 6')->assertSuccessful();
        self::assertSame($before, $this->rowCounts(['users', 'orders', 'items']));
    }

    public function test_json_is_a_complete_report_without_console_decoration(): void
    {
        $this->createBasicCascade();
        $this->app['db']->setDefaultConnection('testing');
        self::assertSame(0, Artisan::call('cascade:preview', ['model' => User::class, 'id' => '15', '--format' => 'json', '--connection' => 'preview']));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(6, $report['total_affected_rows']);
        self::assertSame('preview', $report['connection']);
    }

    public function test_string_keys_keep_leading_zeroes(): void
    {
        $this->pdo->exec('CREATE TABLE accounts (uuid VARCHAR(30) NOT NULL PRIMARY KEY)');
        $this->pdo->exec("INSERT INTO accounts VALUES ('0015')");
        self::assertSame(0, Artisan::call('cascade:preview', ['model' => Account::class, 'id' => '0015', '--format' => 'json']));
        self::assertSame('0015', json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['root']['key']);
    }

    public function test_missing_record_is_an_error_not_an_empty_report(): void
    {
        $this->createBasicCascade();
        self::assertSame(1, Artisan::call('cascade:preview', ['model' => User::class, 'id' => '999', '--format' => 'json']));
        self::assertArrayHasKey('error', json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_force_option_can_preview_an_already_soft_deleted_record(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('ALTER TABLE users ADD deleted_at TIMESTAMP NULL');
        $this->pdo->exec("UPDATE users SET deleted_at = '2026-01-01' WHERE id = 15");
        self::assertSame(1, Artisan::call('cascade:preview', ['model' => SoftDeletingUser::class, 'id' => '15']));
        self::assertSame(0, Artisan::call('cascade:preview', ['model' => SoftDeletingUser::class, 'id' => '15', '--force' => true, '--format' => 'json']));
        self::assertSame(6, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['total_affected_rows']);
    }

    public function test_soft_deletion_without_force_and_limits_fail_explicitly(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('ALTER TABLE users ADD deleted_at TIMESTAMP NULL');
        self::assertSame(1, Artisan::call('cascade:preview', ['model' => SoftDeletingUser::class, 'id' => '15', '--format' => 'json']));
        self::assertSame('SoftDeleteNotSupported', json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['error']['type']);
        $this->app['config']->set('cascade-preview.max_rows', 1);
        self::assertSame(1, Artisan::call('cascade:preview', ['model' => User::class, 'id' => '15', '--format' => 'json']));
        self::assertSame('AnalysisLimitExceeded', json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['error']['type']);
    }

    public function test_the_lookup_keeps_model_global_scopes(): void
    {
        $this->createBasicCascade();
        User::addGlobalScope('hide-target', static fn ($query) => $query->where('id', 16));
        self::assertSame(1, Artisan::call('cascade:preview', ['model' => User::class, 'id' => '15', '--format' => 'json']));
        self::assertArrayHasKey('error', json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_query_errors_do_not_expose_database_details_in_json(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('ALTER TABLE users RENAME TO archived_users');
        self::assertSame(1, Artisan::call('cascade:preview', ['model' => User::class, 'id' => '15', '--format' => 'json']));
        $output = Artisan::output();
        self::assertSame('DatabaseError', json_decode($output, true, flags: JSON_THROW_ON_ERROR)['error']['type']);
        self::assertStringNotContainsString('SQLSTATE', $output);
    }

    public function test_the_lookup_uses_write_pdo_instead_of_a_replica(): void
    {
        $this->createBasicCascade();
        $other = $this->pdoForSchema($this->createSchema());
        $other->exec('CREATE TABLE users (id BIGINT NOT NULL PRIMARY KEY)');
        $this->app['db']->connection('preview')->setReadPdo($other);
        self::assertSame(0, Artisan::call('cascade:preview', ['model' => User::class, 'id' => '15', '--format' => 'json']));
        self::assertSame(6, json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['total_affected_rows']);
    }
}
