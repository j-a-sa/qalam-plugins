<?php

namespace QalamBranches\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use QalamBranches\Models\Branch;

class BranchesBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-branches';
    }

    public static function category(): string
    {
        return BlockCategory::DYNAMIC;
    }

    public static function getLabel(): string
    {
        return __('qalam-branches::messages.block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action->modalHeading(__('qalam-branches::messages.block'))
            ->schema([Select::make('city')->label(__('qalam-branches::messages.city'))->placeholder(__('qalam-branches::messages.all_cities'))
                ->options(fn () => array_combine(Branch::cities(), Branch::cities()) ?: [])]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">📍 '.e(__('qalam-branches::messages.block')).(filled($config['city'] ?? null) ? ' · '.e($config['city']) : '').'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return '<div class="qalam-branches-embed" data-qalam-branches="'.e((string) ($config['city'] ?? '')).'"></div>';
    }
}
