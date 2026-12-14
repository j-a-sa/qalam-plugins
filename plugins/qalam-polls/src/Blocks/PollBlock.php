<?php

namespace QalamPolls\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use QalamPolls\Models\Poll;

class PollBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-polls';
    }

    public static function category(): string
    {
        return BlockCategory::DYNAMIC;
    }

    public static function getLabel(): string
    {
        return __('qalam-polls::messages.block');
    }

    public static function options(): array
    {
        return Poll::query()->orderByDesc('id')->pluck('title', 'slug')->all();
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action->modalHeading(__('qalam-polls::messages.block'))
            ->schema([Select::make('poll')->label(__('qalam-polls::messages.block_poll'))->options(fn () => self::options())->required()->searchable()]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">📊 '.e(self::options()[$config['poll'] ?? ''] ?? __('qalam-polls::messages.block')).'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return '<div class="qalam-poll-embed" data-qalam-poll="'.e((string) ($config['poll'] ?? '')).'"></div>';
    }
}
