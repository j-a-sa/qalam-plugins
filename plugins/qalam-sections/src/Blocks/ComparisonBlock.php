<?php

namespace QalamSections\Blocks;

use App\Core\Content\BlockCategory;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section as Panel;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use QalamSections\Section;

class ComparisonBlock extends SectionBlock
{
    public const MIN_COLUMNS = 2;

    public const MAX_COLUMNS = 5;

    public const MAX_ROWS = 20;

    public const TEXT = ['heading' => 160, 'intro' => 400, 'feature_label' => 80];

    public static function name(): string
    {
        return 'comparison';
    }

    public static function category(): string
    {
        return BlockCategory::MARKETING;
    }

    protected static function fields(): array
    {
        $numbers = array_map('strval', range(1, self::MAX_COLUMNS));
        $titles = fn (Get $get) => self::columnTitles($get('columns'));

        return [
            static::headingFields(),
            Panel::make(static::t('comparison_columns'))->description(static::t('comparison_columns_help'))->compact()->schema([
                Repeater::make('columns')->hiddenLabel()->required()->minItems(self::MIN_COLUMNS)->maxItems(self::MAX_COLUMNS)->reorderable(false)->live()->addActionLabel(static::t('add_comparison_column'))
                    ->deleteAction(fn (Action $action) => $action->action(fn (array $arguments, Repeater $component, Get $get, Set $set) => static::deleteColumn($arguments['item'] ?? null, $component, $get, $set)))
                    ->table([TableColumn::make(static::t('title'))->markAsRequired()])
                    ->schema([
                        TextInput::make('title')->hiddenLabel()->required()->maxLength(60),
                    ]),
                Grid::make(2)->schema([
                    TextInput::make('feature_label')->label(static::t('comparison_feature_label'))->helperText(static::t('comparison_feature_label_help'))->maxLength(80),
                    Select::make('highlight')->label(static::t('comparison_highlight'))->options(fn (Get $get) => $titles($get))
                        ->placeholder(static::t('comparison_no_highlight'))->rule('nullable')->in($numbers),
                ]),
            ]),
            Panel::make(static::t('comparison_rows'))->description(static::t('comparison_cell_help'))->compact()->schema([
                Repeater::make('rows')->hiddenLabel()->required()->minItems(1)->maxItems(self::MAX_ROWS)->reorderableWithButtons()->cloneable()->addActionLabel(static::t('add_comparison_row'))
                    ->table(fn (Get $get) => [
                        TableColumn::make(static::t('comparison_row_label'))->markAsRequired(),
                        ...array_map(fn (string $title) => TableColumn::make($title), array_values($titles($get))),
                    ])
                    ->schema(fn (Get $get) => [
                        TextInput::make('label')->hiddenLabel()->required()->maxLength(120),
                        ...array_map(fn (int $n) => static::cellField($n), array_keys($titles($get))),
                    ]),
            ]),
        ];
    }

    /**
     * One cell of the editor's table: tick, cross, text or nothing, with the text box shown only for text.
     */
    protected static function cellField(int $n): Group
    {
        $types = ['yes' => static::t('comparison_cell_yes'), 'no' => static::t('comparison_cell_no'), 'text' => static::t('comparison_cell_text'), 'empty' => static::t('comparison_cell_empty')];

        return Group::make([
            Select::make('c'.$n.'_type')->hiddenLabel()->options($types)->default('yes')->selectablePlaceholder(false)->live()->in(array_keys($types)),
            TextInput::make('c'.$n)->hiddenLabel()->maxLength(80)->placeholder(static::t('comparison_cell_text'))
                ->visible(fn (Get $get) => $get('c'.$n.'_type') === 'text'),
        ]);
    }

