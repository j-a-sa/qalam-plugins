<?php

namespace QalamCourses\Filament\Resources\Courses\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use QalamCourses\Models\Lesson;

class LessonsRelationManager extends RelationManager
{
    protected static string $relationship = 'lessons';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('qalam-courses::messages.lessons');
    }

    public function form(Schema $schema): Schema
    {
        $t = fn (string $key) => __('qalam-courses::messages.'.$key);

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title')->label($t('lesson_title'))->required()->maxLength(200),
                TextInput::make('slug')->label($t('slug'))->maxLength(200)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('video_url')->label($t('video_url'))->helperText($t('video_help'))->url()->maxLength(500)->extraInputAttributes(['dir' => 'ltr'])->columnSpanFull(),
                TextInput::make('minutes')->label($t('lesson_minutes'))->numeric()->minValue(0)->maxValue(1000),
                TextInput::make('sort')->label($t('sort'))->numeric()->default(fn () => (int) $this->getOwnerRecord()->lessons()->max('sort') + 1),
                Toggle::make('is_preview')->label($t('is_preview'))->helperText($t('is_preview_help'))->columnSpanFull(),
                MarkdownEditor::make('body')->label($t('body'))->columnSpanFull()
                    ->toolbarButtons(['heading', 'bold', 'italic', 'bulletList', 'orderedList', 'link', 'codeBlock', 'undo', 'redo']),
            ]),
            Section::make($t('quiz'))->description($t('quiz_help'))->columnSpanFull()->collapsible()->schema([
                Repeater::make('quiz')->hiddenLabel()->defaultItems(0)->maxItems(30)->reorderable()->collapsible()
                    ->addActionLabel($t('add_question'))
                    ->itemLabel(fn (array $state) => $state['question'] ?? null)
                    ->schema([
                        TextInput::make('question')->label($t('question'))->required()->maxLength(500),
                        Repeater::make('options')->label($t('options'))->minItems(2)->maxItems(8)->reorderable()->defaultItems(2)
                            ->addActionLabel($t('add_option'))
                            ->schema([
                                TextInput::make('text')->label($t('option'))->required()->maxLength(300),
                                Toggle::make('correct')->label($t('correct'))->inline(false),
                            ])->columns(2),
                    ]),
                TextInput::make('pass_mark')->label($t('pass_mark'))->numeric()->minValue(0)->maxValue(100)->default(70)->suffix('%'),
            ]),
        ]);
    }

    public function table(Table $table): Table
    {
        $t = fn (string $key) => __('qalam-courses::messages.'.$key);

        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('title')->label($t('lesson_title'))->weight('bold'),
                TextColumn::make('minutes')->label($t('lesson_minutes'))->placeholder('—'),
                IconColumn::make('is_preview')->label($t('is_preview'))->boolean(),
                TextColumn::make('quiz')->label($t('quiz'))->formatStateUsing(fn (Lesson $record) => $record->hasQuiz() ? count($record->quiz) : null)->placeholder('—'),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([DeleteBulkAction::make()]);
    }
}
