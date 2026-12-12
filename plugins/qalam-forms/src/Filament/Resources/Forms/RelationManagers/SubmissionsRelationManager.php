<?php

namespace QalamForms\Filament\Resources\Forms\RelationManagers;

use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Notifications\Notification;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use QalamForms\Models\Submission;
use QalamForms\Payments\Checkout;
use QalamForms\Payments\Payments;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubmissionsRelationManager extends RelationManager
{
    protected static string $relationship = 'submissions';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('qalam-forms::messages.submissions');
    }

    public static function summary(Submission $record): string
    {
        return collect($record->data)->take(3)->map(fn ($item) => is_bool($item['value']) ? ($item['value'] ? '✓' : '✗') : (is_scalar($item['value']) || $item['value'] === null ? (string) $item['value'] : json_encode($item['value'], JSON_UNESCAPED_UNICODE)))->filter()->implode(' · ');
    }

    /** Whether this form takes payment or has paid submissions from when it did. */
    private function hasPayments(): bool
    {
        return ! empty($this->getOwnerRecord()->payment['enabled']) || $this->getOwnerRecord()->submissions()->whereNotNull('payment_status')->exists();
    }

    public function table(Table $table): Table
    {
        $payments = $this->hasPayments();

        return $table
            ->defaultSort('created_at', 'desc')
            ->recordClasses(fn (Submission $record) => $record->read_at ? null : 'font-semibold')
            ->columns([
                TextColumn::make('summary')->label(__('qalam-forms::messages.submission'))->getStateUsing(fn (Submission $record) => self::summary($record))->limit(90)->wrap(),
                TextColumn::make('payment_status')->label(__('qalam-forms::messages.payment_status'))->badge()
                    ->formatStateUsing(fn (Submission $record) => $record->paymentLabel())
                    ->color(fn (?string $state) => match ($state) {
                        'paid' => 'success',
                        'failed' => 'danger',
                        'refunded' => 'gray',
                        default => 'warning',
                    })
                    ->visible($payments),
                TextColumn::make('amount')->label(__('qalam-forms::messages.payment_amount'))
                    ->formatStateUsing(fn (Submission $record) => $record->amount !== null ? Payments::format((int) $record->amount) : '')
                    ->sortable()->visible($payments),
                TextColumn::make('created_at')->label(__('qalam-forms::messages.received'))->dateTime()->sortable(),
            ])
            ->filters([
                TernaryFilter::make('read_at')->label(__('qalam-forms::messages.read'))->nullable(),
                SelectFilter::make('payment_status')->label(__('qalam-forms::messages.payment_status'))
                    ->options(collect(Submission::PAYMENT_STATUSES)->mapWithKeys(fn (string $status) => [$status => __('qalam-forms::messages.payment_statuses.'.$status)])->all())
                    ->visible($payments),
            ])
            ->headerActions([
                Action::make('export')
                    ->label(__('qalam-forms::messages.export'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(fn () => $this->export()),
            ])
            ->recordActions([
                Action::make('view')
                    ->label(__('qalam-forms::messages.view'))
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn (Submission $record) => $record->created_at?->format('Y-m-d H:i'))
                    ->modalSubmitAction(false)
                    ->modalContent(function (Submission $record) {
                        $record->read_at ??= now();
                        $record->save();

                        $rows = collect($record->data)->map(fn ($item, $name) => '<tr><th style="text-align:start;padding:6px 10px;vertical-align:top;white-space:nowrap">'.e($item['label']).'</th><td style="padding:6px 10px;white-space:pre-wrap">'.(is_string($item['file'] ?? null)
                            ? '<a href="'.e(route('qalam-forms.file', ['submission' => $record->id, 'field' => $name])).'" style="text-decoration:underline">'.e((string) $item['value']).'</a>'
                            : e(is_bool($item['value']) ? ($item['value'] ? '✓' : '✗') : (is_scalar($item['value']) || $item['value'] === null ? (string) $item['value'] : json_encode($item['value'], JSON_UNESCAPED_UNICODE)))).'</td></tr>')->implode('');
                        $page = $record->page_url ? '<p style="margin-top:10px;font-size:.85rem;opacity:.7" dir="ltr">'.e($record->page_url).'</p>' : '';
                        $payment = $record->payment_status !== null ? '<p style="margin-top:10px">'.e(__('qalam-forms::messages.payment_line', [
                            'amount' => Payments::format((int) $record->amount),
                            'status' => $record->paymentLabel(),
                        ])).($record->payment_reference ? ' <span dir="ltr">('.e($record->payment_reference).')</span>' : '').'</p>' : '';

                        return new HtmlString('<table style="width:100%">'.$rows.'</table>'.$payment.$page);
                    }),
                Action::make('refund')
                    ->label(__('qalam-forms::messages.refund'))
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(fn (Submission $record) => __('qalam-forms::messages.refund_confirm', ['amount' => Payments::format((int) $record->amount)]))
                    ->visible(fn (Submission $record) => Checkout::canRefund($record))
                    ->action(function (Submission $record) {
                        $result = Checkout::refund($record);

                        $result === true
                            ? Notification::make()->success()->title(__('qalam-forms::messages.refunded'))->send()
                            : Notification::make()->danger()->title(__('qalam-forms::messages.refund_failed', ['reason' => $result]))->send();
                    }),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('mark_read')
                    ->label(__('qalam-forms::messages.mark_read'))
                    ->action(fn (Collection $records) => $records->each->update(['read_at' => now()])),
                DeleteBulkAction::make(),
            ]);
    }

    private function export(): StreamedResponse
    {
        $form = $this->getOwnerRecord();
        $labels = collect($form->fields)->pluck('label', 'name')->all();
        $payments = $this->hasPayments();

        return response()->streamDownload(function () use ($form, $labels, $payments) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [...array_values($labels), ...($payments ? [__('qalam-forms::messages.payment_status'), __('qalam-forms::messages.payment_amount'), __('qalam-forms::messages.payment_reference')] : []), __('qalam-forms::messages.received'), 'URL']);

            $form->submissions()->orderBy('id')->chunk(500, function ($rows) use ($out, $labels, $payments) {
                foreach ($rows as $row) {
                    $line = [];

                    foreach (array_keys($labels) as $name) {
                        $value = $row->data[$name]['value'] ?? '';
                        $line[] = is_bool($value) ? ($value ? '1' : '0') : (is_scalar($value) ? (string) $value : '');
                    }

                    $money = $payments ? [$row->paymentLabel(), $row->amount !== null ? Payments::decimal((int) $row->amount).' '.$row->currency : '', (string) $row->payment_reference] : [];
                    fputcsv($out, \App\Core\Documents\Csv::row([...$line, ...$money, (string) $row->created_at, (string) $row->page_url]));
                }
            });

            fclose($out);
        }, $form->slug.'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
