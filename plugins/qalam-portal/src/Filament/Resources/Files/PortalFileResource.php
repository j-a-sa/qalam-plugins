<?php

namespace QalamPortal\Filament\Resources\Files;

use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use QalamPortal\Filament\Resources\Files\Pages\ManagePortalFiles;
use QalamPortal\Models\PortalFile;
use UnitEnum;

class PortalFileResource extends Resource
{
    protected static ?string $model = PortalFile::class;

    protected static ?string $slug = 'qalam-portal-files';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-folder-open';

    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'title';

    public static function t(string $key, array $replace = []): string
    {
        return __('qalam-portal::messages.'.$key, $replace);
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.sales');
    }

    public static function getNavigationLabel(): string
    {
        return self::t('files_nav');
    }

    public static function getModelLabel(): string
    {
        return self::t('file');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('files_nav');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('customers.manage');
    }

    public static function clients(?string $search = null): array
    {
        return \QalamMemberships\Models\Member::query()
            ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('email', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%')))
            ->whereNotNull('email_verified_at')->orderBy('name')->limit(50)->get(['name', 'email'])
            ->mapWithKeys(fn ($m) => [mb_strtolower($m->email) => $m->name.' — '.$m->email])->all();
    }

    public static function withMeta(array $data): array
    {
        $path = (string) ($data['path'] ?? '');
        $disk = Storage::disk(PortalFile::DISK);
        $data['original_name'] = mb_substr((string) ($data['original_name'] ?? '') ?: basename($path), 0, 200);
        $data['size'] = $path !== '' && $disk->exists($path) ? (int) $disk->size($path) : 0;
        $data['mime'] = $path !== '' && $disk->exists($path) ? ($disk->mimeType($path) ?: null) : null;

        return $data;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => self::t($key);

        return $schema->columns(1)->components([
            Select::make('email')->label($t('client'))->required()->searchable()->native(false)
                ->getSearchResultsUsing(fn (string $search) => self::clients($search))
                ->getOptionLabelUsing(fn ($value) => self::clients()[$value] ?? $value)
                ->options(fn () => self::clients())
                ->helperText($t('client_help')),
            TextInput::make('title')->label($t('file_title'))->required()->maxLength(200),
            Textarea::make('note')->label($t('note'))->rows(2)->maxLength(1000),
            FileUpload::make('path')->label($t('file'))->required()->disk(PortalFile::DISK)->directory(PortalFile::DIRECTORY.'/'.now()->format('Y/m'))
                ->visibility('private')->storeFileNamesIn('original_name')->maxSize(PortalFile::MAX_KB)->acceptedFileTypes(PortalFile::TYPES)
                ->helperText($t('file_help')),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')->label($t('file_title'))->searchable()->description(fn (PortalFile $f) => $f->original_name),
                TextColumn::make('email')->label($t('client'))->searchable(),
                TextColumn::make('size')->label($t('size'))->formatStateUsing(fn ($state, PortalFile $f) => $f->humanSize()),
                TextColumn::make('created_at')->label($t('shared_at'))->formatStateUsing(fn ($state) => qalam_admin_date($state))->sortable(),
                TextColumn::make('downloaded_at')->label($t('downloaded_at'))->formatStateUsing(fn ($state) => $state ? qalam_admin_date($state) : null)->placeholder($t('not_yet')),
            ])
            ->recordActions([EditAction::make()->mutateDataUsing(fn (array $data) => self::withMeta($data)), DeleteAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePortalFiles::route('/')];
    }
}
