<?php

namespace QalamAccessibility\Filament;

use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Posts\PostResource;
use App\Models\Post;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use QalamAccessibility\Checker;
use UnitEnum;

class CheckerPage extends Page
{
    protected static ?string $slug = 'qalam-accessibility';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-eye';

    protected static ?int $navigationSort = 60;

    protected string $view = 'qalam-accessibility::checker';

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.maintenance_tools');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-accessibility::messages.checker');
    }

    public function getTitle(): string
    {
        return __('qalam-accessibility::messages.checker');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public function results(): array
    {
        return Checker::scan();
    }

    public function editUrl(Post $post): string
    {
        return $post->type === Post::TYPE_PAGE
            ? PageResource::getUrl('edit', ['record' => $post])
            : PostResource::getUrl('edit', ['record' => $post]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('rescan')->label(__('qalam-accessibility::messages.rescan'))->icon('heroicon-o-arrow-path')->color('gray')->action(fn () => null),
        ];
    }
}
