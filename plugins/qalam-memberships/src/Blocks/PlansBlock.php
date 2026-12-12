<?php

namespace QalamMemberships\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;

class PlansBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-member-plans';
    }

    public static function category(): string
    {
        return BlockCategory::COMMERCE;
    }

    public static function getLabel(): string
    {
        return __('qalam-memberships::messages.block_plans_table');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action->modalHeading(__('qalam-memberships::messages.block_plans_table'))->schema([]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">💳 '.e(__('qalam-memberships::messages.block_plans_table')).'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return '<div class="qalam-plans-embed" data-qalam-plans="1"></div>';
    }
}
