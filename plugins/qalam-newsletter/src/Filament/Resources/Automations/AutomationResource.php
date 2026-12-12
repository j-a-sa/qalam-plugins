<?php

namespace QalamNewsletter\Filament\Resources\Automations;

use App\Filament\Concerns\InAdminHub;
use App\Plugins\PluginManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use QalamNewsletter\Filament\Resources\Automations\Pages\CreateAutomation;
use QalamNewsletter\Filament\Resources\Automations\Pages\EditAutomation;
use QalamNewsletter\Filament\Resources\Automations\Pages\ListAutomations;
use QalamNewsletter\Filament\Resources\Campaigns\CampaignResource;
use QalamNewsletter\Filament\Resources\Subscribers\SubscriberResource;
use QalamNewsletter\Mailer;
use QalamNewsletter\Models\Automation;
use QalamNewsletter\Models\AutomationRun;
use QalamNewsletter\Models\AutomationStep;
use QalamNewsletter\Models\Tag;
use QalamNewsletter\Templates;
use UnitEnum;

class AutomationResource extends Resource
{
    use InAdminHub;

    protected static ?string $model = Automation::class;

    protected static ?string $slug = 'qalam-newsletter/automations';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static ?int $navigationSort = 60;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.sales');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-newsletter::messages.automations');
    }

    public static function getModelLabel(): string
    {
        return __('qalam-newsletter::messages.automation');
    }

    public static function getPluralModelLabel(): string
    {
        return __('qalam-newsletter::messages.automations');
    }

    public static function canViewAny(): bool
    {
        return SubscriberResource::canViewAny();
    }

    public static function form(Schema $schema): Schema
    {
        $t = fn (string $key, array $r = []) => __('qalam-newsletter::messages.'.$key, $r);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label($t('name'))->required()->maxLength(120),
                Radio::make('status')->label($t('status'))->options(Automation::statuses())->default(Automation::ACTIVE)->required()->inline(),
                Radio::make('trigger')->label($t('trigger'))->options(Automation::triggers())->default(Automation::ON_CONFIRMED)->required()->live()->columnSpanFull()
                    ->helperText($t('trigger_help')),
                Select::make('tag_ids')->label($t('tags'))->options(fn () => Tag::options())->multiple()->native(false)
                    ->helperText(fn (Get $get) => $get('trigger') === Automation::ON_TAG ? $t('trigger_tags_help') : $t('trigger_confirmed_tags_help'))
                    ->required(fn (Get $get) => $get('trigger') === Automation::ON_TAG),
                Select::make('locale')->label($t('language'))->options(collect(config('qalam.locales'))->map(fn ($l) => $l['name'])->all())->placeholder($t('any_language'))->helperText($t('automation_language_help'))->native(false),
            ]),
            Section::make($t('steps'))->description($t('steps_help'))->columnSpanFull()->schema([
                Repeater::make('steps')->hiddenLabel()->relationship()->orderColumn('position')->addActionLabel($t('add_step'))->defaultItems(1)->minItems(1)->maxItems(20)
                    ->collapsible()->columns(4)
                    ->itemLabel(fn (array $state) => filled($state['subject'] ?? null) ? (string) $state['subject'] : null)
                    ->schema([
                        TextInput::make('delay_days')->label($t('delay_days'))->numeric()->integer()->minValue(0)->maxValue(365)->default(0)->required(),
                        TextInput::make('delay_hours')->label($t('delay_hours'))->numeric()->integer()->minValue(0)->maxValue(23)->default(0)->required(),
                        Select::make('template')->label($t('template'))->options(Templates::options())->default(Templates::BRANDED)->required()->native(false)->columnSpan(2),
                        TextInput::make('subject')->label($t('subject'))->required()->maxLength(200)->columnSpan(2),
                        TextInput::make('preheader')->label($t('preheader'))->maxLength(200)->columnSpan(2),
                        RichEditor::make('body')->label($t('body'))->helperText($t('body_help'))->required()->columnSpanFull()
                            ->toolbarButtons([
                                ['bold', 'italic', 'underline', 'link'],
                                ['h2', 'h3'],
                                ['alignStart', 'alignCenter', 'alignEnd'],
                                ['blockquote', 'bulletList', 'orderedList', 'horizontalRule'],
                                ['undo', 'redo'],
                            ]),
                    ]),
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
                TextColumn::make('name')->label($t('name'))->searchable()->weight('bold')->description(fn (Automation $r) => $r->summary()),
                TextColumn::make('status')->label($t('status'))->badge()
                    ->formatStateUsing(fn (string $state) => Automation::statuses()[$state] ?? $state)
                    ->color(fn (string $state) => $state === Automation::ACTIVE ? 'success' : 'warning'),
                TextColumn::make('steps_count')->label($t('steps'))->counts('steps'),
                TextColumn::make('runs_count')->label($t('enrolled'))->counts('runs'),
                TextColumn::make('sent')->label($t('progress'))->state(fn (Automation $r) => (int) $r->steps()->sum('sent_count')),
            ])
            ->recordActions([
                Action::make('stats')->label($t('stats'))->icon('heroicon-o-chart-bar')->color('gray')
                    ->modalHeading(fn (Automation $r) => $r->name)->modalSubmitAction(false)->modalCancelActionLabel($t('close'))->modalWidth('3xl')
                    ->modalContent(fn (Automation $r) => view('qalam-newsletter::automation-stats', [
                        'steps' => $r->steps()->get(),
                        'active' => $r->runs()->where('status', AutomationRun::ACTIVE)->count(),
                        'done' => $r->runs()->where('status', AutomationRun::DONE)->count(),
                        'stopped' => $r->runs()->where('status', AutomationRun::STOPPED)->count(),
                    ])),
                Action::make('preview')->label($t('preview'))->icon('heroicon-o-eye')->color('gray')
                    ->modalHeading(fn (Automation $r) => $r->name)->modalSubmitAction(false)->modalCancelActionLabel($t('close'))->modalWidth('4xl')
                    ->modalContent(function (Automation $r) use ($plugin) {
                        $mailer = new Mailer($plugin());
                        $sample = CampaignResource::sample();

                        return view('qalam-newsletter::preview', ['emails' => $r->steps()->get()->values()->map(fn (AutomationStep $step, int $i) => [
                            'title' => ($i + 1).'. '.$step->subject.' · '.$step->delayLabel(),
                            'html' => $mailer->stepHtml($step->setRelation('automation', $r), $sample),
                        ])->all()]);
                    }),
                Action::make('pause')->label($t('pause'))->icon('heroicon-o-pause')->color('warning')
                    ->visible(fn (Automation $r) => $r->status === Automation::ACTIVE)
                    ->action(fn (Automation $r) => $r->update(['status' => Automation::PAUSED])),
                Action::make('resume')->label($t('resume'))->icon('heroicon-o-play')->color('success')
                    ->visible(fn (Automation $r) => $r->status === Automation::PAUSED)
                    ->action(fn (Automation $r) => $r->update(['status' => Automation::ACTIVE])),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAutomations::route('/'),
            'create' => CreateAutomation::route('/create'),
            'edit' => EditAutomation::route('/{record}/edit'),
        ];
    }
}
