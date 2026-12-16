<?php

namespace QalamHr\Filament\Resources\Employees\Pages;

use App\Plugins\Hooks;
use Filament\Resources\Pages\CreateRecord;
use QalamHr\Filament\Resources\Employees\EmployeeResource;
use Throwable;

class CreateEmployee extends CreateRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function afterCreate(): void
    {
        try {
            Hooks::doAction('qalam-hr.employee_created', $this->record);
        } catch (Throwable $e) {
            report($e);
        }
    }

    protected function getRedirectUrl(): string
    {
        return EmployeeResource::getUrl('view', ['record' => $this->record]);
    }
}
