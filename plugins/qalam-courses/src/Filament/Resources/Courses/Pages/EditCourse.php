<?php

namespace QalamCourses\Filament\Resources\Courses\Pages;

use Filament\Resources\Pages\EditRecord;
use QalamCourses\Filament\Resources\Courses\CourseResource;

class EditCourse extends EditRecord
{
    protected static string $resource = CourseResource::class;
}
