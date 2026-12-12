<?php

namespace QalamSections\Visual;

use App\Models\Post;
use App\Plugins\Hooks;
use Filament\Actions\Action;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;

/**
 * Opens the visual editor from the post and page edit screens (side column) and from their lists
 * (row action), for users who may edit that post.
 */
final class Links
{
    public static function register(): void
    {
        Hooks::filter('admin.post_form.side', fn (array $components) => [...$components, self::formSection()]);
        Hooks::filter('admin.post_table.actions', fn (array $actions) => [...$actions, self::action('qalamVisualEditor')]);
    }

    public static function formSection(): Section
    {
        return Section::make(__('qalam-sections::visual.name'))
            ->description(__('qalam-sections::visual.open_help'))
            ->schema([Actions::make([self::action('qalamVisualEditor')->button()])])
            ->visible(fn (?Post $record) => self::allowed($record));
    }

    public static function action(string $name): Action
    {
        return Action::make($name)
            ->label(__('qalam-sections::visual.open'))
            ->icon('heroicon-o-paint-brush')
            ->color('gray')
            ->url(fn (?Post $record) => self::allowed($record) ? VisualEditor::urlFor($record) : null)
            ->visible(fn (?Post $record) => self::allowed($record));
    }

    public static function allowed(?Post $record): bool
    {
        return $record !== null && $record->exists && ! $record->trashed() && (auth()->user()?->can('update', $record) ?? false);
    }
}
