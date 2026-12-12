<?php

namespace QalamMemberships\Filament\Resources\Members;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Support\Facades\RateLimiter;
use QalamMemberships\Accounts;
use Filament\Tables\Table;
use QalamMemberships\Filament\Resources\Members\Pages\CreateMember;
use QalamMemberships\Filament\Resources\Members\Pages\EditMember;
use QalamMemberships\Filament\Resources\Members\Pages\ListMembers;
use QalamMemberships\Models\Member;
use QalamMemberships\Models\Plan;
use UnitEnum;

class MemberResource extends Resource
{
    protected static ?string $model = Member::class;

    protected static ?string $slug = 'qalam-memberships/members';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 60;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.memberships');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-memberships::messages.members');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-memberships::messages.member');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-memberships::messages.members');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Member::query()->where(fn ($q) => $q->where('status', 'pending')->orWhereNotNull('requested_plan_id'))->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('users.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-memberships::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('name'))->required()->maxLength(120),
                TextInput::make('email')->label($t('email'))->email()->required()->maxLength(160)->unique(ignoreRecord: true)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('phone')->label($t('phone'))->maxLength(25)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('password')->label($t('password'))->password()->revealable()->minLength(8)->maxLength(200)
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn ($state) => filled($state))
                    ->helperText(fn (string $operation) => $operation === 'edit' ? $t('password_keep') : null),
                Select::make('plan_id')->label($t('plan'))->options(fn () => Plan::query()->orderBy('sort')->pluck('name', 'id')->all())->native(false),
                Select::make('status')->label($t('status'))->options(Member::statuses())->default('active')->required()->native(false),
                DateTimePicker::make('expires_at')->label($t('expires'))->helperText($t('expires_help'))->seconds(false)->native(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-memberships::messages.'.$key);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label($t('name'))->searchable(['name', 'email', 'phone'])->weight('bold')->description(fn (Member $r) => $r->email.($r->isVerified() ? '' : ' · '.$t('unconfirmed'))),
                TextColumn::make('plan.name')->label($t('plan'))->placeholder('—')
                    ->description(fn (Member $r) => $r->requested_plan_id ? $t('pending_request').': '.($r->requestedPlan?->name ?? '—') : null),
                TextColumn::make('status')->label($t('status'))->badge()->formatStateUsing(fn ($state) => Member::statuses()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'active' => 'success', 'pending' => 'warning', default => 'danger' }),
                TextColumn::make('expires_at')->label($t('expires'))->date()->placeholder($t('never'))->sortable(),
                TextColumn::make('created_at')->label($t('joined'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label($t('status'))->options(Member::statuses()),
                SelectFilter::make('plan_id')->label($t('plan'))->relationship('plan', 'name'),
                TernaryFilter::make('email_verified_at')->label($t('email_confirmed'))->nullable(),
            ])
            ->recordActions([
                Action::make('approve_request')->label($t('approve_request'))->icon('heroicon-o-check-badge')->color('success')
                    ->visible(fn (Member $r) => $r->requested_plan_id !== null)
                    ->modalDescription(fn (Member $r) => $t('pending_request').': '.($r->requestedPlan?->name ?? '—'))
                    ->requiresConfirmation()
                    // Bind the plan shown in the confirmation: if the member changes the
                    // request while the modal is open, nothing is approved.
                    ->schema([Hidden::make('plan_id')->default(fn (Member $r) => $r->requested_plan_id)])
                    ->action(function (Member $r, array $data) use ($t) {
                        $expected = (int) ($data['plan_id'] ?? 0);

                        if ($expected <= 0 || ! $r->approveRequest($expected)) {
                            Notification::make()->title($t('request_changed'))->warning()->send();

                            return;
                        }

                        Notification::make()->title($t('activated'))->success()->send();
                    }),
                Action::make('reject_request')->label($t('reject_request'))->icon('heroicon-o-x-circle')->color('gray')
                    ->visible(fn (Member $r) => $r->requested_plan_id !== null)
                    ->requiresConfirmation()
                    ->action(fn (Member $r) => $r->forceFill(['requested_plan_id' => null])->save()),
                Action::make('activate')->label($t('activate'))->icon('heroicon-o-check-circle')->color('success')
                    ->visible(fn (Member $r) => ! $r->isActive())
                    ->schema([Select::make('plan_id')->label($t('plan'))->options(fn () => Plan::query()->orderBy('sort')->pluck('name', 'id')->all())->default(fn (Member $r) => $r->plan_id)->required()->native(false)])
                    ->action(function (Member $r, array $data) use ($t) {
                        $r->forceFill(['requested_plan_id' => null]);
                        $r->activate(Plan::query()->find($data['plan_id']));
                        Notification::make()->title($t('activated'))->success()->send();
                    }),
                Action::make('extend')->label($t('extend'))->icon('heroicon-o-arrow-path')->color('gray')
                    ->visible(fn (Member $r) => $r->isActive() && $r->expires_at !== null && $r->plan !== null)
                    ->requiresConfirmation()
                    ->action(fn (Member $r) => $r->activate()),
                Action::make('suspend')->label($t('suspend'))->icon('heroicon-o-no-symbol')->color('danger')
                    ->visible(fn (Member $r) => $r->status !== 'suspended')
                    ->requiresConfirmation()
                    // Suspending also drops a pending plan request, so approving it later cannot lift the suspension.
                    ->action(fn (Member $r) => $r->forceFill(['status' => 'suspended', 'requested_plan_id' => null])->save()),
                Action::make('confirm_email')->label($t('confirm_email'))->icon('heroicon-o-envelope-open')->color('gray')
                    ->visible(fn (Member $r) => ! $r->isVerified())
                    ->requiresConfirmation()
                    ->modalDescription($t('confirm_email_help'))
                    ->action(function (Member $r) use ($t) {
                        $r->forceFill(['email_verified_at' => now()])->save();
                        Notification::make()->title($t('email_confirmed_done'))->success()->send();
                    }),
                Action::make('resend_confirmation')->label($t('resend_confirmation'))->icon('heroicon-o-paper-airplane')->color('gray')
                    ->visible(fn (Member $r) => ! $r->isVerified() && Accounts::mailReady())
                    ->action(function (Member $r) use ($t) {
                        $key = 'qalam-members-verify:'.$r->id;

                        if (RateLimiter::tooManyAttempts($key, 1)) {
                            Notification::make()->title($t('resend_wait'))->warning()->send();

                            return;
                        }

                        RateLimiter::hit($key, 120);
                        $r->sendVerification();
                        Notification::make()->title($t('resend_done'))->success()->send();
                    }),
                EditAction::make()->iconButton(),
            ])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMembers::route('/'),
            'create' => CreateMember::route('/create'),
            'edit' => EditMember::route('/{record}/edit'),
        ];
    }
}
