<?php

namespace QalamNewsletter\Filament\Resources\Subscribers;

use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use QalamNewsletter\Filament\Resources\Subscribers\Pages\CreateSubscriber;
use QalamNewsletter\Filament\Resources\Subscribers\Pages\EditSubscriber;
use QalamNewsletter\Filament\Resources\Subscribers\Pages\ListSubscribers;
use QalamNewsletter\Models\Subscriber;
use QalamNewsletter\Models\Tag;
use UnitEnum;

class SubscriberResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = Subscriber::class;

    protected static ?string $slug = 'qalam-newsletter/subscribers';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 61;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.sales');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-newsletter::messages.subscribers');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-newsletter::messages.subscriber');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-newsletter::messages.subscribers');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('newsletter.send') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-newsletter::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('email')->label($t('email'))->email()->required()->maxLength(160)->unique(ignoreRecord: true)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('name')->label($t('name'))->maxLength(120),
                Select::make('locale')->label($t('language'))->options(collect(config('qalam.locales'))->map(fn ($l) => $l['name'])->all())->placeholder($t('any_language'))->native(false),
                Select::make('status')->label($t('status'))->options(Subscriber::statuses())->default(Subscriber::ACTIVE)->required()->native(false),
                Select::make('tags')->label($t('tags'))->relationship('tags', 'name')->multiple()->preload()->native(false)->columnSpanFull()
                    ->createOptionForm([TextInput::make('name')->label($t('name'))->required()->maxLength(80)]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-newsletter::messages.'.$key);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('email')->label($t('email'))->searchable()->copyable()->description(fn (Subscriber $r) => $r->name),
                TextColumn::make('status')->label($t('status'))->badge()
                    ->formatStateUsing(fn (string $state) => Subscriber::statuses()[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) { Subscriber::ACTIVE => 'success', Subscriber::PENDING => 'warning', default => 'gray' }),
                TextColumn::make('tags.name')->label($t('tags'))->badge()->color('info')->placeholder('—'),
                TextColumn::make('locale')->label($t('language'))->placeholder('—'),
                TextColumn::make('source')->label($t('source'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label($t('joined'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label($t('status'))->options(Subscriber::statuses()),
                SelectFilter::make('tags')->label($t('tags'))->relationship('tags', 'name')->multiple()->preload(),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([
                BulkAction::make('add_tags')->label($t('add_tags'))->icon('heroicon-o-tag')->color('gray')
                    ->schema([Select::make('tags')->label($t('tags'))->options(fn () => Tag::options())->multiple()->required()->native(false)])
                    ->action(fn (Collection $records, array $data) => $records->each(fn (Subscriber $s) => $s->tags()->syncWithoutDetaching(array_map('intval', $data['tags']))))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('remove_tags')->label($t('remove_tags'))->icon('heroicon-o-x-mark')->color('gray')
                    ->schema([Select::make('tags')->label($t('tags'))->options(fn () => Tag::options())->multiple()->required()->native(false)])
                    ->action(fn (Collection $records, array $data) => $records->each(fn (Subscriber $s) => $s->tags()->detach(array_map('intval', $data['tags']))))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('unsubscribe')->label($t('unsubscribe_selected'))->icon('heroicon-o-user-minus')->color('gray')
                    ->requiresConfirmation()
                    ->action(fn (Collection $records) => $records->each->unsubscribe())
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscribers::route('/'),
            'create' => CreateSubscriber::route('/create'),
            'edit' => EditSubscriber::route('/{record}/edit'),
        ];
    }
}