    /**
     * Removing a column takes its cells with it: the cells of the columns after it move one place back in
     * every row, and the highlight follows its column or is cleared when that column is the one removed.
     */
    protected static function deleteColumn(mixed $item, Repeater $component, Get $get, Set $set): void
    {
        $items = $component->getRawState() ?? [];
        $position = array_search((string) $item, array_map('strval', array_keys($items)), true);

        if ($item === null || $position === false) {
            return;
        }

        $items = array_filter($items, fn (mixed $key) => (string) $key !== (string) $item, ARRAY_FILTER_USE_KEY);
        [$rows, $highlight] = self::withoutColumn((array) $get('rows'), $position + 1, $get('highlight'));

        $component->rawState($items);
        $set('rows', $rows);
        $set('highlight', $highlight);
        $component->callAfterStateUpdated();
    }

    /** @return array{0: array, 1: ?string} the rows and the highlight once column $number (from 1) is gone */
    public static function withoutColumn(array $rows, int $number, mixed $highlight): array
    {
        foreach ($rows as $key => $row) {
            if (! is_array($row)) {
                continue;
            }

            for ($n = $number; $n <= self::MAX_COLUMNS; $n++) {
                foreach (['c'.$n => 'c'.($n + 1), 'c'.$n.'_type' => 'c'.($n + 1).'_type'] as $to => $from) {
                    if ($n < self::MAX_COLUMNS && array_key_exists($from, $row)) {
                        $row[$to] = $row[$from];
                    } else {
                        unset($row[$to]);
                    }
                }
            }

            $rows[$key] = $row;
        }

        $highlight = is_numeric($highlight) ? (int) $highlight : 0;

        return [$rows, match (true) {
            $highlight < 1, $highlight === $number => null,
            $highlight > $number => (string) ($highlight - 1),
            default => (string) $highlight,
        }];
    }

    /** @return array<int, string> column number (from 1) => its title, or "Column N" while the title is empty */
    public static function columnTitles(mixed $columns): array
    {
        $count = max(self::MIN_COLUMNS, min(self::MAX_COLUMNS, count(array_filter((array) $columns, 'is_array'))));
        $columns = array_values(array_filter((array) $columns, 'is_array'));
        $titles = [];

        for ($n = 1; $n <= $count; $n++) {
            $title = Section::str($columns[$n - 1]['title'] ?? null, 60);
            $titles[$n] = $title !== '' ? $title : static::t('comparison_column').' '.$n;
        }

        return $titles;
    }

    public static function table(array $c): ?array
    {
        $columns = [];

        foreach (array_slice(array_values((array) ($c['columns'] ?? [])), 0, self::MAX_COLUMNS) as $column) {
            $columns[] = is_array($column) ? Section::str($column['title'] ?? null, 60) : '';
        }

        while ($columns !== [] && end($columns) === '') {
            array_pop($columns);
        }

        $rows = [];

        foreach (array_slice(array_values((array) ($c['rows'] ?? [])), 0, self::MAX_ROWS) as $row) {
            $label = is_array($row) ? Section::str($row['label'] ?? null, 120) : '';

            if ($label === '') {
                continue;
            }

            $cells = [];

            foreach (array_keys($columns) as $i) {
                $cells[] = self::cell($row['c'.($i + 1)] ?? null, $row['c'.($i + 1).'_type'] ?? null);
            }

            $rows[] = ['label' => $label, 'cells' => $cells];
        }

        if (count($columns) < self::MIN_COLUMNS || $rows === []) {
            return null;
        }

        $highlight = is_numeric($c['highlight'] ?? null) ? (int) $c['highlight'] : 0;

        return ['columns' => $columns, 'rows' => $rows, 'highlight' => $highlight >= 1 && $highlight <= count($columns) ? $highlight - 1 : null];
    }

    /** A cell as the page shows it: the editor's choice, else its text, else nothing. */
    public static function cell(mixed $value, mixed $type = null): array
    {
        if (in_array($type, ['yes', 'no', 'empty'], true)) {
            return ['type' => $type, 'text' => ''];
        }

        $text = Section::str($value, 80);

        return $text === '' ? ['type' => 'empty', 'text' => ''] : ['type' => 'text', 'text' => $text];
    }
}
