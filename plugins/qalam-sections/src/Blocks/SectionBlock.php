<?php

namespace QalamSections\Blocks;

use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section as Panel;
use QalamSections\Section;
use QalamSections\Style;

abstract class SectionBlock extends RichContentCustomBlock
{
    abstract public static function name(): string;

    abstract protected static function fields(): array;

    public static function getId(): string
    {
        return 'qalam-section-'.static::name();
    }

    public static function getLabel(): string
    {
        return __('qalam-sections::messages.blocks.'.static::name());
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(static::getLabel())
            ->modalWidth('4xl')
            ->slideOver()
            ->schema([
                ...static::fields(),
                static::placementFields([
                    Grid::make(3)->schema([
                        ColorPicker::make('background')->label(static::t('background')),
                        Radio::make('tone')->label(static::t('tone'))->options(['dark' => static::t('dark_text'), 'light' => static::t('light_text')])->default('dark')->inline(),
                        Toggle::make('full_width')->label(static::t('full_width'))->inline(false),
                    ]),
                    static::anchorField(),
                    ...static::layoutFields(),
                ]),
                static::styleFields(),
            ]);
    }

    /**
     * The section's own heading and introduction, kept together above its items.
     */
    protected static function headingFields(): Panel
    {
        return Panel::make(static::t('section_heading'))->compact()->schema([
            TextInput::make('heading')->label(static::t('heading'))->maxLength(160),
            Textarea::make('intro')->label(static::t('intro'))->rows(2)->maxLength(400),
        ]);
    }

    /**
     * Background, spacing, device hiding, anchor and CSS classes: shared by every section and closed until needed.
     */
    protected static function placementFields(array $fields): Panel
    {
        return Panel::make(static::t('placement'))->description(static::t('placement_help'))->collapsible()->collapsed()->schema($fields);
    }

    /**
     * The collapsible Style group shared by every section: typography, colours, box and entrance animation.
     */
    protected static function styleFields(): Panel
    {
        $s = fn (string $key) => __('qalam-sections::style.'.$key);
        $options = fn (array $values, string $prefix) => collect($values)->mapWithKeys(fn ($v) => [(string) $v => $s($prefix.'.'.$v)])->all();
        $select = fn (string $name, array $values, string $prefix) => Select::make($name)->label($s($name))->options($options($values, $prefix))->placeholder($s('default'))->rule('nullable')->in(array_map('strval', $values));
        $color = fn (string $name) => ColorPicker::make($name)->label($s($name))->hex()->rule('nullable')->rule('regex:'.Style::HEX_RULE);

        return Panel::make($s('title'))->description($s('description'))->collapsible()->collapsed()->schema([
            Grid::make(4)->schema([
                $select('heading_size', Style::HEADING_SIZES, 'sizes'),
                $select('text_size', Style::TEXT_SIZES, 'sizes'),
                $select('text_align', Style::ALIGNS, 'aligns'),
                $select('heading_font', Style::FONTS, 'fonts'),
            ]),
            Grid::make(4)->schema([
                $color('text_color'),
                $color('accent_color'),
                $color('gradient_to')->helperText($s('gradient_help')),
                $select('gradient_direction', Style::GRADIENTS, 'gradients'),
            ]),
            Grid::make(3)->schema([
                static::upload('bg_image')->label($s('bg_image')),
                $color('overlay_color'),
                Select::make('overlay_opacity')->label($s('overlay_opacity'))->options(collect(Style::OVERLAY_OPACITY)->mapWithKeys(fn (int $v) => [(string) $v => $v.'%'])->all())
                    ->placeholder('50%')->rule('nullable')->in(array_map('strval', Style::OVERLAY_OPACITY)),
            ]),
            Grid::make(5)->schema([
                $select('content_width', Style::WIDTHS, 'widths')->helperText($s('content_width_help')),
                $select('padding', Style::PADDING, 'sizes'),
                $select('radius', Style::RADII, 'sizes'),
                $select('border', Style::BORDERS, 'borders'),
                $select('shadow', Style::SHADOWS, 'sizes'),
            ]),
            Grid::make(2)->schema([
                $select('animation', Style::ANIMATIONS, 'animations')->helperText($s('animation_help')),
                $select('animation_delay', Style::DELAYS, 'delays'),
            ]),
        ]);
    }

    /**
     * Spacing, device hiding and custom CSS classes shared by every section.
     */
    protected static function layoutFields(bool $spacing = true): array
    {
        $sizes = ['none' => static::t('spacing_none'), 'sm' => static::t('small'), 'md' => static::t('medium'), 'lg' => static::t('large')];

        return [
            ...($spacing ? [Grid::make(2)->schema([
                Select::make('spacing_top')->label(static::t('spacing_top'))->options($sizes)->default('md')->selectablePlaceholder(false)->in(array_keys($sizes)),
                Select::make('spacing_bottom')->label(static::t('spacing_bottom'))->options($sizes)->default('md')->selectablePlaceholder(false)->in(array_keys($sizes)),
            ])] : []),
            Grid::make(3)->schema([
                Toggle::make('hide_mobile')->label(static::t('hide_mobile')),
                Toggle::make('hide_tablet')->label(static::t('hide_tablet')),
                Toggle::make('hide_desktop')->label(static::t('hide_desktop')),
            ]),
            TextInput::make('css_class')->label(static::t('css_class'))->helperText(static::t('css_class_help'))
                ->maxLength(120)->extraInputAttributes(['dir' => 'ltr'])
                ->rule('nullable')->rule('regex:'.Section::CSS_CLASS_RULE)
                ->dehydrateStateUsing(fn ($state) => Section::cssClasses($state) ?: null),
        ];
    }

    public static function toPreviewHtml(array $config): string
    {
        return Section::styles().Section::localize(static::toHtml($config, []));
    }

    public static function toHtml(array $config, array $data): string
    {
        $config = defined(static::class.'::TEXT') ? Section::strings($config, static::TEXT) : $config;

        return Section::render(static::name(), $config + ['_id' => static::name()]);
    }

    /**
     * Optional anchor id so menu links such as /#services can jump to the section.
     */
    protected static function anchorField(): TextInput
    {
        return TextInput::make('anchor')->label(static::t('anchor'))->helperText(static::t('anchor_help'))
            ->maxLength(60)->prefix('#')->extraInputAttributes(['dir' => 'ltr'])
            ->dehydrateStateUsing(fn ($state) => Section::anchor($state));
    }

    protected static function t(string $key): string
    {
        return __('qalam-sections::messages.'.$key);
    }

    protected static function link(string $prefix, string $label = 'button'): array
    {
        return [
            TextInput::make($prefix.'_label')->label(static::t($label))->maxLength(60),
            TextInput::make($prefix.'_url')->label(static::t('link'))->maxLength(500)->extraInputAttributes(['dir' => 'ltr'])
                ->rule('nullable')->rule('regex:#^(https?://|/|\#|mailto:|tel:)#i')
                ->requiredWith($prefix.'_label'),
        ];
    }

    protected static function upload(string $name, bool $multiple = false): FileUpload
    {
        $upload = FileUpload::make($name)
            ->label(static::t($multiple ? 'images' : 'image'))
            ->image()
            ->disk('uploads')
            ->directory('sections/'.now()->format('Y/m'))
            ->visibility('public')
            ->maxSize(4096);

        return $multiple ? $upload->multiple()->reorderable()->maxFiles(16) : $upload;
    }
}
