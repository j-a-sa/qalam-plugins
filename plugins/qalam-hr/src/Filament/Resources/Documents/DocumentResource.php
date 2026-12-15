<?php

namespace QalamHr\Filament\Resources\Documents;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use QalamHr\Filament\Resources\Documents\Pages\ManageDocuments;
use QalamHr\Filament\Resources\Employees\EmployeeResource;
use QalamHr\Filament\Resources\Shared;
use QalamHr\Hr;
use QalamHr\Models\Document;

class DocumentResource extends Resource
{
    use Shared;

    protected static ?string $model = Document::class;

    protected static ?string $slug = 'qalam-hr-documents';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return self::t('documents');
    }

    public static function getModelLabel(): string
    {
        return self::t('document');
    }

    public static function getPluralModelLabel(): string
    {
        return self::t('documents');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Document::query()->whereNotNull('expires_on')->whereDate('expires_on', '<=', now()->addDays((int) Hr::setting('document_days', 30))->toDateString())
            ->whereHas('employee', fn ($q) => $q->where('status', '!=', 'left'))->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Select::make('employee_id')->label(self::t('employee'))->options(fn () => EmployeeResource::employeeOptions(false))->searchable()->required(),
            ...EmployeeResource::documentFields(),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('employee:id,name,number,status');
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => self::t($key);
        $days = (int) Hr::setting('document_days', 30);

        return $table
            ->defaultSort('expires_on')
            ->columns([
                TextColumn::make('title')->label($t('document_title'))->searchable()->weight('bold')->description(fn (Document $d) => $d->file_name),
                TextColumn::make('employee.name')->label($t('employee'))->searchable()
                    ->url(fn (Document $d) => EmployeeResource::getUrl('view', ['record' => $d->employee_id])),
                TextColumn::make('expires_on')->label($t('expires_on'))->date()->sortable()->placeholder($t('no_expiry'))->badge()
                    ->color(fn (Document $d) => $d->expired() ? 'danger' : ($d->expiresSoon($days) ? 'warning' : 'gray')),
            ])
            ->filters([
                Filter::make('soon')->label($t('expiring_soon'))
                    ->query(fn (Builder $query) => $query->whereNotNull('expires_on')->whereDate('expires_on', '<=', now()->addDays($days)->toDateString())),
            ])
            ->recordActions([
                Action::make('download')->label($t('download'))->icon('heroicon-o-arrow-down-tray')->color('gray')->iconButton()
                    ->visible(fn (Document $d) => $d->hasFile())
                    ->action(fn (Document $d) => Storage::disk(Document::DISK)->download($d->path, $d->file_name ?: basename($d->path))),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDocuments::route('/')];
    }
}
