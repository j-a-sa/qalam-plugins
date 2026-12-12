<?php

namespace QalamStore\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use QalamStore\Models\Product;

class ProductsBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-store-products';
    }

    public static function category(): string
    {
        return BlockCategory::COMMERCE;
    }

    public static function getLabel(): string
    {
        return __('qalam-store::messages.block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-store::messages.block'))
            ->schema([
                TextInput::make('limit')->label(__('qalam-store::messages.block_limit'))->numeric()->minValue(1)->maxValue(24)->default(4)->required(),
                Select::make('category')->label(__('qalam-store::messages.category'))->options(fn () => array_combine(Product::categories(), Product::categories()) ?: [])->placeholder(__('qalam-store::messages.all'))->native(false),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">🛍️ '.e(__('qalam-store::messages.block')).' ('.(int) ($config['limit'] ?? 4).')'.(filled($config['category'] ?? null) ? ': <strong>'.e($config['category']).'</strong>' : '').'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return '<div class="qalam-products-embed" data-qalam-products="'.max(1, min(24, (int) ($config['limit'] ?? 4))).'" data-category="'.e((string) ($config['category'] ?? '')).'"></div>';
    }
}
