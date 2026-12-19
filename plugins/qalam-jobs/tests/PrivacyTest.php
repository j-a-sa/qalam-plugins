<?php

use App\Core\Privacy\PersonalData;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use QalamJobs\Models\Application;
use QalamJobs\Models\Job;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('deletes a person\'s applications and their CV files', function () {
    expect(app(PluginManager::class)->activate('qalam-jobs'))->toBe([]);
    Storage::fake(Application::DISK);
    $job = Job::query()->create(['title' => 'مطور', 'department' => 'التقنية', 'location' => 'الرياض', 'type' => 'full_time', 'workplace' => 'onsite', 'summary' => 'x', 'description' => 'x']);
    Storage::disk(Application::DISK)->put('qalam-jobs/cv.pdf', '%PDF');
    Application::query()->create(['job_id' => $job->id, 'name' => 'سارة', 'email' => 'sara@example.com', 'phone' => '0550000000', 'cv_path' => 'qalam-jobs/cv.pdf', 'cv_name' => 'cv.pdf', 'status' => 'new']);

    expect(PersonalData::export('sara@example.com')['groups']['qalam-jobs']['items'][0])->toMatchArray(['name' => 'سارة', 'cv_name' => 'cv.pdf'])
        ->and(PersonalData::erase('sara@example.com')['qalam-jobs']['erased'])->toBe(1)
        ->and(Application::query()->count())->toBe(0)
        ->and(Storage::disk(Application::DISK)->exists('qalam-jobs/cv.pdf'))->toBeFalse();
});
