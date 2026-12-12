<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use QalamSections\Icons;
use QalamSections\Section;

class IconListBlock extends SectionBlock
{
    public const MAX_ITEMS = 20;

    public static function name(): string
    {
        return 'icon-list';
    }

    public static function category(): string
    {
        return BlockCategory::LAYOUT;
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            Textarea::make('intro')->label(static::t('intro'))->rows(2)->maxLength(400),
            Radio::make('columns')->label(static::t('columns'))->options([1 => '1', 2 => '2', 3 => '3'])->default(1)->inline(),
            Repeater::make('items')->label(static::t('items'))->required()->minItems(1)->maxItems(self::MAX_ITEMS)->columns(3)->reorderableWithButtons()->cloneable()->collapsible()
                ->itemLabel(fn (array $state) => $state['title'] ?? null)
                ->schema([
                    Select::make('icon')->label(static::t('icon'))->options(fn () => Icons::options())->default('check')->selectablePlaceholder(false)->in(array_keys(Icons::ALL)),
                    TextInput::make('title')->label(static::t('title'))->required()->maxLength(120)->columnSpan(2),
                    Textarea::make('text')->label(static::t('text'))->rows(2)->maxLength(400)->columnSpanFull(),
                    TextInput::make('url')->label(static::t('link'))->maxLength(500)->extraInputAttributes(['dir' => 'ltr'])->columnSpanFull()
                        ->rule('nullable')->rule('regex:#^(https?://|/(?!/)|\#|mailto:|tel:)#i'),
                ]),
        ];
    }

    /**
     * Items with a title, at most twenty; unknown icons fall back to a check mark.
     */
    public static function items(array $c): array
    {
        $items = [];

        foreach (array_values((array) ($c['items'] ?? [])) as $item) {
            $title = is_array($item) ? trim((string) ($item['title'] ?? '')) : '';

            if ($title === '') {
                continue;
            }

            $icon = is_string($item['icon'] ?? null) && isset(Icons::ALL[$item['icon']]) ? $item['icon'] : 'check';
            $items[] = ['icon' => Icons::svg($icon), 'title' => $title, 'text' => trim((string) ($item['text'] ?? '')), 'url' => Section::url($item['url'] ?? null)];
        }

        return array_slice($items, 0, self::MAX_ITEMS);
    }
}
