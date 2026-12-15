<?php

use App\Core\Security\AntiBot;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use QalamJobs\Models\Application;
use QalamJobs\Models\Job;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-jobs'))->toBe([]);
});

function makeJob(array $attributes = []): Job
{
    return Job::query()->create($attributes + [
        'title' => 'مطور ويب', 'department' => 'التقنية', 'location' => 'الرياض', 'type' => 'full_time', 'workplace' => 'hybrid',
        'summary' => 'نبحث عن مطور Laravel', 'description' => "## المهام\n\n- بناء المزايا\n\n<script>alert(1)</script>",
    ]);
}

function cvFile(string $name = 'cv.pdf', ?string $content = null): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content ?? "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
}

function applyFor(Job $job, array $data = [], string $ip = '10.0.0.1')
{
    $token = AntiBot::token();
    test()->travel(10)->seconds();

    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->post('/qalam-jobs/apply/'.$job->slug, $data + [
        'name' => 'سارة أحمد', 'email' => 'sara@example.com', 'phone' => '0550000000', 'cover' => 'أحب العمل معكم',
        'cv' => cvFile(), '_t' => $token, '_locale' => 'ar',
    ], ['Accept' => 'application/json']);
}

it('lists open jobs, filters them and hides closed ones', function () {
    $open = makeJob();
    makeJob(['title' => 'محاسب', 'department' => 'المالية', 'type' => 'part_time']);
    makeJob(['title' => 'وظيفة منتهية', 'closes_at' => now()->subDay()]);
    makeJob(['title' => 'مسودة', 'is_active' => false]);

    $this->get('/jobs')->assertOk()->assertSee('مطور ويب')->assertSee('محاسب')->assertSee('دوام كامل')->assertDontSee('وظيفة منتهية')->assertDontSee('مسودة');
    $this->get('/jobs?department='.urlencode('المالية'))->assertOk()->assertSee('محاسب')->assertDontSee('مطور ويب');
    $this->get('/jobs?type=full_time')->assertOk()->assertSee('مطور ويب')->assertDontSee('محاسب');

    $page = $this->get('/jobs/'.$open->slug)->assertOk()->assertSee('بناء المزايا')->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('application/ld+json', false)->assertSee('"employmentType":"FULL_TIME"', false)->assertSee('name="cv"', false);

    expect(collect(\QalamJobs\Plugin::sitemap())->pluck('loc')->all())->toContain(url('/jobs'))->toContain($open->url());
});

it('shows a closed job without the form', function () {
    $job = makeJob(['closes_at' => now()->subHour()]);

    $this->get('/jobs/'.$job->slug)->assertOk()->assertSee('انتهى التقديم')->assertDontSee('name="cv"', false)->assertDontSee('application/ld+json', false);
    applyFor($job)->assertStatus(410);
});

it('takes an application with a CV and emails staff and the applicant', function () {
    $admin = User::factory()->role('admin')->create(['email' => 'boss@example.com']);
    $job = makeJob();

    applyFor($job)->assertOk()->assertJsonPath('ok', true);

    $application = Application::query()->firstOrFail();
    expect($application)->name->toBe('سارة أحمد')->status->toBe('new')->cv_name->toBe('cv.pdf')
        ->and(Storage::disk('local')->exists($application->cv_path))->toBeTrue()
        ->and($job->fresh()->applications_count)->toBe(1);

    $messages = app('mailer')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(2)
        ->and($messages[0]->getOriginalMessage()->getTo()[0]->getAddress())->toBe('boss@example.com')
        ->and($messages[0]->getOriginalMessage()->getSubject())->toContain('سارة أحمد')
        ->and($messages[1]->getOriginalMessage()->getTo()[0]->getAddress())->toBe('sara@example.com');

    $this->actingAs($admin)->get('/qalam-jobs/cv/'.$application->id)->assertOk()->assertDownload('cv.pdf');
    $this->actingAs(User::factory()->role('editor')->create())->get('/qalam-jobs/cv/'.$application->id)->assertForbidden();
});

it('refuses bad files and missing details', function () {
    $job = makeJob();

    applyFor($job, ['cv' => cvFile('cv.pdf', '<html><body>not a pdf</body></html>')])->assertStatus(422)->assertJsonPath('message', 'يجب أن تكون السيرة الذاتية ملف PDF أو Word حتى 5 ميجابايت.');
    applyFor($job, ['email' => 'nope', 'cv' => cvFile('cv.exe')], '10.0.0.2')->assertStatus(422);
    applyFor($job, ['link' => 'javascript:alert(1)'], '10.0.0.3')->assertStatus(422)->assertJsonPath('message', 'يجب أن يبدأ الرابط بـ https://.');

    expect(Application::query()->count())->toBe(0);
});

it('quietly drops bots and limits repeats', function () {
    $job = makeJob();

    $this->post('/qalam-jobs/apply/'.$job->slug, ['name' => 'Bot', 'email' => 'b@example.com', 'cv' => cvFile()], ['Accept' => 'application/json'])->assertOk();
    expect(Application::query()->count())->toBe(0);

    foreach (range(1, 3) as $i) {
        applyFor($job, [], '10.0.0.9')->assertOk();
    }

    applyFor($job, [], '10.0.0.9')->assertStatus(429);
    expect(Application::query()->count())->toBe(3);
});

