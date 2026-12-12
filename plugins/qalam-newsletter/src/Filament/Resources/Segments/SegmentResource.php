<?php

namespace QalamNewsletter\Filament\Resources\Segments;

use App\Filament\Concerns\InAdminHub;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamNewsletter\Filament\Resources\Segments\Pages\CreateSegment;
use QalamNewsletter\Filament\Resources\Segments\Pages\EditSegment;
use QalamNewsletter\Filament\Resources\Segments\Pages\ListSegments;
use QalamNewsletter\Filament\Resources\Subscribers\SubscriberResource;
use QalamNewsletter\Models\Segment;
use QalamNewsletter\Models\Subscriber;
use QalamNewsletter\Models\Tag;
use UnitEnum;

class SegmentResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = Segment::class;

    protected static ?string $slug = 'qalam-newsletter/segments';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-funnel';

    protected static ?int $navigationSort = 63;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.sales');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-newsletter::messages.segments');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-newsletter::messages.segment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-newsletter::messages.segments');
    }

    public static function canViewAny(): bool
    {
        return SubscriberResource::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key, array $r = []) => __('qalam-newsletter::messages.'.$key, $r);
        $is = fn (string ...$types) => fn (Get $get) => in_array($get('type'), $types, true);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('name'))->required()->maxLength(120),
                Radio::make('match')->label($t('match'))->options(Segment::matchOptions())->default(Segment::ALL)->required()->inline()->live(),
                Repeater::make('rules')->label($t('rules'))->columnSpanFull()->live()->defaultItems(1)->addActionLabel($t('add_rule'))->columns(2)
                    ->schema([
                        Select::make('type')->label($t('rule'))->options(Segment::ruleOptions())->required()->live()->native(false),
                        Select::make('tag')->label($t('tag'))->options(fn () => Tag::options())->required()->live()->native(false)->visible($is('has_tag', 'not_tag')),
                        DatePicker::make('date')->label($t('date'))->required()->live()->native(false)->visible($is('before', 'after')),
                        Select::make('locale')->label($t('language'))->options(fn () => collect(config('qalam.locales'))->map(fn ($l) => $l['name'])->all())->required()->live()->native(false)->visible($is('locale')),
                        Select::make('status')->label($t('status'))->options(Subscriber::statuses())->required()->live()->native(false)->visible($is('status')),
                        TextInput::make('source')->label($t('source'))->helperText($t('source_help'))->required()->maxLength(120)->live(onBlur: true)->visible($is('source')),
                    ]),
                TextEntry::make('matching')->label($t('matching'))->columnSpanFull()->weight('bold')
                    ->state(fn (Get $get) => $t('matching_count', [
                        'count' => Segment::matching($get('match'), (array) $get('rules'))->count(),
                        'active' => Segment::matching($get('match'), (array) $get('rules'))->active()->count(),
                    ])),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-newsletter::messages.'.$key);

        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label($t('name'))->searchable()->sortable()->weight('bold'),
                TextColumn::make('match')->label($t('match'))->formatStateUsing(fn (?string $state) => Segment::matchOptions()[$state] ?? $state),
                TextColumn::make('matching')->label($t('confirmed_subscribers'))->state(fn (Segment $r) => $r->subscribers()->active()->count()),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSegments::route('/'),
            'create' => CreateSegment::route('/create'),
            'edit' => EditSegment::route('/{record}/edit'),
        ];
    }
}
