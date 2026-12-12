<?php

namespace QalamMemberships\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use QalamMemberships\Models\Plan;

class MembersOnlyBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-members-only';
    }

    public static function category(): string
    {
        return BlockCategory::COMMERCE;
    }

    public static function getLabel(): string
    {
        return __('qalam-memberships::messages.block_section');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-memberships::messages.block_section'))
            ->schema([
                Textarea::make('text')->label(__('qalam-memberships::messages.block_text'))->rows(8)->required()->maxLength(20000),
                Select::make('plans')->label(__('qalam-memberships::messages.block_plans'))->helperText(__('qalam-memberships::messages.block_plans_help'))->multiple()->options(fn () => Plan::query()->pluck('name', 'id')->all()),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">🔒 '.e(__('qalam-memberships::messages.block_section')).'<div style="opacity:.7;margin-top:6px">'.e(\Illuminate\Support\Str::limit((string) ($config['text'] ?? ''), 120)).'</div></div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        $payload = encrypt(json_encode(['text' => (string) ($config['text'] ?? ''), 'plans' => array_values(array_map('intval', (array) ($config['plans'] ?? [])))], JSON_UNESCAPED_UNICODE));

        return '<div class="qalam-members-embed" data-qalam-members="'.e($payload).'"></div>';
    }
}
