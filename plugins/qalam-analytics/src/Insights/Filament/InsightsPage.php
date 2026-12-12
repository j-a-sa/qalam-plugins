<?php

namespace QalamAnalytics\Insights\Filament;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use QalamAnalytics\Insights\Config;
use QalamAnalytics\Insights\Reports;
use Throwable;
use UnitEnum;

class InsightsPage extends Page
{
    protected static ?string $slug = 'qalam-insights';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?int $navigationSort = 1;

    protected string $view = 'qalam-analytics::insights.page';

    public int $days = 28;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-analytics::insights.title');
    }

    public function getTitle(): string
    {
        return __('qalam-analytics::insights.title');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public function setDays(int $days): void
    {
        $this->days = in_array($days, Reports::RANGES, true) ? $days : 28;
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => __('qalam-analytics::insights.'.$key);

        return [
            Action::make('refresh')
                ->label($t('refresh'))
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible(fn () => Config::account() !== null)
                ->action(function () use ($t) {
                    abort_unless(static::canAccess(), 403);
                    Reports::flush();
                    Notification::make()->title($t('refreshed'))->success()->send();
                }),
            Action::make('pagespeed')
                ->label($t('run_pagespeed'))
                ->icon('heroicon-o-bolt')
                ->color('gray')
                ->schema([
                    TextInput::make('url')->label($t('page_url'))->url()->required()->default(fn () => url('/'))->extraInputAttributes(['dir' => 'ltr']),
                    Radio::make('strategy')->label($t('device'))->options(['mobile' => $t('mobile'), 'desktop' => $t('desktop')])->default('mobile')->inline()->required(),
                ])
                ->action(function (array $data) use ($t) {
                    abort_unless(static::canAccess(), 403);

                    try {
                        $result = Reports::pagespeed($data['url'], $data['strategy']);
                        Notification::make()->title($t('pagespeed_done').': '.$result['score'])->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title($t('pagespeed_failed'))->body(mb_substr($e->getMessage(), 0, 400))->danger()->persistent()->send();
                    }
                }),
            Action::make('connect')
                ->label(fn () => Config::account() ? $t('settings') : $t('connect'))
                ->icon('heroicon-o-link')
                ->slideOver()
                ->fillForm(fn () => array_replace(Config::get(), ['credentials' => '', 'pagespeed_key' => '']))
                ->schema([
                    Section::make($t('account'))->description($t('account_help'))->schema([
                        Textarea::make('credentials')->label($t('credentials'))->rows(6)->maxLength(10000)->extraInputAttributes(['dir' => 'ltr', 'spellcheck' => 'false'])
                            ->placeholder(fn () => Config::account() ? $t('connected_as').' '.Config::account()['client_email'] : '{"type": "service_account", ...}')
                            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) use ($t) {
                                if (filled($value) && ! Config::validAccount(json_decode((string) $value, true))) {
                                    $fail($t('invalid_credentials'));
                                }
                            }),
                    ]),
                    Section::make($t('sources'))->schema([
                        TextInput::make('search_console_site')->label($t('search_console_site'))->helperText($t('search_console_help'))->maxLength(300)->extraInputAttributes(['dir' => 'ltr']),
                        TextInput::make('ga4_property')->label($t('ga4_property'))->helperText($t('ga4_help'))->maxLength(40)->extraInputAttributes(['dir' => 'ltr'])->rule('nullable')->rule('regex:/^(properties\/)?\d{5,15}$/'),
                        TextInput::make('pagespeed_key')->label($t('pagespeed_key'))->helperText($t('pagespeed_key_help'))->password()->revealable()->maxLength(200)->extraInputAttributes(['dir' => 'ltr', 'autocomplete' => 'new-password']),
                        Select::make('cache_hours')->label($t('cache_hours'))->native(false)->options([1 => '1', 6 => '6', 12 => '12', 24 => '24']),
                    ]),
                ])
                ->action(function (array $data) use ($t) {
                    abort_unless(static::canAccess(), 403);
                    Config::save($data);
                    Reports::flush();
                    Notification::make()->title($t('saved'))->success()->send();
                }),
            Action::make('disconnect')
                ->label($t('disconnect'))
                ->color('danger')
                ->link()
                ->requiresConfirmation()
                ->visible(fn () => Config::account() !== null)
                ->action(function () {
                    abort_unless(static::canAccess(), 403);
                    Config::forget();
                }),
        ];
    }

    public function getViewData(): array
    {
        $account = Config::account();
        $load = function (callable $callback) {
            try {
                return ['data' => $callback(), 'error' => null];
            } catch (Throwable $e) {
                return ['data' => null, 'error' => $e->getMessage()];
            }
        };

        return [
            'connected' => $account !== null,
            'email' => $account['client_email'] ?? null,
            'search' => $account && Config::site() ? $load(fn () => Reports::search($this->days)) : null,
            'analytics' => $account && Config::property() ? $load(fn () => Reports::analytics($this->days)) : null,
            'speed' => array_filter(['mobile' => Reports::lastPagespeed('mobile'), 'desktop' => Reports::lastPagespeed('desktop')]),
            'ranges' => Reports::RANGES,
        ];
    }
}
