<?php

namespace QalamComments\Filament\Resources\Comments;

use App\Filament\Concerns\HasFeatureToggle;
use App\Filament\Support\AdminHubs;
use App\Models\Post;
use App\Plugins\PluginManager;
use App\Themes\ViewData;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use QalamComments\Filament\Resources\Comments\Pages\EditComment;
use QalamComments\Filament\Resources\Comments\Pages\ListComments;
use QalamComments\Models\Comment;
use UnitEnum;

class CommentResource extends Resource
{
    use HasFeatureToggle;

    protected static ?string $model = Comment::class;

    protected static ?string $slug = 'qalam-comments';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 30;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-comments::messages.comments');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-comments::messages.comment_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-comments::messages.comments');
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = Comment::query()->where('status', Comment::PENDING)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('posts.edit_any') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['post', 'parent']);
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-comments::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('name'))->required()->maxLength(80),
                TextInput::make('email')->label($t('email'))->email()->maxLength(160)->extraInputAttributes(['dir' => 'ltr']),
                Textarea::make('body')->label($t('comment'))->required()->rows(6)->maxLength(5000)->columnSpanFull(),
                Select::make('status')->label($t('status'))->options(Comment::statuses())->required()->native(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key, array $r = []) => __('qalam-comments::messages.'.$key, $r);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label($t('author'))->searchable(['name', 'email'])->weight('bold')
                    ->description(fn (Comment $r) => $r->email),
                TextColumn::make('body')->label($t('comment'))->searchable()->wrap()->limit(180)
                    ->description(fn (Comment $r) => $r->parent ? $t('in_reply', ['name' => $r->parent->name]) : null, position: 'above'),
                TextColumn::make('spam_reasons')->label($t('spam_reasons'))->badge()->color('danger')->separator(',')
                    ->state(fn (Comment $r) => $r->status === Comment::SPAM ? $r->spam_reasons : null)
                    ->formatStateUsing(fn (string $state) => self::reasonLabel($state)),
                TextColumn::make('post.title')->label($t('post'))->limit(40)
                    ->url(fn (Comment $r) => $r->post ? ViewData::postUrl($r->post).'#comment-'.$r->id : null, shouldOpenInNewTab: true),
                TextColumn::make('created_at')->label($t('date'))->since()->sortable(),
            ])
            ->recordActions([
                Action::make('approve')->label($t('approve'))->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Comment $r) => $r->status !== Comment::APPROVED)
                    ->action(fn (Comment $r) => $r->update(['status' => Comment::APPROVED])),
                Action::make('unapprove')->label($t('unapprove'))->icon('heroicon-o-eye-slash')->color('gray')
                    ->visible(fn (Comment $r) => $r->status === Comment::APPROVED)
                    ->action(fn (Comment $r) => $r->update(['status' => Comment::PENDING])),
                Action::make('reply')->label($t('admin_reply'))->icon('heroicon-o-arrow-uturn-left')->color('primary')
                    ->visible(fn (Comment $r) => $r->status !== Comment::SPAM && $r->post)
                    ->schema([Textarea::make('body')->label($t('your_reply'))->required()->rows(5)->maxLength(5000)])
                    ->action(function (Comment $r, array $data) use ($t) {
                        $user = auth()->user();
                        $r->update(['status' => Comment::APPROVED]);
                        Comment::query()->create([
                            'post_id' => $r->post_id,
                            'parent_id' => $r->parent_id ?: $r->id,
                            'name' => $user->name,
                            'email' => mb_strtolower((string) $user->email),
                            'body' => trim($data['body']),
                            'status' => Comment::APPROVED,
                            'is_staff' => true,
                        ]);
                        Notification::make()->title($t('replied'))->success()->send();
                    }),
                Action::make('spam')->label($t('mark_spam'))->icon('heroicon-o-no-symbol')->color('danger')
                    ->visible(fn (Comment $r) => $r->status !== Comment::SPAM)
                    ->action(fn (Comment $r) => $r->update(['status' => Comment::SPAM])),
                Action::make('notSpam')->label($t('not_spam'))->icon('heroicon-o-arrow-uturn-up')->color('gray')
                    ->visible(fn (Comment $r) => $r->status === Comment::SPAM)
                    ->action(fn (Comment $r) => $r->update(['status' => Comment::APPROVED, 'spam_reasons' => null])),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ])
            ->toolbarActions([
                BulkAction::make('approveSelected')->label($t('approve'))->icon('heroicon-o-check')->color('success')
                    ->action(fn (Collection $records) => $records->each->update(['status' => Comment::APPROVED]))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('spamSelected')->label($t('mark_spam'))->icon('heroicon-o-no-symbol')->color('danger')
                    ->action(fn (Collection $records) => $records->each->update(['status' => Comment::SPAM]))
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make(),
            ]);
    }

    public static function reasonLabel(string $reason): string
    {
        $key = 'qalam-captcha::messages.reason_'.$reason;
        $label = __($key);

        return $label === $key ? $reason : (string) $label;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListComments::route('/'),
            'edit' => EditComment::route('/{record}/edit'),
        ];
    }

    public static function featureIsOn(): bool
    {
        $plugin = app(PluginManager::class)->instance('qalam-comments');

        return $plugin !== null && ($plugin->enabledFor(Post::TYPE_POST) || $plugin->enabledFor(Post::TYPE_PAGE));
    }

    public static function featureSettingsUrl(): ?string
    {
        return AdminHubs::pluginSettingsUrl('qalam-comments');
    }
}
