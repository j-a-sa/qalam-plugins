<?php

namespace QalamHelpdesk\Filament\Resources\Tickets;

use App\Models\User;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use QalamHelpdesk\Desk;
use QalamHelpdesk\Filament\Resources\Tickets\Pages\ListTickets;
use QalamHelpdesk\Filament\Resources\Tickets\Pages\ViewTicket;
use QalamHelpdesk\Models\Ticket;
use UnitEnum;

class TicketResource extends Resource
{
    protected static ?string $model = Ticket::class;

    protected static ?string $slug = 'qalam-helpdesk';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-lifebuoy';

    protected static ?int $navigationSort = 30;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.sales');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-helpdesk::messages.tickets');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-helpdesk::messages.ticket');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-helpdesk::messages.tickets');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Ticket::query()->where('status', 'open')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('customers.manage') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('assignee:id,name');
    }

    /** People who may answer tickets. */
    public static function agents(): array
    {
        return User::query()->orderBy('name')->get(['id', 'name'])->filter(fn (User $u) => $u->can('customers.manage'))->pluck('name', 'id')->all();
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-helpdesk::messages.'.$key);

        return $table
            ->defaultSort('last_reply_at', 'desc')
            ->columns([
                TextColumn::make('subject')->label($t('subject'))->searchable(['subject', 'reference', 'email', 'name'])->weight('bold')->limit(60)
                    ->description(fn (Ticket $r) => $r->reference.' · '.$r->name),
                TextColumn::make('status')->label($t('status'))->badge()->formatStateUsing(fn ($state) => $t('status_'.$state))
                    ->color(fn ($state) => match ($state) { 'open' => 'warning', 'answered' => 'info', default => 'gray' }),
                SelectColumn::make('priority')->label($t('priority'))->options(Ticket::priorities())->selectablePlaceholder(false),
                TextColumn::make('category')->label($t('category'))->placeholder('—')->toggleable(),
                TextColumn::make('assignee.name')->label($t('assigned'))->placeholder('—')->toggleable(),
                TextColumn::make('last_reply_at')->label($t('last_activity'))->formatStateUsing(fn ($state) => qalam_admin_date($state))->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label($t('status'))->options(Ticket::statuses())->default('open'),
                SelectFilter::make('priority')->label($t('priority'))->options(Ticket::priorities()),
                SelectFilter::make('category')->label($t('category'))->options(fn () => array_combine(Desk::categories(), Desk::categories()) ?: []),
                SelectFilter::make('assigned_to')->label($t('assigned'))->options(fn () => self::agents()),
            ])
            ->recordActions([ViewAction::make()])
            ->toolbarActions([
                BulkAction::make('close')->label($t('close_selected'))->icon('heroicon-o-check-circle')->requiresConfirmation()
                    ->action(fn (Collection $records) => $records->each(fn (Ticket $t) => $t->forceFill(['status' => 'closed'])->save())),
                DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTickets::route('/'),
            'view' => ViewTicket::route('/{record}'),
        ];
    }
}
