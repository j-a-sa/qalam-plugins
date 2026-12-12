<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use QalamSections\Section;

class ButtonsBlock extends SectionBlock
{
    public const ALIGNMENTS = ['start', 'center', 'end'];

    public static function name(): string
    {
        return 'buttons';
    }

    public static function category(): string
    {
        return BlockCategory::MARKETING;
    }

    protected static function fields(): array
    {
        return [
            Radio::make('align')->label(static::t('align'))->options(['start' => static::t('start'), 'center' => static::t('center'), 'end' => static::t('end')])->default('center')->inline(),
            Repeater::make('buttons')->label(static::t('buttons'))->required()->minItems(1)->maxItems(4)->columns(2)->reorderableWithButtons()->cloneable()->collapsible()
                ->itemLabel(fn (array $state) => $state['label'] ?? null)
                ->schema([
                    TextInput::make('label')->label(static::t('button'))->required()->maxLength(60),
                    TextInput::make('url')->label(static::t('link'))->required()->maxLength(500)->extraInputAttributes(['dir' => 'ltr'])
                        ->rule('regex:#^(https?://|/(?!/)|\#|mailto:|tel:)#i'),
                    Radio::make('style')->label(static::t('button_style'))->options(['primary' => static::t('button_primary'), 'outline' => static::t('button_outline')])->default('primary')->inline(),
                    Toggle::make('new_tab')->label(static::t('new_tab'))->inline(false),
                ]),
        ];
    }

    /**
     * The buttons that can be shown: a label and a safe link each, at most four.
     */
    public static function items(array $c): array
    {
        $items = [];

        foreach (array_values((array) ($c['buttons'] ?? [])) as $button) {
            $url = is_array($button) ? Section::url($button['url'] ?? null) : null;
            $label = is_array($button) ? trim((string) ($button['label'] ?? '')) : '';

            if ($url && $label !== '') {
                $items[] = ['label' => $label, 'url' => $url, 'outline' => ($button['style'] ?? 'primary') === 'outline', 'new_tab' => ! empty($button['new_tab'])];
            }
        }

        return array_slice($items, 0, 4);
    }
}
