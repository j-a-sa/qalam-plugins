<?php

namespace QalamListings\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use QalamListings\Models\Listing;

class ListingsBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-listings-latest';
    }

    public static function category(): string
    {
        return BlockCategory::DYNAMIC;
    }

    public static function getLabel(): string
    {
        return __('qalam-listings::messages.block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        $t = fn (string $key) => __('qalam-listings::messages.'.$key);

        return $action
            ->modalHeading($t('block'))
            ->schema([
                TextInput::make('limit')->label($t('limit'))->numeric()->minValue(1)->maxValue(12)->default(6)->required(),
                Select::make('kind')->label($t('kind'))->options(fn () => array_combine(Listing::values('kind'), Listing::values('kind')) ?: [])->placeholder($t('any_kind')),
                Select::make('offer')->label($t('offer'))->options(['sale' => $t('sale'), 'rent' => $t('rent')])->placeholder($t('any_offer')),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">🏷️ '.e(__('qalam-listings::messages.block')).' ('.(int) ($config['limit'] ?? 6).')</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return '<div class="qalam-listings-embed" data-qalam-listings="'.(int) ($config['limit'] ?? 6).'" data-kind="'.e((string) ($config['kind'] ?? '')).'" data-offer="'.e((string) ($config['offer'] ?? '')).'"></div>';
    }
}
