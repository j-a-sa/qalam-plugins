<?php

namespace QalamJobs\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use QalamJobs\Models\Job;

class JobsBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-jobs';
    }

    public static function category(): string
    {
        return BlockCategory::DYNAMIC;
    }

    public static function getLabel(): string
    {
        return __('qalam-jobs::messages.block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action->modalHeading(__('qalam-jobs::messages.block'))
            ->schema([Select::make('department')->label(__('qalam-jobs::messages.department'))->placeholder(__('qalam-jobs::messages.all_departments'))
                ->options(fn () => array_combine(Job::departments(), Job::departments()) ?: [])]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">💼 '.e(__('qalam-jobs::messages.block')).(filled($config['department'] ?? null) ? ' · '.e($config['department']) : '').'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return '<div class="qalam-jobs-embed" data-qalam-jobs="'.e((string) ($config['department'] ?? '')).'"></div>';
    }
}
