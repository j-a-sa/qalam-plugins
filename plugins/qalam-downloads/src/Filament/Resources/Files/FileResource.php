<?php

namespace QalamDownloads\Filament\Resources\Files;

use App\Plugins\PluginManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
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
use QalamDownloads\Filament\Resources\Files\Pages\CreateFile;
use QalamDownloads\Filament\Resources\Files\Pages\EditFile;
use QalamDownloads\Filament\Resources\Files\Pages\ListFiles;
use QalamDownloads\Models\File;
use UnitEnum;

class FileResource extends Resource
{
    protected static ?string $model = File::class;

    protected static ?string $slug = 'qalam-downloads';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-down-tray';

    protected static ?int $navigationSort = 38;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-downloads::messages.title');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-downloads::messages.file');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-downloads::messages.title');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('media.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-downloads::messages.'.$key);
        $members = app(PluginManager::class)->isActive('qalam-memberships') && class_exists(\QalamMemberships\Models\Plan::class);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label($t('file_title'))->required()->maxLength(200),
                TextInput::make('slug')->label($t('slug'))->maxLength(200)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('category')->label($t('category'))->maxLength(80)->datalist(fn () => File::categories()),
                TextInput::make('version')->label($t('version_label'))->maxLength(40),
                Textarea::make('description')->label($t('description'))->rows(2)->maxLength(1000)->columnSpanFull(),
                FileUpload::make('path')->label($t('upload'))->disk(File::DISK)->directory('qalam-downloads')->visibility('private')
                    ->preserveFilenames(false)->storeFileNamesIn('original_name')->maxSize(204800)->columnSpanFull()
                    ->required(fn (Get $get) => blank($get('external_url'))),
                TextInput::make('external_url')->label($t('external_url'))->helperText($t('external_help'))->url()->maxLength(1000)->extraInputAttributes(['dir' => 'ltr'])->columnSpanFull(),
            ]),
            Section::make($t('access'))->columns(2)->columnSpanFull()->schema([
                Radio::make('access')->hiddenLabel()->default('public')->live()->columnSpanFull()->inline()
                    ->options(array_filter(['public' => $t('access_public'), 'members' => $members ? $t('access_members') : null, 'password' => $t('access_password'), 'store' => app(\App\Plugins\PluginManager::class)->instance('qalam-store') !== null ? $t('access_store') : null])),
                Select::make('plan_ids')->label($t('plans'))->helperText($t('plans_help'))->multiple()->visible(fn (Get $get) => $members && $get('access') === 'members')
                    ->options(fn () => $members ? \QalamMemberships\Models\Plan::query()->pluck('name', 'id')->all() : []),
                TextInput::make('password')->label($t('password'))->password()->revealable()->maxLength(100)
                    ->visible(fn (Get $get) => $get('access') === 'password')
                    ->required(fn (Get $get, ?File $record) => $get('access') === 'password' && ! $record?->password)
                    ->dehydrated(fn ($state) => filled($state))
                    ->helperText(fn (?File $record) => $record?->password ? $t('password_keep') : null),
                DateTimePicker::make('expires_at')->label($t('expires_at'))->seconds(false)->native(false),
                Toggle::make('is_active')->label($t('active'))->default(true)->inline(false),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-downloads::messages.'.$key);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->label($t('file_title'))->searchable()->weight('bold')->description(fn (File $r) => trim($r->category.' '.($r->version ? 'v'.$r->version : ''))),
                TextColumn::make('access')->label($t('access'))->badge()->formatStateUsing(fn ($state) => $t('access_'.$state)),
                TextColumn::make('downloads')->label($t('downloads'))->numeric()->sortable()->description(fn (File $r) => $r->last_downloaded_at?->diffForHumans()),
                ToggleColumn::make('is_active')->label($t('active')),
            ])
            ->filters([SelectFilter::make('category')->label($t('category'))->options(fn () => array_combine(File::categories(), File::categories()) ?: [])])
            ->recordActions([
                Action::make('copy')->label($t('link'))->icon('heroicon-o-link')->color('gray')->iconButton()
                    ->url(fn (File $r) => url('/download/'.rawurlencode($r->slug)), shouldOpenInNewTab: true),
                EditAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFiles::route('/'),
            'create' => CreateFile::route('/create'),
            'edit' => EditFile::route('/{record}/edit'),
        ];
    }
}
