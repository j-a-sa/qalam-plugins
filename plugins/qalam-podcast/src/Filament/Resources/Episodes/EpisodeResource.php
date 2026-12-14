<?php

namespace QalamPodcast\Filament\Resources\Episodes;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\MarkdownEditor;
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
use Filament\Tables\Table;
use QalamPodcast\Filament\Resources\Episodes\Pages\CreateEpisode;
use QalamPodcast\Filament\Resources\Episodes\Pages\EditEpisode;
use QalamPodcast\Filament\Resources\Episodes\Pages\ListEpisodes;
use QalamPodcast\Models\Episode;
use UnitEnum;

class EpisodeResource extends Resource
{
    protected static ?string $model = Episode::class;

    protected static ?string $slug = 'qalam-podcast';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-microphone';

    protected static ?int $navigationSort = 43;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-podcast::messages.nav');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-podcast::messages.episode');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-podcast::messages.episodes');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public static function prepare(array $data): array
    {
        $data['duration'] = Episode::seconds($data['duration'] ?? 0);

        if (blank($data['audio_path'] ?? null) && filled($data['audio_url'] ?? null)) {
            $data['audio_bytes'] = Episode::remoteSize($data['audio_url']);
        }

        return $data;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-podcast::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label($t('episode_title'))->required()->maxLength(200)->columnSpanFull(),
                TextInput::make('slug')->label($t('slug'))->maxLength(200)->extraInputAttributes(['dir' => 'ltr']),
                DateTimePicker::make('published_at')->label($t('published_at'))->helperText($t('published_help'))->seconds(false)->native(false),
                Textarea::make('summary')->label($t('summary'))->rows(2)->maxLength(500)->columnSpanFull(),
                MarkdownEditor::make('notes')->label($t('notes'))->columnSpanFull()
                    ->toolbarButtons(['heading', 'bold', 'italic', 'bulletList', 'orderedList', 'link', 'undo', 'redo']),
            ]),
            Section::make($t('audio'))->columns(2)->columnSpanFull()->schema([
                FileUpload::make('audio_path')->label($t('upload_audio'))->helperText($t('upload_help'))->disk('uploads')->directory('podcast')->visibility('public')
                    ->acceptedFileTypes(['audio/mpeg', 'audio/mp3', 'audio/mp4', 'audio/x-m4a', 'audio/m4a', 'audio/aac', 'audio/ogg'])->maxSize(512000)->columnSpanFull()
                    ->required(fn (Get $get) => blank($get('audio_url'))),
                TextInput::make('audio_url')->label($t('audio_url'))->helperText($t('audio_url_help'))->url()->maxLength(1000)->extraInputAttributes(['dir' => 'ltr'])->columnSpanFull(),
                TextInput::make('duration')->label($t('duration'))->helperText($t('duration_help'))->maxLength(10)->extraInputAttributes(['dir' => 'ltr'])
                    ->formatStateUsing(fn ($state) => (int) $state > 0 ? Episode::clock((int) $state) : null)
                    ->rule('nullable')->regex('/^(\d+|\d+:\d{1,2}(:\d{1,2})?)$/'),
                Select::make('episode_type')->label($t('episode_type'))->options(collect(Episode::TYPES)->mapWithKeys(fn ($type) => [$type => $t('type_'.$type)])->all())->default('full')->required(),
                TextInput::make('season')->label($t('season'))->numeric()->minValue(1)->maxValue(999),
                TextInput::make('number')->label($t('number'))->numeric()->minValue(1)->maxValue(9999),
                FileUpload::make('image')->label($t('image'))->helperText($t('image_help'))->image()->disk('uploads')->directory('podcast')->visibility('public')->maxSize(4096),
                Toggle::make('explicit')->label($t('explicit'))->inline(false),
                Toggle::make('is_published')->label($t('published'))->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-podcast::messages.'.$key);

        return $table
            ->defaultSort('published_at', 'desc')
            ->columns([
                TextColumn::make('title')->label($t('episode_title'))->searchable()->weight('bold')->description(fn (Episode $r) => $r->label() ?: null),
                TextColumn::make('duration')->label($t('duration'))->formatStateUsing(fn ($state) => (int) $state > 0 ? Episode::clock((int) $state) : '—'),
                TextColumn::make('published_at')->label($t('published_at'))->formatStateUsing(fn ($state) => $state ? qalam_admin_date($state) : null)->sortable()
                    ->description(fn (Episode $r) => $r->is_published && $r->published_at?->isFuture() ? $t('scheduled') : null),
                ToggleColumn::make('is_published')->label($t('published')),
            ])
            ->recordActions([
                Action::make('open')->label($t('open'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->iconButton()
                    ->url(fn (Episode $r) => $r->url(), shouldOpenInNewTab: true)->visible(fn (Episode $r) => $r->isLive()),
                EditAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEpisodes::route('/'),
            'create' => CreateEpisode::route('/create'),
            'edit' => EditEpisode::route('/{record}/edit'),
        ];
    }
}
