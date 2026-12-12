<?php

namespace QalamSections\Patterns;

use App\Models\Post;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\HtmlString;
use QalamSections\Templates\Gallery;
use QalamSections\Templates\Library;
use QalamSections\Visual\Document;

/**
 * "Start from a template" on the new page form (admin.post_form.side): choosing a built-in template
 * or a saved section marked as a template copies its content into the page's editor. A page that
 * already has content asks first and keeps its content when the answer is no. The choice itself is
 * not saved.
 */
final class Templates
{
    public const CONFIRM = 'replaceWithTemplate';

    public static function fields(array $fields, string $type): array
    {
        if ($type !== Post::TYPE_PAGE) {
            return $fields;
        }

        $fields[] = Section::make(__('qalam-sections::site.start_template'))
            ->visible(fn (string $operation) => $operation === 'create')
            ->schema([
                Select::make('qalam_sections_template')
                    ->hiddenLabel()
                    ->helperText(fn (Get $get) => new HtmlString(e(__('qalam-sections::site.start_template_help')).(Gallery::canAccess() ? ' <a href="'.e(Gallery::getUrl()).'" style="text-decoration:underline">'.e(__('qalam-sections::templates.gallery_link')).'</a>' : '').(($note = Library::fallbackNote($get('locale'))) !== null ? '<br>'.e($note) : '')))
                    ->placeholder(__('qalam-sections::site.blank_page'))
                    ->options(fn () => Library::formOptions())
                    ->live()
                    ->dehydrated(false)
                    ->registerActions([
                        Action::make(self::CONFIRM)
                            ->requiresConfirmation()
                            ->color('danger')
                            ->modalHeading(__('qalam-sections::site.replace_content'))
                            ->modalDescription(__('qalam-sections::site.replace_content_help'))
                            ->modalSubmitActionLabel(__('qalam-sections::site.replace_content_confirm'))
                            ->action(function (array $arguments, Set $set, Get $get) {
                                $template = $arguments['template'] ?? null;
                                $content = self::content($template, $get('locale'));

                                if ($content !== null) {
                                    $set('content', $content);
                                    $set('qalam_sections_template', $template);
                                }
                            }),
                    ])
                    ->afterStateUpdated(function (mixed $state, mixed $old, Set $set, Get $get, Select $component, mixed $livewire) {
                        $content = self::content($state, $get('locale'));

                        if ($content === null) {
                            return;
                        }

                        if (Document::isBlank($get('content'))) {
                            $set('content', $content);

                            return;
                        }

                        $set('qalam_sections_template', $old);
                        $livewire->mountAction(self::CONFIRM, ['template' => $state], ['schemaComponent' => $component->getKey()]);
                    }),
            ]);

        return $fields;
    }

    public static function content(mixed $id, mixed $locale = null): ?array
    {
        if (is_string($id) && str_starts_with($id, Library::PREFIX)) {
            return Library::content(Library::keyFrom($id), $locale);
        }

        $template = (int) $id > 0 ? Pattern::query()->where('is_template', true)->find((int) $id) : null;

        return $template && is_array($template->content) && $template->content !== [] ? $template->content : null;
    }
}
