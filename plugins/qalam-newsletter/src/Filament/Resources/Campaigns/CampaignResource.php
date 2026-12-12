<?php

namespace QalamNewsletter\Filament\Resources\Campaigns;

use App\Filament\Concerns\InAdminHub;
use App\Plugins\PluginManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamNewsletter\Filament\Resources\Campaigns\Pages\CreateCampaign;
use QalamNewsletter\Filament\Resources\Campaigns\Pages\EditCampaign;
use QalamNewsletter\Filament\Resources\Campaigns\Pages\ListCampaigns;
use QalamNewsletter\Filament\Resources\Subscribers\SubscriberResource;
use QalamNewsletter\Mailer;
use QalamNewsletter\Models\Campaign;
use QalamNewsletter\Models\Segment;
use QalamNewsletter\Models\Subscriber;
use QalamNewsletter\Models\Tag;
use QalamNewsletter\Sender;
use QalamNewsletter\Templates;
use QalamNewsletter\Tracking;
use Throwable;
use UnitEnum;

class CampaignResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = Campaign::class;

    protected static ?string $slug = 'qalam-newsletter/campaigns';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?int $navigationSort = 60;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.sales');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-newsletter::messages.campaigns');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-newsletter::messages.campaign');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-newsletter::messages.campaigns');
    }

    public static function canViewAny(): bool
    {
        return SubscriberResource::canViewAny();
    }

    public static function canEdit($record): bool
    {
        return static::canViewAny() && $record->isEditable();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key, array $r = []) => __('qalam-newsletter::messages.'.$key, $r);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('subject')->label($t('subject'))->required()->maxLength(200),
                Select::make('locale')->label($t('language'))->options(collect(config('qalam.locales'))->map(fn ($l) => $l['name'])->all())->placeholder($t('any_language'))->helperText($t('audience_help'))->native(false)->live(),
                Radio::make('audience_type')->label($t('audience'))->options(Campaign::audiences())->default(Campaign::TO_ALL)->required()->inline()->live()->columnSpanFull(),
                Select::make('tag_ids')->label($t('tags'))->helperText($t('audience_tags_help'))->options(fn () => Tag::options())->multiple()->native(false)->live()
                    ->required(fn (Get $get) => $get('audience_type') === Campaign::TO_TAGS)->visible(fn (Get $get) => $get('audience_type') === Campaign::TO_TAGS),
                Select::make('segment_id')->label($t('segment'))->options(fn () => Segment::query()->orderBy('name')->pluck('name', 'id')->all())->native(false)->live()
                    ->required(fn (Get $get) => $get('audience_type') === Campaign::TO_SEGMENT)->visible(fn (Get $get) => $get('audience_type') === Campaign::TO_SEGMENT),
                TextEntry::make('recipients_preview')->label($t('recipients'))->weight('bold')->columnSpanFull()
                    ->state(fn (Get $get) => $t('recipients_count', ['count' => (new Campaign([
                        'locale' => $get('locale') ?: null,
                        'audience_type' => $get('audience_type') ?: Campaign::TO_ALL,
                        'tag_ids' => (array) $get('tag_ids'),
                        'segment_id' => $get('segment_id') ?: null,
                    ]))->audience()->count()])),
                TextInput::make('preheader')->label($t('preheader'))->helperText($t('preheader_help'))->maxLength(200),
                Select::make('template')->label($t('template'))->helperText($t('template_help'))->options(Templates::options())->default(Templates::BRANDED)->required()->native(false),
                RichEditor::make('body')->label($t('body'))->helperText($t('body_help'))->required()
                    ->fileAttachmentsDisk('uploads')
                    ->fileAttachmentsDirectory('newsletter')
                    ->fileAttachmentsVisibility('public')
                    ->toolbarButtons([
                        ['bold', 'italic', 'underline', 'link'],
                        ['h2', 'h3'],
                        ['alignStart', 'alignCenter', 'alignEnd'],
                        ['blockquote', 'bulletList', 'orderedList', 'horizontalRule'],
                        ['attachFiles'],
                        ['undo', 'redo'],
                    ])
                    ->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $t = fn (string $key, array $r = []) => __('qalam-newsletter::messages.'.$key, $r);
        $plugin = fn () => app(PluginManager::class)->instance('qalam-newsletter');

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('subject')->label($t('subject'))->searchable()->weight('bold')->limit(60),
                TextColumn::make('status')->label($t('status'))->badge()
                    ->formatStateUsing(fn (string $state) => Campaign::statuses()[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) { Campaign::SENT => 'success', Campaign::SENDING => 'info', Campaign::SCHEDULED => 'warning', default => 'gray' })
                    ->description(fn (Campaign $r) => $r->status === Campaign::SCHEDULED ? qalam_admin_date($r->scheduled_at) : null),
                TextColumn::make('progress')->label($t('progress'))->state(fn (Campaign $r) => $r->progress())
                    ->description(fn (Campaign $r) => $r->failed_count > 0 ? $t('failed', ['count' => $r->failed_count]) : null),
                TextColumn::make('audience_type')->label($t('audience'))->state(fn (Campaign $r) => $r->audienceLabel())->description(fn (Campaign $r) => $r->locale),
                TextColumn::make('rates')->label($t('opens_clicks'))->state(fn (Campaign $r) => Tracking::summary(Tracking::CAMPAIGN, (int) $r->id, (int) $r->sent_count)),
                TextColumn::make('sent_at')->label($t('sent_at'))->since()->placeholder('—'),
            ])
            ->recordActions([
                Action::make('preview')->label($t('preview'))->icon('heroicon-o-eye')->color('gray')->iconButton()
                    ->modalHeading(fn (Campaign $r) => $r->subject)->modalSubmitAction(false)->modalCancelActionLabel($t('close'))->modalWidth('4xl')
                    ->modalContent(fn (Campaign $r) => view('qalam-newsletter::preview', ['emails' => [['title' => '', 'html' => (new Mailer($plugin()))->campaignHtml($r, self::sample())]]])),
                Action::make('test')->label($t('send_test'))->icon('heroicon-o-beaker')->color('gray')
                    ->schema([TextInput::make('email')->label($t('test_email'))->email()->required()->default(fn () => auth()->user()?->email)])
                    ->action(function (Campaign $r, array $data) use ($t, $plugin) {
                        $email = mb_strtolower($data['email']);
                        $subscriber = Subscriber::query()->where('email', $email)->first() ?? new Subscriber(['email' => $email, 'name' => auth()->user()?->name, 'token' => str_repeat('0', 48)]);

                        try {
                            (new Mailer($plugin()))->campaign($r, $subscriber);
                            Notification::make()->title($t('test_sent'))->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($t('test_failed'))->body($e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('send')->label($t('send_now'))->icon('heroicon-o-paper-airplane')->color('success')
                    ->visible(fn (Campaign $r) => $r->isEditable())
                    ->requiresConfirmation()
                    ->modalDescription(fn (Campaign $r) => $t('send_confirm', ['count' => $r->audience()->count(), 'rate' => max(1, (int) $plugin()->setting('per_minute', 5))]))
                    ->action(function (Campaign $r) use ($t, $plugin) {
                        (new Sender($plugin()))->start($r);
                        Notification::make()->title($t('sending_started'))->success()->send();
                    }),
                Action::make('schedule')->label($t('schedule'))->icon('heroicon-o-clock')->color('warning')
                    ->visible(fn (Campaign $r) => $r->isEditable())
                    ->modalDescription(fn (Campaign $r) => $t('recipients_count', ['count' => $r->audience()->count()]))
                    ->schema([DateTimePicker::make('scheduled_at')->label($t('send_at'))->required()->minDate(now())->seconds(false)->native(false)])
                    ->fillForm(fn (Campaign $r) => ['scheduled_at' => $r->scheduled_at])
                    ->action(fn (Campaign $r, array $data) => $r->update(['status' => Campaign::SCHEDULED, 'scheduled_at' => $data['scheduled_at']])),
                Action::make('unschedule')->label($t('unschedule'))->icon('heroicon-o-x-mark')->color('gray')
                    ->visible(fn (Campaign $r) => $r->status === Campaign::SCHEDULED)
                    ->action(fn (Campaign $r) => $r->update(['status' => Campaign::DRAFT, 'scheduled_at' => null])),
                Action::make('stop')->label($t('stop'))->icon('heroicon-o-stop')->color('danger')
                    ->visible(fn (Campaign $r) => $r->status === Campaign::SENDING)
                    ->requiresConfirmation()
                    ->action(fn (Campaign $r) => $r->update(['status' => Campaign::SENT, 'sent_at' => now()])),
                ReplicateAction::make()->label($t('duplicate'))->iconButton()
                    ->excludeAttributes(['status', 'scheduled_at', 'started_at', 'sent_at', 'recipients', 'sent_count', 'failed_count'])
                    ->beforeReplicaSaved(fn (Campaign $replica) => $replica->fill(['status' => Campaign::DRAFT, 'subject' => $replica->subject])),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton()->visible(fn (Campaign $r) => $r->status !== Campaign::SENDING),
            ]);
    }

    /** A stand-in reader for previews: never saved, so nothing is tracked. */
    public static function sample(): Subscriber
    {
        return new Subscriber(['email' => (string) (auth()->user()?->email ?? 'reader@example.com'), 'name' => auth()->user()?->name, 'token' => str_repeat('0', 48)]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCampaigns::route('/'),
            'create' => CreateCampaign::route('/create'),
            'edit' => EditCampaign::route('/{record}/edit'),
        ];
    }
}
