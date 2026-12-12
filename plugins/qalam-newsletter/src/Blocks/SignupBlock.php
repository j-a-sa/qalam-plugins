<?php

namespace QalamNewsletter\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use QalamNewsletter\Models\Tag;

class SignupBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-newsletter';
    }

    public static function category(): string
    {
        return BlockCategory::FORMS;
    }

    public static function getLabel(): string
    {
        return __('qalam-newsletter::messages.block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-newsletter::messages.block'))
            ->schema([
                TextInput::make('title')->label(__('qalam-newsletter::messages.block_title'))->helperText(__('qalam-newsletter::messages.block_title_help'))->maxLength(150),
                Select::make('tags')->label(__('qalam-newsletter::messages.block_tags'))->helperText(__('qalam-newsletter::messages.block_tags_help'))
                    ->options(fn () => Tag::query()->orderBy('name')->pluck('name', 'slug')->all())->multiple()->native(false),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        $tags = self::tags($config);

        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">✉️ '.e(__('qalam-newsletter::messages.block')).(filled($config['title'] ?? null) ? ': <strong>'.e($config['title']).'</strong>' : '').($tags !== '' ? ' <small>#'.e(str_replace(',', ' #', $tags)).'</small>' : '').'</div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        $tags = self::tags($config);

        return '<div class="qalam-newsletter-embed" data-qalam-newsletter="'.e((string) ($config['title'] ?? '')).'"'.($tags !== '' ? ' data-qalam-newsletter-tags="'.e($tags).'"' : '').'></div>';
    }

    private static function tags(array $config): string
    {
        return implode(',', array_filter(array_map(fn ($v) => Tag::slugify((string) $v), (array) ($config['tags'] ?? []))));
    }
}
