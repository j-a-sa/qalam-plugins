<?php

namespace QalamForms\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor\RichContentCustomBlock;
use Filament\Forms\Components\Select;
use QalamForms\Models\Form;

class FormBlock extends RichContentCustomBlock
{
    public static function getId(): string
    {
        return 'qalam-forms-form';
    }

    public static function category(): string
    {
        return BlockCategory::FORMS;
    }

    public static function getLabel(): string
    {
        return __('qalam-forms::messages.block');
    }

    public static function configureEditorAction(Action $action): Action
    {
        return $action
            ->modalHeading(__('qalam-forms::messages.block'))
            ->schema([
                Select::make('form')
                    ->label(__('qalam-forms::messages.form'))
                    ->options(fn () => Form::query()->orderBy('name')->pluck('name', 'slug')->all())
                    ->required()
                    ->searchable(),
            ]);
    }

    public static function toPreviewHtml(array $config): string
    {
        $name = Form::query()->where('slug', $config['form'] ?? '')->value('name') ?? ($config['form'] ?? '');

        return '<div style="padding:12px 16px;border:1px dashed #94a3b8;border-radius:8px">📝 '.e(__('qalam-forms::messages.block')).': <strong>'.e($name).'</strong></div>';
    }

    public static function toHtml(array $config, array $data): string
    {
        return '<div class="qalam-form-embed" data-qalam-form="'.e((string) ($config['form'] ?? '')).'"></div>';
    }
}
