<?php

namespace QalamSections\SiteParts;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use QalamSections\Patterns\Pattern;
use UnitEnum;

/** Settings page: a saved section as the site header and footer, for every language or per language. */
class SitePartsPage extends Page
{
    protected static ?string $slug = 'qalam-sections/header-footer';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-window';

    protected static ?int $navigationSort = 33;

    protected string $view = 'qalam-sections::site-parts';

    public ?array $data = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.appearance');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-sections::site.title');
    }

    public function getTitle(): string
    {
        return __('qalam-sections::site.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $settings = SiteParts::settings();
        $state = [];

        foreach (SiteParts::PARTS as $part) {
            foreach (static::locales() as $locale) {
                $state[$part][$locale] = isset($settings[$part][$locale]) ? (string) $settings[$part][$locale] : null;
            }
        }

        $this->form->fill($state);
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key, array $replace = []) => __('qalam-sections::site.'.$key, $replace);
        $options = fn () => Pattern::options();
        $languages = collect((array) config('qalam.locales'))->except(SiteParts::ALL);

        return $schema
            ->statePath('data')
            ->components(collect(SiteParts::PARTS)->map(fn (string $part) => Section::make($t($part))->description($t($part.'_help'))->schema([
                Select::make($part.'.'.SiteParts::ALL)->label($t('all_languages'))->options($options)->placeholder($t('theme_default'))
                    ->searchable()->rule('nullable')->in(fn () => array_map('strval', array_keys(Pattern::options()))),
                ...($languages->count() > 1 ? [Grid::make(2)->schema($languages->map(fn (array $language, string $locale) => Select::make($part.'.'.$locale)
                    ->label($t('for_language', ['language' => $language['name'] ?? $locale]))->options($options)->placeholder($t('same_for_all'))
                    ->searchable()->rule('nullable')->in(fn () => array_map('strval', array_keys(Pattern::options()))))->values()->all())] : []),
            ]))->all());
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        SiteParts::save((array) $this->form->getState());

        Notification::make()->title(__('qalam-sections::site.saved'))->success()->send();
    }

    /** @return list<string> */
    private static function locales(): array
    {
        return [SiteParts::ALL, ...array_keys((array) config('qalam.locales'))];
    }
}
