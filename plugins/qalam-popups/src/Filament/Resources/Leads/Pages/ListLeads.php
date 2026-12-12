<?php

namespace QalamPopups\Filament\Resources\Leads\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use QalamPopups\Filament\Resources\Leads\LeadResource;
use QalamPopups\Models\Lead;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListLeads extends ListRecords
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label(__('qalam-popups::messages.export'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn (): StreamedResponse => response()->streamDownload(function () {
                    $out = fopen('php://output', 'w');
                    fwrite($out, "\xEF\xBB\xBF");
                    fputcsv($out, ['email', 'name', 'popup', 'page', 'created_at']);

                    Lead::query()->with('popup')->orderBy('id')->chunk(500, function ($rows) use ($out) {
                        foreach ($rows as $lead) {
                            fputcsv($out, \App\Core\Documents\Csv::row([$lead->email, $lead->name, $lead->popup?->name, $lead->page, $lead->created_at?->toDateTimeString()]));
                        }
                    });

                    fclose($out);
                }, 'leads-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8'])),
        ];
    }
}
