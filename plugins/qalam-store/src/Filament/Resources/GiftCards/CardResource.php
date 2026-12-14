<?php

namespace QalamStore\Filament\Resources\GiftCards;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use QalamStore\Filament\Resources\GiftCards\Pages\ListCards;
use QalamStore\Filament\Resources\GiftCards\RelationManagers\EntriesRelationManager;
use QalamStore\Giftcards\Card;
use QalamStore\Giftcards\Feature;
use QalamStore\Support\Money;
use RuntimeException;
use UnitEnum;

class CardResource extends Resource
{
    protected static ?string $model = Card::class;

    protected static ?string $slug = 'qalam-store-gift-cards';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-gift';

    protected static ?int $navigationSort = 36;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.sales');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-store::giftcards.nav');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-store::giftcards.card');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-store::giftcards.nav');
    }

    public static function canViewAny(): bool
    {
        return \QalamStore\Giftcards\Feature::enabled() && (auth()->user()?->can('sales.manage') ?? false);
    }

    public static function canView($record): bool
    {
        return self::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function issueAction(): Action
    {
        $t = fn (string $key, array $r = []) => __('qalam-store::giftcards.'.$key, $r);

        return Action::make('issue')->label($t('issue'))->icon('heroicon-o-plus')
            ->schema([
                Select::make('kind')->label($t('kind'))->options(['gift' => $t('kind_gift'), 'credit' => $t('kind_credit')])->default('gift')->required()->live()->native(false),
                TextInput::make('email')->label($t('email'))->email()->maxLength(160)->required(fn ($get) => $get('kind') === 'credit')->helperText($t('email_help')),
                TextInput::make('recipient_name')->label($t('to_name'))->maxLength(120),
                TextInput::make('amount')->label($t('amount'))->numeric()->minValue(1)->maxValue(100000)->required()->suffix(\App\Core\Business\Currency::code()),
                DatePicker::make('expires_at')->label($t('expires'))->minDate(now()->addDay())->visible(fn ($get) => $get('kind') === 'gift'),
                Textarea::make('message')->label($t('gift_message'))->maxLength(500)->rows(2),
                Toggle::make('send')->label($t('send_now'))->default(true),
            ])
            ->action(function (array $data) use ($t) {
                abort_unless(auth()->user()?->can('sales.manage'), 403);
                $amount = Money::fromInput($data['amount']);
                $email = filled($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : null;

                if ($data['kind'] === 'credit' && ($existing = Card::creditFor($email))) {
                    Card::move($existing->id, $amount, 'adjust', null, $t('note_added'), auth()->id());
                    Notification::make()->success()->title($t('credit_added', ['email' => $email]))->send();

                    return;
                }

                $card = DB::transaction(function () use ($data, $amount, $email) {
                    $card = Card::issue(['kind' => $data['kind'], 'email' => $email, 'recipient_name' => $data['recipient_name'] ?? null, 'message' => $data['message'] ?? null,
                        'sender_name' => \App\Core\Settings\SiteIdentity::title(), 'initial' => $amount, 'delivered_at' => now(),
                        'expires_at' => $data['kind'] === 'gift' && filled($data['expires_at'] ?? null) ? \Illuminate\Support\Carbon::parse($data['expires_at'])->endOfDay() : null]);
                    Card::move($card->id, $amount, 'issue', null, null, auth()->id());

                    return $card->fresh();
                });

                $sent = ($data['send'] ?? false) && Feature::send($card);
                Notification::make()->success()->title($t('issued', ['card' => $card->masked()]))->body($sent ? $t('sent_to', ['email' => $card->email]) : null)->send();
            });
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key, array $r = []) => __('qalam-store::giftcards.'.$key, $r);

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('last4')->label($t('card'))->formatStateUsing(fn (Card $r) => $r->masked())->searchable()->fontFamily('mono'),
                TextColumn::make('kind')->label($t('kind'))->badge()->formatStateUsing(fn (string $state) => $t('kind_'.$state))->color(fn (string $state) => $state === 'credit' ? 'info' : 'success'),
                TextColumn::make('email')->label($t('email'))->searchable()->placeholder('—'),
                TextColumn::make('balance')->label($t('balance'))->formatStateUsing(fn ($state) => Money::format((int) $state))->sortable(),
                TextColumn::make('initial')->label($t('initial'))->formatStateUsing(fn ($state) => Money::format((int) $state))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('state')->label($t('state'))->badge()->state(fn (Card $r) => $r->delivered_at === null ? $t('awaiting_payment') : ($r->problem() ? $t($r->problem()) : $t('usable')))
                    ->color(fn (Card $r) => $r->delivered_at !== null && $r->problem() === null ? 'success' : 'gray'),
                TextColumn::make('expires_at')->label($t('expires'))->date()->placeholder('—')->sortable(),
                TextColumn::make('created_at')->label($t('created'))->date()->sortable(),
            ])
            ->filters([SelectFilter::make('kind')->label($t('kind'))->options(['gift' => $t('kind_gift'), 'credit' => $t('kind_credit')])])
            ->recordActions([
                Action::make('adjust')->label($t('adjust'))->icon('heroicon-o-adjustments-horizontal')
                    ->schema([
                        TextInput::make('amount')->label($t('adjust_amount'))->numeric()->required()->minValue(-100000)->maxValue(100000)->helperText($t('adjust_help')),
                        TextInput::make('note')->label($t('reason'))->required()->maxLength(300),
                    ])
                    ->action(function (Card $record, array $data) use ($t) {
                        abort_unless(auth()->user()?->can('sales.manage'), 403);
                        $amount = (int) round(((float) $data['amount']) * 100);

                        try {
                            Card::move($record->id, $amount, 'adjust', null, $data['note'], auth()->id());
                        } catch (RuntimeException) {
                            Notification::make()->danger()->title($t('below_zero'))->send();

                            return;
                        }

                        Notification::make()->success()->title($t('adjusted', ['balance' => Money::format($record->fresh()->balance)]))->send();
                    }),
                Action::make('active')->label(fn (Card $r) => $r->is_active ? $t('disable') : $t('enable'))->icon('heroicon-o-no-symbol')->color('gray')
                    ->visible(fn (Card $r) => $r->delivered_at !== null)->requiresConfirmation()
                    ->action(function (Card $record) {
                        abort_unless(auth()->user()?->can('sales.manage'), 403);
                        $record->forceFill(['is_active' => ! $record->is_active])->save();
                    }),
                Action::make('resend')->label($t('resend'))->icon('heroicon-o-envelope')->color('gray')
                    ->visible(fn (Card $r) => $r->delivered_at !== null && filled($r->email))->requiresConfirmation()
                    ->action(function (Card $record) use ($t) {
                        abort_unless(auth()->user()?->can('sales.manage'), 403);
                        Feature::send($record) ? Notification::make()->success()->title($t('sent_to', ['email' => $record->email]))->send() : Notification::make()->danger()->title($t('send_failed'))->send();
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [EntriesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCards::route('/'),
            'view' => Pages\ViewCard::route('/{record}'),
        ];
    }
}
