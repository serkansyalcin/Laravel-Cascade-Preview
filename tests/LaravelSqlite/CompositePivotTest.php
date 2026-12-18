<?php

declare(strict_types=1);

namespace CascadePreview\Tests\LaravelSqlite;

use CascadePreview\Facades\CascadePreview;
use CascadePreview\Filament\Actions\DeleteAction;
use CascadePreview\Tests\Support\LaravelSqliteTestCase;
use CascadePreview\Tests\Support\Models\User;
use Filament\Actions\ActionsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Support\SupportServiceProvider;
use Illuminate\Support\Facades\Artisan;
use Livewire\LivewireServiceProvider;
use PHPUnit\Framework\Attributes\DataProvider;

final class CompositePivotTest extends LaravelSqliteTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), LivewireServiceProvider::class, SupportServiceProvider::class, ActionsServiceProvider::class, NotificationsServiceProvider::class];
    }

    #[DataProvider('layouts')]
    public function test_model_command_and_filament_preview_the_existing_pivot_without_an_id(bool $withoutRowid): void
    {
        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE components (id INTEGER PRIMARY KEY)');
        $this->pdo->exec('CREATE TABLE component_user (
            component_id INTEGER NOT NULL REFERENCES components(id) ON DELETE CASCADE,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            PRIMARY KEY(component_id,user_id)
        )'.($withoutRowid ? ' WITHOUT ROWID' : ''));
        $this->pdo->exec('INSERT INTO users VALUES (15),(16)');
        $this->pdo->exec('INSERT INTO components VALUES (1),(2)');
        $this->pdo->exec('INSERT INTO component_user VALUES (1,15),(2,15),(1,16)');
        $before = $this->rowCounts(['users', 'components', 'component_user']);
        $model = User::findOrFail(15);
        $report = $model->previewDelete();
        self::assertSame(3, $report->totalAffectedRows());
        self::assertSame(2, $report->totalRelatedRows());
        self::assertSame($report->toArray(), CascadePreview::previewDelete($model)->toArray());
        self::assertSame(0, Artisan::call('cascade:preview', ['model' => User::class, 'id' => '15', '--format' => 'json']));
        self::assertSame($report->toArray(), json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR));
        $action = DeleteAction::make()->record($model);
        self::assertStringContainsString('2 related rows', $action->getModalContent()->render());
        self::assertFalse($action->getModalSubmitAction()->isDisabled());
        $action->callBefore();
        self::assertSame($before, $this->rowCounts(array_keys($before)));
        self::assertTrue($model->exists);

        $action->evaluate($action->getActionFunction());
        $after = $this->rowCounts(array_keys($before));
        foreach ($before as $table => $count) {
            self::assertSame($count - $after[$table], $report->rowsFor($table));
        }
    }

    public static function layouts(): iterable
    {
        yield 'ordinary' => [false];
        yield 'without rowid' => [true];
    }
}
