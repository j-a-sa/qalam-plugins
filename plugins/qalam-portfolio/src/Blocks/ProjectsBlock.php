<?php

namespace QalamPortfolio\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use QalamPortfolio\Models\Project;

class ProjectsBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-portfolio-projects';
    }

    public static function category(): string
    {
        return BlockCategory::DYNAMIC;
    }

    public static function getLabel(): string
    {
        return __('qalam-portfolio::messages.block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-portfolio::messages.block'))
            ->schema([
                TextInput::make('limit')->label(__('qalam-portfolio::messages.limit'))->numeric()->minValue(1)->maxValue(12)->default(6)->required(),
                Select::make('category')->label(__('qalam-portfolio::messages.category'))->options(fn () => array_combine(Project::categories(), Project::categories()) ?: [])->placeholder(__('qalam-portfolio::messages.all')),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">🗂️ '.e(__('qalam-portfolio::messages.block')).' ('.(int) ($config['limit'] ?? 6).')</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return '<div class="qalam-projects-embed" data-qalam-projects="'.(int) ($config['limit'] ?? 6).'" data-category="'.e((string) ($config['category'] ?? '')).'"></div>';
    }
}