it('lets staff manage applications and deletes their files', function () {
    $job = makeJob();
    applyFor($job)->assertOk();
    $application = Application::query()->firstOrFail();
    $admin = User::factory()->role('admin')->create();

    $this->actingAs($admin)->get('/admin/qalam-jobs')->assertOk()->assertSee('مطور ويب');
    $this->actingAs($admin)->get('/admin/qalam-job-applications')->assertOk()->assertSee('سارة أحمد');
    $this->actingAs($admin)->get('/admin/qalam-job-applications/'.$application->id)->assertOk()->assertSee('أحب العمل معكم');
    expect($application->fresh()->status)->toBe('reviewing');

    $this->actingAs(User::factory()->role('editor')->create());
    expect(\QalamJobs\Filament\Resources\Jobs\JobResource::canViewAny())->toBeTrue()
        ->and(\QalamJobs\Filament\Resources\Applications\ApplicationResource::canViewAny())->toBeFalse();

    $path = $application->cv_path;
    $application->delete();
    expect(Storage::disk('local')->exists($path))->toBeFalse()->and($job->fresh()->applications_count)->toBe(0);
});

it('deletes old applications on schedule', function () {
    $job = makeJob();
    applyFor($job)->assertOk();
    Application::query()->update(['created_at' => now()->subDays(400)]);

    $schedule = app(\Illuminate\Console\Scheduling\Schedule::class);
    app(PluginManager::class)->instance('qalam-jobs')->schedule($schedule);
    collect($schedule->events())->first(fn ($e) => $e->description === 'qalam-jobs:prune')->run(app());

    expect(Application::query()->count())->toBe(0);
});

it('serves the English pages', function () {
    app(App\Core\Settings\Settings::class)->set('general.default_locale', 'ar');
    app(App\Core\Settings\Settings::class)->set('languages.enabled', ['ar', 'en']);
    $job = makeJob(['title' => 'Web developer']);

    $this->get('/en/jobs')->assertOk()->assertSee('Careers')->assertSee(url('/en/jobs/'.$job->slug), false);
    $this->get('/en/jobs/'.$job->slug)->assertOk()->assertSee('Apply for this job')->assertSee('Full time');
    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('<loc>'.e(url('/en/jobs')).'</loc>', false)
        ->assertSee('<loc>'.e($job->url('en')).'</loc>', false)
        ->assertSee('<xhtml:link rel="alternate" hreflang="en" href="'.e($job->url('en')).'"/>', false)
        ->assertSee('<xhtml:link rel="alternate" hreflang="ar" href="'.e(str_replace('/en/', '/', $job->url('en'))).'"/>', false);
});

it('saves a job from the dashboard', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $job = makeJob();

    \Livewire\Livewire::test(\QalamJobs\Filament\Resources\Jobs\Pages\EditJob::class, ['record' => $job->getRouteKey()])
        ->fillForm(['title' => 'مطور ويب أول', 'department' => 'المنتجات', 'location' => 'جدة', 'type' => 'contract', 'workplace' => 'remote', 'salary' => '15,000 ريال', 'closes_at' => '2027-01-31 17:00', 'summary' => 'خبرة خمس سنوات', 'description' => "## المهام\n\n- قيادة الفريق", 'is_active' => false, 'sort' => 3])
        ->call('save')
        ->assertHasNoFormErrors();

    $job = $job->fresh();
    expect($job->title)->toBe('مطور ويب أول')->and($job->department)->toBe('المنتجات')->and($job->location)->toBe('جدة')
        ->and($job->type)->toBe('contract')->and($job->workplace)->toBe('remote')->and($job->salary)->toBe('15,000 ريال')
        ->and($job->closes_at->setTimezone(app(\App\Core\Dates\QalamDate::class)->settings()->timezone)->format('Y-m-d H:i'))->toBe('2027-01-31 17:00')->and($job->description)->toBe("## المهام\n\n- قيادة الفريق")
        ->and((bool) $job->is_active)->toBeFalse()->and((int) $job->sort)->toBe(3);

    \Livewire\Livewire::test(\QalamJobs\Filament\Resources\Jobs\Pages\EditJob::class, ['record' => $job->getRouteKey()])
        ->fillForm(['title' => ''])->call('save')->assertHasFormErrors(['title' => 'required']);
});

it('announces an applicant moved to hired once', function () {
    $seen = [];
    \App\Plugins\Hooks::action('qalam-jobs.hired', function (Application $application) use (&$seen) {
        $seen[] = $application->id;
    });
    $application = makeJob()->applications()->create(['name' => 'سارة', 'email' => 'sara@example.com', 'status' => 'new']);

    $application->update(['status' => 'interview']);
    $application->update(['status' => 'hired']);
    $application->update(['notes' => 'بدأت العمل']);

    expect($seen)->toBe([$application->id]);
});
