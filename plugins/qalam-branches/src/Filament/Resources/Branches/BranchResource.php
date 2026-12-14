<?php

namespace QalamBranches\Filament\Resources\Branches;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use QalamBranches\Filament\Resources\Branches\Pages\CreateBranch;
use QalamBranches\Filament\Resources\Branches\Pages\EditBranch;
use QalamBranches\Filament\Resources\Branches\Pages\ListBranches;
use QalamBranches\Models\Branch;
use UnitEnum;

class BranchResource extends Resource
{
    protected static ?string $model = Branch::class;

    protected static ?string $slug = 'qalam-branches';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    protected static ?int $navigationSort = 44;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-branches::messages.nav');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-branches::messages.branch');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-branches::messages.nav');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('pages.manage') ?? false;
    }

    public static function hoursRow(string $day): Grid
    {
        $t = fn (string $key) => __('qalam-branches::messages.'.$key);
        $time = fn (string $field, string $label) => TextInput::make('hours.'.$day.'.'.$field)->label($label)->type('time')->regex('/^([01]\d|2[0-3]):[0-5]\d$/')->extraInputAttributes(['dir' => 'ltr'])
            ->visible(fn (Get $get) => (bool) $get('hours.'.$day.'.open'));

        return Grid::make(['default' => 2, 'md' => 5])->schema([
            Toggle::make('hours.'.$day.'.open')->label($t('day_'.$day))->live()->inline(false),
            $time('from', $t('from')),
            $time('to', $t('to')),
            $time('from2', $t('from2')),
            $time('to2', $t('to2')),
        ]);
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-branches::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('branch_name'))->required()->maxLength(160),
                TextInput::make('city')->label($t('city'))->required()->maxLength(80)->datalist(fn () => Branch::query()->distinct()->orderBy('city')->pluck('city')->all()),
                TextInput::make('district')->label($t('district'))->maxLength(120),
                TextInput::make('address')->label($t('address'))->maxLength(300),
                TextInput::make('postal_code')->label($t('postal_code'))->maxLength(10)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('phone')->label($t('phone'))->tel()->maxLength(30)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('whatsapp')->label($t('whatsapp_number'))->tel()->maxLength(30)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('email')->label($t('email'))->email()->maxLength(160),
                TextInput::make('slug')->label($t('slug'))->maxLength(180)->extraInputAttributes(['dir' => 'ltr']),
                FileUpload::make('image')->label($t('image'))->image()->disk('uploads')->directory('branches')->visibility('public')->maxSize(4096),
            ]),
            Section::make($t('location'))->description($t('location_help'))->columns(2)->columnSpanFull()->schema([
                TextInput::make('lat')->label($t('lat'))->numeric()->minValue(-90)->maxValue(90)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('lng')->label($t('lng'))->numeric()->minValue(-180)->maxValue(180)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('map_url')->label($t('map_url'))->url()->maxLength(1000)->extraInputAttributes(['dir' => 'ltr'])->columnSpanFull(),
            ]),
            Section::make($t('hours'))->key('hours-section')->description($t('hours_help'))->columnSpanFull()
                ->afterHeader([
                    Action::make('same_hours')->label($t('same_hours'))->icon('heroicon-o-document-duplicate')->link()
                        ->action(function (Get $get, Set $set) {
                            $first = collect(Branch::DAYS)->first(fn (string $day) => (bool) $get('hours.'.$day.'.open'));

                            if ($first === null) {
                                return;
                            }

                            foreach (Branch::DAYS as $day) {
                                foreach (['open', 'from', 'to', 'from2', 'to2'] as $field) {
                                    $set('hours.'.$day.'.'.$field, $get('hours.'.$first.'.'.$field));
                                }
                            }
                        }),
                ])
                ->schema([
                    ...array_map(fn (string $day) => self::hoursRow($day), Branch::DAYS),
                    TextInput::make('hours_note')->label($t('hours_note'))->helperText($t('hours_note_help'))->maxLength(200),
                ]),
            Section::make()->columns(2)->columnSpanFull()->schema([
                Toggle::make('is_active')->label($t('active'))->default(true)->inline(false),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-branches::messages.'.$key);

        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->label($t('branch_name'))->searchable()->weight('bold')->description(fn (Branch $r) => $r->address),
                TextColumn::make('city')->label($t('city'))->searchable()->sortable(),
                TextColumn::make('phone')->label($t('phone'))->placeholder('—'),
                TextColumn::make('status')->label($t('now'))->badge()->state(fn (Branch $r) => $r->statusText() ?? $t('no_hours'))
                    ->color(fn (Branch $r) => match ($r->statusAt()['open'] ?? null) { true => 'success', false => 'danger', default => 'gray' }),
                ToggleColumn::make('is_active')->label($t('active')),
            ])
            ->filters([SelectFilter::make('city')->label($t('city'))->options(fn () => array_combine(Branch::cities(), Branch::cities()) ?: [])])
            ->recordActions([
                Action::make('open')->label($t('open_branch'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->iconButton()
                    ->url(fn (Branch $r) => $r->url(), shouldOpenInNewTab: true)->visible(fn (Branch $r) => $r->is_active),
                EditAction::make(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBranches::route('/'),
            'create' => CreateBranch::route('/create'),
            'edit' => EditBranch::route('/{record}/edit'),
        ];
    }
}
