<?php

namespace QalamHr\Filament\Resources\Employees\Pages;

use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use QalamHr\Filament\Resources\Employees\EmployeeResource;
use QalamHr\Hr;
use QalamHr\Models\Document;
use QalamHr\Models\Employee;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ViewEmployee extends ViewRecord
{
    protected static string $resource = EmployeeResource::class;

    protected string $view = 'qalam-hr::employee';

    public function getTitle(): string
    {
        return (string) $this->record->name;
    }

    public function summary(): array
    {
        $employee = $this->record;

        return [
            'allowance' => Hr::allowance($employee),
            'used' => Hr::usedAnnual($employee),
            'balance' => Hr::balance($employee),
            'years' => $employee->yearsOfService(),
        ];
    }

    public function leaves(): Collection
    {
        return $this->record->leaves()->limit(30)->get();
    }

    public function documents(): Collection
    {
        return $this->record->documents()->get();
    }

    public function team(): Collection
    {
        return Employee::query()->where('manager_id', $this->record->id)->current()->orderBy('name')->get(['id', 'name', 'job_title']);
    }

    public function download(int $id): ?StreamedResponse
    {
        $document = Document::query()->where('employee_id', $this->record->id)->find($id);

        if (! $document || ! $document->hasFile()) {
            return null;
        }

        return Storage::disk(Document::DISK)->download($document->path, $document->file_name ?: basename($document->path));
    }

    protected function getHeaderActions(): array
    {
        return [
            EmployeeResource::leaveAction()->record($this->record),
            EmployeeResource::documentAction()->record($this->record),
            EditAction::make()->color('gray'),
        ];
    }
}
