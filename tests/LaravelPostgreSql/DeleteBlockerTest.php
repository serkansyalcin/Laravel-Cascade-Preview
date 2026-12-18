<?php

declare(strict_types=1);

namespace CascadePreview\Tests\LaravelPostgreSql;

use CascadePreview\Analysis\AnalysisLimits;
use CascadePreview\Exceptions\AnalysisLimitExceeded;
use CascadePreview\Exceptions\UnsupportedSchema;
use CascadePreview\Filament\Actions\DeleteAction;
use CascadePreview\PostgreSqlCascadeAnalyzer;
use CascadePreview\Tests\Support\LaravelPostgreSqlTestCase;
use CascadePreview\Tests\Support\Models\User;
use Filament\Actions\ActionsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Support\Exceptions\Halt;
use Filament\Support\SupportServiceProvider;
use Illuminate\Support\Facades\Artisan;
use Livewire\LivewireServiceProvider;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;

final class DeleteBlockerTest extends LaravelPostgreSqlTestCase
{
    #[DataProvider('rules')]
    public function test_root_restrictions_match_a_real_rejected_delete(string $rule): void
    {
        $this->createBasicCascade();
        $this->pdo->exec("CREATE TABLE holds (user_id BIGINT, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE {$rule})");
        $this->pdo->exec('INSERT INTO holds VALUES (15), (15), (16), (NULL)');
        $before = $this->rowCounts(['users', 'orders', 'items', 'holds']);
        $report = User::findOrFail(15)->previewDelete();
        self::assertTrue($report->hasBlockers());
        self::assertSame(2, $report->blockers[0]->rows);
        self::assertSame('holds', $report->blockers[0]->table);
        self::assertSame(6, $report->totalAffectedRows());
        try {
            $this->pdo->exec('DELETE FROM users WHERE id = 15');
            self::fail('PostgreSQL must reject this delete.');
        } catch (PDOException $exception) {
            $version = (int) $this->pdo->query("SELECT pg_catalog.current_setting('server_version_num')")->fetchColumn();
            self::assertSame($rule === 'RESTRICT' && $version >= 180000 ? '23001' : '23503', $exception->getCode());
        }
        self::assertSame($before, $this->rowCounts(['users', 'orders', 'items', 'holds']));
    }

    public static function rules(): iterable
    {
        yield ['RESTRICT'];
        yield ['NO ACTION'];
    }

    public function test_nested_blockers_are_counted_once_across_parent_batches(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('CREATE TABLE holds (order_id BIGINT, FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT)');
        $this->pdo->exec('INSERT INTO holds VALUES (1), (1), (2), (3)');
        $report = (new PostgreSqlCascadeAnalyzer($this->pdo, limits: new AnalysisLimits(batchSize: 1)))->preview('users', 15);
        self::assertSame(3, $report->blockers[0]->rows);
        self::assertSame('orders', $report->blockers[0]->referencedTable);
    }

    public function test_empty_and_unrelated_references_are_not_reported(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('CREATE TABLE holds (user_id BIGINT, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT)');
        $this->pdo->exec('INSERT INTO holds VALUES (16), (NULL)');
        self::assertFalse(User::findOrFail(15)->previewDelete()->hasBlockers());
    }

    public function test_alternate_referenced_keys_use_database_collation(): void
    {
        $this->pdo->exec('CREATE TABLE users (id INT PRIMARY KEY, code VARCHAR(30) UNIQUE)');
        $this->pdo->exec('CREATE TABLE holds (code VARCHAR(30), FOREIGN KEY (code) REFERENCES users(code) ON DELETE RESTRICT)');
        $this->pdo->exec("INSERT INTO users VALUES (15, 'Customer')");
        $this->pdo->exec("INSERT INTO holds VALUES ('Customer')");
        self::assertSame(1, User::findOrFail(15)->previewDelete()->blockers[0]->rows);
    }

    public function test_overlapping_cascades_retain_restrictive_references_for_review(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('CREATE TABLE holds (id INT PRIMARY KEY, user_id BIGINT, order_id BIGINT, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT)');
        $this->pdo->exec('INSERT INTO holds VALUES (1, 15, 1)');
        $report = User::findOrFail(15)->previewDelete();
        self::assertSame(1, $report->rowsFor('holds'));
        self::assertSame(1, $report->blockers[0]->rows);
    }

    public function test_blocker_queries_share_the_analysis_budget(): void
    {
        $this->pdo->exec('CREATE TABLE users (id INT PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE holds (user_id INT, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT)');
        $this->pdo->exec('INSERT INTO users VALUES (15)');
        $this->expectException(AnalysisLimitExceeded::class);
        (new PostgreSqlCascadeAnalyzer($this->pdo, limits: new AnalysisLimits(maxQueries: 5)))->preview('users', 15);
    }

    public function test_artisan_reports_blockers_in_json_with_exit_code_three(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('CREATE TABLE holds (user_id BIGINT, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT)');
        $this->pdo->exec('INSERT INTO holds VALUES (15)');
        self::assertSame(3, Artisan::call('cascade:preview', ['model' => User::class, 'id' => '15', '--format' => 'json']));
        $data = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertTrue($data['has_blockers']);
        self::assertSame(1, $data['blockers'][0]['rows']);
    }

    public function test_filament_displays_and_stops_blocked_deletion(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('CREATE TABLE holds (user_id BIGINT, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT)');
        $this->pdo->exec('INSERT INTO holds VALUES (15)');
        foreach ([LivewireServiceProvider::class, SupportServiceProvider::class, ActionsServiceProvider::class, NotificationsServiceProvider::class] as $provider) {
            $this->app->register($provider);
        }
        $action = DeleteAction::make()->record(User::findOrFail(15));
        self::assertStringContainsString('Potential deletion blockers', $action->getModalContent()->render());
        self::assertTrue($action->getModalSubmitAction()->isDisabled());
        try {
            $action->callBefore();
            self::fail('Blocked action must halt.');
        } catch (Halt $halt) {
            self::assertTrue($halt->shouldRollbackDatabaseTransaction());
        }
        self::assertSame(2, User::count());
    }

    public function test_composite_restrictive_constraints_fail_instead_of_disappearing(): void
    {
        $this->pdo->exec('CREATE TABLE users (id INT PRIMARY KEY, a INT, b INT, CONSTRAINT pair_key UNIQUE(a,b))');
        $this->pdo->exec('CREATE TABLE holds (a INT, b INT, FOREIGN KEY(a,b) REFERENCES users(a,b) ON DELETE RESTRICT)');
        $this->pdo->exec('INSERT INTO users VALUES (15,1,2)');
        $this->expectException(UnsupportedSchema::class);
        User::findOrFail(15)->previewDelete();
    }
}
