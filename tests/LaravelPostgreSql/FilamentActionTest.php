<?php

declare(strict_types=1);

namespace CascadePreview\Tests\LaravelPostgreSql;

use CascadePreview\Filament\Actions\DeleteAction;
use CascadePreview\Filament\Actions\ForceDeleteAction;
use CascadePreview\Reports\DeletePreview;
use CascadePreview\Reports\TableImpact;
use CascadePreview\Tests\Support\LaravelPostgreSqlTestCase;
use CascadePreview\Tests\Support\Models\SoftDeletingUser;
use CascadePreview\Tests\Support\Models\User;
use Filament\Actions\ActionsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Support\Exceptions\Halt;
use Filament\Support\SupportServiceProvider;
use Livewire\LivewireServiceProvider;

final class FilamentActionTest extends LaravelPostgreSqlTestCase
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), LivewireServiceProvider::class, SupportServiceProvider::class, ActionsServiceProvider::class, NotificationsServiceProvider::class];
    }

    public function test_modal_shows_counts_and_escapes_table_names_without_deleting(): void
    {
        $this->createBasicCascade();
        $action = DeleteAction::make()->record(User::findOrFail(15));
        $html = $action->getModalContent()->render();

        self::assertStringContainsString('5 related rows', $html);
        self::assertStringContainsString('orders', $html);
        self::assertSame(2, User::count());
        self::assertInstanceOf(\Filament\Actions\DeleteAction::class, $action);
        self::assertFalse($action->getModalSubmitAction()->isDisabled());
    }

    public function test_a_custom_before_hook_is_preserved_and_fresh_limits_are_checked(): void
    {
        $this->createBasicCascade();
        $called = false;
        $action = DeleteAction::make()->record(User::findOrFail(15))->before(function () use (&$called): void {
            $called = true;
        });
        $action->callBefore();
        self::assertTrue($called);
        $this->app['config']->set('cascade-preview.max_rows', 1);
        $this->expectException(Halt::class);
        $action->callBefore();
    }

    public function test_failed_previews_show_a_generic_message_and_stop_execution(): void
    {
        $this->createBasicCascade();
        $this->app['config']->set('cascade-preview.max_rows', 1);
        $action = DeleteAction::make()->record(User::findOrFail(15));
        self::assertStringContainsString('Deletion is disabled', $action->getModalContent()->render());
        self::assertTrue($action->getModalSubmitAction()->isDisabled());
        $this->expectException(Halt::class);
        $action->callBefore();
    }

    public function test_unauthorized_actions_do_not_read_or_render_counts(): void
    {
        $this->createBasicCascade();
        $action = DeleteAction::make()->record(User::findOrFail(15))->authorize(false);
        self::assertStringNotContainsString('5 related rows', $action->getModalContent()->render());
        $this->expectException(Halt::class);
        $action->callBefore();
    }

    public function test_soft_deletes_require_the_force_delete_action(): void
    {
        $this->createBasicCascade();
        $this->pdo->exec('ALTER TABLE users ADD deleted_at TIMESTAMP NULL');
        $model = SoftDeletingUser::findOrFail(15);
        self::assertStringContainsString('Deletion is disabled', DeleteAction::make()->record($model)->getModalContent()->render());
        $action = ForceDeleteAction::make()->record($model);
        self::assertStringContainsString('5 related rows', $action->getModalContent()->render());
        $action->callBefore();
        self::assertSame(2, User::count());
        $action->evaluate($action->getActionFunction());
        self::assertSame(1, User::count());
    }

    public function test_the_original_delete_callback_still_performs_the_cascade(): void
    {
        $this->createBasicCascade();
        $action = DeleteAction::make()->record(User::findOrFail(15));
        $action->callBefore();
        $action->evaluate($action->getActionFunction());

        self::assertSame(1, User::count());
        self::assertSame(1, $this->rowCounts(['orders'])['orders']);
    }

    public function test_table_names_are_escaped_in_the_preview_view(): void
    {
        $preview = new DeletePreview('mysql', 'users', 15, [
            new TableImpact('users', 1),
            new TableImpact('<script>alert(1)</script>', 1),
        ]);
        $html = view('cascade-preview::impact', compact('preview'))->render();

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }
}
