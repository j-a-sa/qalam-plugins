<?php

namespace QalamCourses\Filament\Resources\Courses\Pages;

use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use QalamCourses\Filament\Resources\Courses\CourseResource;

class ListCourses extends ListRecords
{
    protected static string $resource = CourseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('page')->label(__('qalam-courses::messages.open_page'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                ->url(fn () => Locales::url('/courses'), shouldOpenInNewTab: true),
            CreateAction::make(),
        ];
    }
}
