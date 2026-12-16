<?php

namespace QalamHr\Filament\Resources\Employees\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use QalamHr\Filament\Resources\Employees\EmployeeResource;
use QalamHr\Hr;

class ListEmployees extends ListRecords
{
    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        $waiting = Hr::hiredWaiting();

        return [
            Action::make('import')->label(EmployeeResource::t('import_hired', ['count' => $waiting]))->icon('heroicon-o-user-plus')->color('gray')
                ->visible($waiting > 0)
                ->requiresConfirmation()->modalDescription(EmployeeResource::t('import_hired_help'))
                ->action(fn () => Notification::make()->success()->title(EmployeeResource::t('imported', ['count' => Hr::importHired()]))->send()),
            CreateAction::make(),
        ];
    }
}
