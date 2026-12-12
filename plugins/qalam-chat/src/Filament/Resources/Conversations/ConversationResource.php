<?php

namespace QalamChat\Filament\Resources\Conversations;

use App\Filament\Concerns\HasFeatureToggle;
use App\Filament\Concerns\InAdminHub;
use App\Plugins\PluginManager;
use BackedEnum;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use QalamChat\Filament\ChatSettingsPage;
use QalamChat\Filament\Resources\Conversations\Pages\ListConversations;
use QalamChat\Filament\Resources\Conversations\Pages\ViewConversation;
use QalamChat\Models\Conversation;
use UnitEnum;

class ConversationResource extends Resource
{
    use InAdminHub;
    use HasFeatureToggle;

    protected static ?string $model = Conversation::class;

    protected static ?string $slug = 'qalam-chat';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-bottom-center-text';

    protected static ?int $navigationSort = 31;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-chat::messages.conversations');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-chat::messages.conversation');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-chat::messages.conversations');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Conversation::query()->where('status', 'waiting')->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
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
        return parent::getEloquentQuery()->withCount('messages')->addSelect(['first_question' => \QalamChat\Models\Message::query()->select('body')->whereColumn('conversation_id', 'qalam_chat_conversations.id')->where('role', 'visitor')->orderBy('id')->limit(1)]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-chat::messages.'.$key);

        return $table
            ->defaultSort('last_message_at', 'desc')
            ->poll('30s')
            ->columns([
                TextColumn::make('first_question')->label($t('question'))->limit(70)->wrap()->description(fn (Conversation $r) => trim($r->name.' '.$r->contact) ?: null),
                TextColumn::make('status')->label($t('status'))->badge()->formatStateUsing(fn ($state) => Conversation::statuses()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) { 'waiting' => 'danger', 'answered' => 'success', default => 'gray' }),
                TextColumn::make('messages_count')->label($t('messages'))->numeric(),
                TextColumn::make('last_message_at')->label($t('last'))->since()->sortable(),
            ])
            ->filters([SelectFilter::make('status')->label($t('status'))->options(Conversation::statuses())])
            ->recordActions([ViewAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListConversations::route('/'),
            'view' => ViewConversation::route('/{record}'),
        ];
    }

    public static function featureIsOn(): bool
    {
        return (bool) app(PluginManager::class)->instance('qalam-chat')?->setting('enabled', true);
    }

    public static function featureSettingsUrl(): ?string
    {
        return ChatSettingsPage::canAccess() ? ChatSettingsPage::getUrl() : null;
    }
}
