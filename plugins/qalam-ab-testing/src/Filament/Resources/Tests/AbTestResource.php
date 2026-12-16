<?php

namespace QalamAbTesting\Filament\Resources\Tests;

use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamAbTesting\Ab;
use QalamAbTesting\Filament\Resources\Tests\Pages\CreateAbTest;
use QalamAbTesting\Filament\Resources\Tests\Pages\EditAbTest;
use QalamAbTesting\Filament\Resources\Tests\Pages\ListAbTests;
use QalamAbTesting\Filament\Resources\Tests\Pages\ViewAbTest;
use QalamAbTesting\Models\AbTest;
use UnitEnum;

class AbTestResource extends Resource
{
    protected static ?string $model = AbTest::class;

    protected static ?string $slug = 'qalam-ab-testing';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-beaker';

    protected static ?int $navigationSort = 60;

    protected static ?string $recordTitleAttribute = 'name';

    public static function t(string $key, array $replace = []): string
    {
        return __('qalam-ab-testing::messages.'.$key, $replace);
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return self::t('tests');
    }

    public static function getModelLabel(): string
    {
        return self::t('test');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('tests');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('pages.manage');
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);
        $path = fn (string $name, string $label) => TextInput::make($name)->label($label)->required()->maxLength(300)->prefix(url('/'))
            ->rule('regex:/^\/?[^\s?#]*$/u')->placeholder('/landing');

        return $schema->columns(1)->components([
            Section::make($t('test'))->columns(2)->schema([
                TextInput::make('name')->label($t('name'))->required()->maxLength(160)->columnSpanFull(),
                $path('page_path', $t('page_a'))->helperText($t('page_a_help')),
                $path('variant_path', $t('page_b'))->helperText($t('page_b_help'))->different('page_path'),
                TextInput::make('split')->label($t('split'))->integer()->minValue(5)->maxValue(95)->default(50)->suffix('%')->helperText($t('split_help')),
            ]),
            Section::make($t('goal'))->columns(2)->schema([
                Select::make('goal_type')->label($t('goal_type'))->options(AbTest::goals())->default('page')->required()->native(false)->live(),
                TextInput::make('goal_path')->label($t('goal_path'))->maxLength(300)->prefix(url('/'))->placeholder('/thank-you')
                    ->rule('regex:/^\/?[^\s?#]*$/u')
                    ->visible(fn (Get $get) => $get('goal_type') === 'page')->required(fn (Get $get) => $get('goal_type') === 'page'),
            ]),
            Textarea::make('notes')->label($t('notes'))->rows(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label($t('name'))->searchable()->description(fn (AbTest $test) => $test->page_path.' ↔ '.$test->variant_path),
                TextColumn::make('status')->label($t('status'))->badge()->formatStateUsing(fn ($state) => $t('status_'.$state))
                    ->color(fn ($state) => match ($state) {
                        'running' => 'success',
                        'stopped' => 'gray',
                        default => 'warning',
                    }),
                TextColumn::make('goal_type')->label($t('goal_type'))->formatStateUsing(fn ($state) => $t('goal_'.$state)),
                TextColumn::make('visitors')->label($t('visitors'))->state(fn (AbTest $test) => $test->visitors()->count()),
                TextColumn::make('leader')->label($t('leader'))->state(function (AbTest $test) use ($t) {
                    $r = Ab::results($test);

                    return $r['leader'] ? $t('variant_'.$r['leader']).($r['significant'] ? ' ✓' : '') : '—';
                }),
                TextColumn::make('started_at')->label($t('started_at'))->formatStateUsing(fn ($state) => $state ? qalam_admin_date($state, false) : null)->placeholder('—'),
            ])
            ->recordUrl(fn (AbTest $test) => self::getUrl('view', ['record' => $test]))
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAbTests::route('/'),
            'create' => CreateAbTest::route('/create'),
            'view' => ViewAbTest::route('/{record}'),
            'edit' => EditAbTest::route('/{record}/edit'),
        ];
    }
}
