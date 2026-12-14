<?php

use App\Http\Middleware\LanguagePrefix;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use QalamCourses\Http\CourseController;

$routes = function () {
    Route::withoutMiddleware('web')->middleware('frontend')->get('/courses', [CourseController::class, 'index'])->name('index');
    Route::withoutMiddleware('web')->middleware('frontend')->get('/courses/certificate/{code}', [CourseController::class, 'certificate'])->where('code', 'C-[A-Z0-9]{10}')->name('certificate');
    Route::get('/courses/{course}', [CourseController::class, 'show'])->name('show');
    Route::get('/courses/{course}/{lesson}', [CourseController::class, 'lesson'])->name('lesson');
};

Route::name('qalam-courses.')->group($routes);
Route::prefix('{locale}')->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('qalam-courses.localized.')->group($routes);

Route::prefix('qalam-courses')->middleware('throttle:30,1')->group(function () {
    Route::post('/enroll/{course}', [CourseController::class, 'enroll'])->whereNumber('course')->name('qalam-courses.enroll');
    Route::post('/complete/{lesson}', [CourseController::class, 'complete'])->whereNumber('lesson')->name('qalam-courses.complete');
});
