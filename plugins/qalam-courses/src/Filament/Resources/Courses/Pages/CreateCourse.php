<?php

namespace QalamCourses\Filament\Resources\Courses\Pages;

use Filament\Resources\Pages\CreateRecord;
use QalamCourses\Filament\Resources\Courses\CourseResource;

class CreateCourse extends CreateRecord
{
    protected static string $resource = CourseResource::class;
}
