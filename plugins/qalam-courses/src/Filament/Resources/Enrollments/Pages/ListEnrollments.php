<?php

namespace QalamCourses\Filament\Resources\Enrollments\Pages;

use Filament\Resources\Pages\ListRecords;
use QalamCourses\Filament\Resources\Enrollments\EnrollmentResource;

class ListEnrollments extends ListRecords
{
    protected static string $resource = EnrollmentResource::class;
}
