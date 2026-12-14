<?php

namespace QalamPolls\Filament\Resources\Polls;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use QalamPolls\Filament\Resources\Polls\Pages\CreatePoll;
use QalamPolls\Filament\Resources\Polls\Pages\EditPoll;
use QalamPolls\Filament\Resources\Polls\Pages\ListPolls;
use QalamPolls\Filament\Resources\Polls\Pages\PollResults;
use QalamPolls\Models\Poll;
use UnitEnum;

class PollResource extends Resource
{
    protected static ?string $model = Poll::class;

    protected static ?string $slug = 'qalam-polls';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?int $navigationSort = 39;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-polls::messages.title');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-polls::messages.poll');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-polls::messages.title');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public static function options(string $group, array $keys): array
    {
        return collect($keys)->mapWithKeys(fn ($k) => [$k => __('qalam-polls::messages.'.$group.'_'.$k)])->all();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-polls::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label($t('poll_title'))->required()->maxLength(200),
                Select::make('kind')->label($t('kind'))->options(self::options('kind', Poll::KINDS))->default('poll')->required()->live()
                    ->afterStateUpdated(fn ($state, $set) => $set('results', $state === 'poll' ? 'after' : 'never')),
                Textarea::make('intro')->label($t('intro'))->rows(2)->maxLength(1000)->columnSpanFull(),
            ]),
            Section::make($t('questions'))->columnSpanFull()->schema([
                Repeater::make('questions')->hiddenLabel()->required()->minItems(1)->maxItems(50)->reorderable()->collapsible()
                    ->addActionLabel($t('add_question'))
                    ->itemLabel(fn (array $state) => $state['label'] ?? null)
                    ->default([['type' => 'single', 'required' => true, 'options' => [['label' => ''], ['label' => '']]]])
                    ->schema([
                        Hidden::make('id'),
                        TextInput::make('label')->label($t('question'))->required()->maxLength(300)->columnSpanFull(),
                        Select::make('type')->label($t('type'))->options(self::options('type', Poll::TYPES))->default('single')->required()->live(),
                        Toggle::make('required')->label($t('required_label'))->default(true)->inline(false),
                        Repeater::make('options')->label($t('options'))->columnSpanFull()->minItems(2)->maxItems(20)->reorderable()
                            ->visible(fn (Get $get) => in_array($get('type'), Poll::CHOICE_TYPES, true))
                            ->addActionLabel($t('add_option'))->columns(3)
                            ->schema([
                                Hidden::make('id'),
                                TextInput::make('label')->label($t('option'))->required()->maxLength(200)->columnSpan(2),
                                Toggle::make('correct')->label($t('correct'))->helperText($t('correct_help'))->inline(false),
                            ]),
                    ])->columns(2),
            ]),
            Section::make($t('settings'))->columns(2)->columnSpanFull()->schema([
                Select::make('results')->label($t('results'))->options(self::options('results', Poll::RESULTS))->default('after')->required(),
                Select::make('limit')->label($t('limit'))->options(self::options('limit', Poll::LIMITS))->default('browser')->required()->helperText($t('limit_help')),
                DateTimePicker::make('closes_at')->label($t('closes_at'))->seconds(false)->native(false),
                Toggle::make('is_active')->label($t('active'))->default(true)->inline(false),
                Textarea::make('thanks')->label($t('thanks'))->helperText($t('thanks_help'))->rows(2)->maxLength(500)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-polls::messages.'.$key);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->label($t('poll_title'))->searchable()->weight('bold')->description(fn (Poll $r) => $t('kind_'.$r->kind)),
                TextColumn::make('responses_count')->label($t('responses'))->numeric()->sortable(),
                TextColumn::make('closes_at')->label($t('closes_at'))->formatStateUsing(fn ($state) => $state ? qalam_admin_date($state) : null)->placeholder('—')->sortable(),
                ToggleColumn::make('is_active')->label($t('active')),
            ])
            ->filters([SelectFilter::make('kind')->label($t('kind'))->options(self::options('kind', Poll::KINDS))])
            ->recordActions([
                Action::make('results')->label($t('view_results'))->icon('heroicon-o-chart-bar')->color('gray')
                    ->url(fn (Poll $r) => self::getUrl('results', ['record' => $r])),
                EditAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPolls::route('/'),
            'create' => CreatePoll::route('/create'),
            'edit' => EditPoll::route('/{record}/edit'),
            'results' => PollResults::route('/{record}/results'),
        ];
    }
}
