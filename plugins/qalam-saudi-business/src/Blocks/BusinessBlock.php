<?php

namespace QalamSaudiBusiness\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;

class BusinessBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-saudi-business';
    }

    public static function category(): string
    {
        return BlockCategory::DYNAMIC;
    }

    public static function getLabel(): string
    {
        return __('qalam-saudi-business::messages.block');
    }

    public static function variants(): array
    {
        return [
            'full' => __('qalam-saudi-business::messages.variant_full'),
            'legal' => __('qalam-saudi-business::messages.variant_legal'),
            'address' => __('qalam-saudi-business::messages.variant_address'),
            'badges' => __('qalam-saudi-business::messages.variant_badges'),
        ];
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-saudi-business::messages.block'))
            ->schema([
                Select::make('variant')->label(__('qalam-saudi-business::messages.variant'))->options(self::variants())->default('full')->required()->native(false),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">🏢 '.e(__('qalam-saudi-business::messages.block')).': <strong>'.e(self::variants()[$config['variant'] ?? 'full'] ?? '').'</strong></div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        $variant = array_key_exists($config['variant'] ?? '', self::variants()) ? $config['variant'] : 'full';

        return '<div class="qalam-business-embed" data-qalam-business="'.$variant.'"></div>';
    }
}
