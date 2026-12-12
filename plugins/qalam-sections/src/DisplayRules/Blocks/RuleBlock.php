<?php

namespace QalamSections\DisplayRules\Blocks;

use App\Core\Content\BlockCategory;
use App\Plugins\PluginManager;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use QalamSections\DisplayRules\Rules;

class RuleBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-display-rule';
    }

    public static function category(): string
    {
        return BlockCategory::LAYOUT;
    }

    public static function getLabel(): string
    {
        return __('qalam-sections::display-rules.block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        $t = fn (string $key) => __('qalam-sections::display-rules.'.$key);
        $members = app(PluginManager::class)->isActive('qalam-memberships') && class_exists(\QalamMemberships\Models\Plan::class);

        return $action
            ->modalHeading($t('block'))
            ->modalWidth('4xl')
            ->schema([
                RichEditor::make('content')->label($t('content'))->required()
                    ->toolbarButtons([['bold', 'italic', 'underline', 'link'], ['h2', 'h3'], ['bulletList', 'orderedList', 'blockquote'], ['alignStart', 'alignCenter', 'alignEnd'], ['undo', 'redo']]),
                Grid::make(2)->schema([
                    CheckboxList::make('devices')->label($t('devices'))->helperText($t('devices_help'))
                        ->options(['mobile' => $t('mobile'), 'tablet' => $t('tablet'), 'desktop' => $t('desktop')])->columns(3),
                    CheckboxList::make('locales')->label($t('languages'))->helperText($t('languages_help'))
                        ->options(collect(config('qalam.locales'))->map(fn ($l) => $l['name'])->all())->columns(2),
                    Radio::make('audience')->label($t('audience'))->default('everyone')->live()
                        ->options(array_filter(['everyone' => $t('everyone'), 'visitors' => $t('visitors'), 'members' => $members ? $t('members') : null])),
                    Select::make('plans')->label($t('plans'))->helperText($t('plans_help'))->multiple()->visible(fn (Get $get) => $members && $get('audience') === 'members')
                        ->options(fn () => $members ? \QalamMemberships\Models\Plan::query()->pluck('name', 'id')->all() : []),
                    DateTimePicker::make('starts_at')->label($t('starts_at'))->seconds(false)->native(false),
                    DateTimePicker::make('ends_at')->label($t('ends_at'))->seconds(false)->native(false),
                ]),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        $t = fn (string $key) => __('qalam-sections::display-rules.'.$key);
        $notes = array_filter([
            ! empty($config['devices']) ? implode('، ', array_map($t, (array) $config['devices'])) : null,
            ($config['audience'] ?? 'everyone') !== 'everyone' ? $t($config['audience']) : null,
            ! empty($config['locales']) ? implode('، ', (array) $config['locales']) : null,
            ! empty($config['starts_at']) || ! empty($config['ends_at']) ? trim(($config['starts_at'] ?? '').' → '.($config['ends_at'] ?? '')) : null,
        ]);

        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px"><div style="font-size:12px;opacity:.7;margin-bottom:6px">👁️ '.e($t('block')).($notes ? ': '.e(implode(' · ', $notes)) : '').'</div>'.Rules::sanitize(strip_tags((string) ($config['content'] ?? ''), '<p><strong><em><u><a><h2><h3><ul><ol><li><br>')).'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return '<div class="qalam-rule-embed" data-qalam-rule="'.e(Rules::encode($config)).'"></div>';
    }
}
