<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamCourses\Models\Course;
use QalamCourses\Models\Enrollment;
use QalamCourses\Models\Lesson;
use QalamMemberships\Models\Member;
use QalamMemberships\Models\Plan;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-memberships'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-courses'))->toBe([]);
    $this->free = Plan::query()->create(['name' => 'مجانية', 'is_free' => true, 'sort' => 1]);
    $this->gold = Plan::query()->create(['name' => 'ذهبية', 'is_free' => false, 'price' => '49 ريال', 'duration_days' => 30, 'sort' => 2]);
    $this->course = Course::query()->create(['title' => 'أساسيات Laravel', 'summary' => 'دورة للمبتدئين', 'description' => "## ماذا ستتعلم\n\n- المسارات\n\n<script>alert(1)</script>", 'level' => 'beginner']);
    $this->one = Lesson::query()->create(['course_id' => $this->course->id, 'title' => 'مقدمة', 'body' => 'أهلاً بك', 'is_preview' => true, 'sort' => 1, 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'minutes' => 5]);
    $this->two = Lesson::query()->create(['course_id' => $this->course->id, 'title' => 'المسارات', 'body' => 'نص المسارات', 'sort' => 2, 'quiz' => [
        ['question' => 'ما ملف المسارات؟', 'options' => [['text' => 'routes/web.php', 'correct' => true], ['text' => 'index.html', 'correct' => false]]],
        ['question' => 'سؤال ناقص', 'options' => [['text' => 'وحيد', 'correct' => true]]],
    ]]);
    $this->three = Lesson::query()->create(['course_id' => $this->course->id, 'title' => 'الخاتمة', 'body' => 'نهاية الدورة', 'sort' => 3]);
});

function qcMember(?Plan $plan, string $email = 'learner@example.com'): Member
{
    return Member::query()->create(['name' => 'نورة القحطاني', 'email' => $email, 'password' => 'secret-pass', 'plan_id' => $plan?->id, 'status' => 'active']);
}

it('lists courses and adds them to the sitemap', function () {
    Course::query()->create(['title' => 'دورة مخفية', 'is_active' => false]);

    $this->get('/courses')->assertOk()->assertSee('أساسيات Laravel')->assertSee('3 دروس')->assertSee('مبتدئ')->assertDontSee('دورة مخفية');
    expect($this->course->fresh()->lessons_count)->toBe(3)
        ->and(collect(\QalamCourses\Plugin::get()->sitemap())->pluck('loc')->all())->toContain(url('/courses'))->toContain($this->course->url());

    $this->get('/courses/'.$this->course->slug)->assertOk()->assertSee('ماذا ستتعلم')->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('"@type":"Course"', false)->assertSee('تسجيل الدخول')->assertSee('معاينة مجانية');
});

it('opens preview lessons to everyone and locks the rest', function () {
    $this->get($this->one->url())->assertOk()->assertSee('أهلاً بك')->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false)->assertSee('درس معاينة مجاني');
    $this->get($this->two->url())->assertRedirect($this->course->url().'?locked=1');

    $this->actingAs(qcMember($this->free), 'member');
    $this->get($this->two->url())->assertRedirect($this->course->url().'?locked=1');
    $this->get($this->course->url().'?locked=1')->assertOk()->assertSee('التحق بالدورة لتفتح هذا الدرس')->assertSee('الالتحاق بالدورة');
});

it('needs a signed-in member on an allowed plan to enroll', function () {
    $this->course->update(['plan_ids' => [$this->gold->id]]);

    $this->post('/qalam-courses/enroll/'.$this->course->id)->assertRedirect(url('/members/login').'?return='.rawurlencode('/courses/'.$this->course->slug));

    $this->actingAs(qcMember($this->free), 'member');
    $this->get($this->course->url())->assertOk()->assertSee('ذهبية');
    $this->post('/qalam-courses/enroll/'.$this->course->id)->assertRedirect($this->course->url().'?plan=1');
    expect(Enrollment::query()->count())->toBe(0);

    $this->flushSession();
    $this->actingAs(qcMember($this->gold, 'gold@example.com'), 'member');
    $this->post('/qalam-courses/enroll/'.$this->course->id)->assertRedirect($this->one->url());
    $this->post('/qalam-courses/enroll/'.$this->course->id)->assertRedirect($this->one->url());
    expect(Enrollment::query()->count())->toBe(1)->and($this->course->fresh()->enrollments_count)->toBe(1);
});

it('tracks progress, grades quizzes and issues a certificate', function () {
    $member = qcMember($this->free);
    $this->actingAs($member, 'member');
    $this->post('/qalam-courses/enroll/'.$this->course->id);

    expect($this->two->fresh()->quiz)->toHaveCount(1);

    $this->post('/qalam-courses/complete/'.$this->one->id)->assertRedirect($this->two->url());
    $this->get($this->two->url())->assertOk()->assertSee('ما ملف المسارات؟')->assertSee('تقدمك: 33٪');

    $this->post('/qalam-courses/complete/'.$this->two->id, ['answers' => [1]])->assertRedirect($this->two->url().'?score=0#quiz');
    $this->get($this->two->url().'?score=0')->assertSee('حصلت على 0٪ والمطلوب 70٪')->assertSee('<p class="qc-note qc-warn" role="alert"', false)->assertDontSee('qc-note qc-ok', false);
    $this->post('/qalam-courses/complete/'.$this->two->id, ['answers' => [0]])->assertRedirect($this->three->url());

    $this->post('/qalam-courses/complete/'.$this->three->id)->assertRedirect($this->three->url().'?finished=1#done');
    $enrollment = Enrollment::query()->firstOrFail();
    expect($enrollment->completed_at)->not->toBeNull()->and($enrollment->certificate_code)->toMatch('/^C-[A-Z0-9]{10}$/')
        ->and($enrollment->progress())->toBe(100)->and($enrollment->scores[$this->two->id])->toBe(100);

    $mail = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    expect($mail->getTo()[0]->getAddress())->toBe('learner@example.com')->and($mail->getTextBody())->toContain('/courses/certificate/'.$enrollment->certificate_code);

    $this->get($this->three->url().'?finished=1')->assertSee('أتممت الدورة')->assertSee('عرض شهادتك');
    auth('member')->logout();
    $this->get('/courses/certificate/'.$enrollment->certificate_code)->assertOk()->assertSee('نورة القحطاني')->assertSee('أساسيات Laravel')->assertHeader('X-Robots-Tag', 'noindex');
    $this->get('/courses/certificate/C-AAAAAAAAAA')->assertNotFound();
    $this->get('/courses/certificate/'.$enrollment->certificate_code)->assertSee('«أساسيات Laravel»');
    app(Settings::class)->set('general.default_locale', 'ar');
    app(Settings::class)->set('languages.enabled', ['ar', 'en']);
    $this->get('/en/courses/certificate/'.$enrollment->certificate_code)->assertOk()->assertSee('has completed the course')->assertSee('“أساسيات Laravel”')->assertDontSee('«');
});

it('keeps lessons in order when asked', function () {
    app(Settings::class)->set('plugin.qalam-courses', ['in_order' => true]);
    $this->actingAs(qcMember($this->free), 'member');
    $this->post('/qalam-courses/enroll/'.$this->course->id);

    $this->get($this->three->url())->assertRedirect($this->course->url().'?order=1');
    $this->post('/qalam-courses/complete/'.$this->three->id)->assertRedirect($this->course->url().'?order=1');
    $this->post('/qalam-courses/complete/'.$this->one->id);
    $this->get($this->two->url())->assertOk();
});

it('turns YouTube and Vimeo links into players and nothing else', function () {
    $embed = fn (string $url) => (new Lesson(['video_url' => $url]))->embedUrl();

    expect($embed('https://youtu.be/dQw4w9WgXcQ'))->toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0')
        ->and($embed('https://www.youtube.com/shorts/dQw4w9WgXcQ'))->toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0')
        ->and($embed('https://vimeo.com/123456789'))->toBe('https://player.vimeo.com/video/123456789')
        ->and($embed('https://vimeo.com/123456789/abcdef1234'))->toBe('https://player.vimeo.com/video/123456789?h=abcdef1234')
        ->and($embed('https://evil.example/youtube.com/watch?v=dQw4w9WgXcQ'))->toBeNull();

    $this->one->update(['video_url' => 'javascript:alert(1)']);
    expect($this->one->fresh()->video_url)->toBeNull();
});

it('gives editors the courses and keeps learners for staff', function () {
    $member = qcMember($this->free);
    Enrollment::query()->create(['course_id' => $this->course->id, 'member_id' => $member->id, 'completed' => [$this->one->id]]);
    $admin = User::factory()->role('admin')->create();

    $this->actingAs($admin)->get('/admin/qalam-courses')->assertOk()->assertSee('أساسيات Laravel');
    $this->actingAs($admin)->get('/admin/qalam-courses/'.$this->course->id.'/edit')->assertOk()->assertSee('عنوان الدورة')->assertSee('lessons-relation-manager', false);
    \Livewire\Livewire::test(\QalamCourses\Filament\Resources\Courses\RelationManagers\LessonsRelationManager::class, ['ownerRecord' => $this->course, 'pageClass' => \QalamCourses\Filament\Resources\Courses\Pages\EditCourse::class])
        ->assertOk()->assertCanSeeTableRecords([$this->one, $this->two, $this->three]);
    $this->actingAs($admin)->get('/admin/qalam-course-learners')->assertOk()->assertSee('نورة القحطاني')->assertSee('33%');

    $this->actingAs(User::factory()->role('editor')->create());
    expect(\QalamCourses\Filament\Resources\Courses\CourseResource::canViewAny())->toBeTrue()
        ->and(\QalamCourses\Filament\Resources\Enrollments\EnrollmentResource::canViewAny())->toBeFalse();
});

it('serves the English pages', function () {
    app(Settings::class)->set('general.default_locale', 'ar');
    app(Settings::class)->set('languages.enabled', ['ar', 'en']);

    $this->get('/en/courses')->assertOk()->assertSee('Courses')->assertSee('3 lessons');
    $this->get('/en/courses/'.$this->course->slug)->assertOk()->assertSee('Course contents')->assertSee('Free preview');
    $this->get('/sitemap.xml')->assertOk()
        ->assertSee('<loc>'.e(url('/en/courses')).'</loc>', false)
        ->assertSee('<loc>'.e($this->course->url('en')).'</loc>', false)
        ->assertSee('<xhtml:link rel="alternate" hreflang="en" href="'.e($this->course->url('en')).'"/>', false)
        ->assertSee('<xhtml:link rel="alternate" hreflang="ar" href="'.e(str_replace('/en/', '/', $this->course->url('en'))).'"/>', false);
});

it('saves a course and its lessons from the dashboard', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $undo = \Filament\Forms\Components\Repeater::fake();

    \Livewire\Livewire::test(\QalamCourses\Filament\Resources\Courses\Pages\EditCourse::class, ['record' => $this->course->getRouteKey()])
        ->fillForm(['title' => 'أساسيات Laravel 13', 'summary' => 'دورة محدثة', 'level' => 'intermediate', 'plan_ids' => [$this->gold->id], 'certificate' => false, 'sort' => 4])
        ->call('save')
        ->assertHasNoFormErrors();

    $course = $this->course->fresh();
    expect($course->title)->toBe('أساسيات Laravel 13')->and($course->summary)->toBe('دورة محدثة')->and($course->level)->toBe('intermediate')
        ->and(array_map('intval', (array) $course->plan_ids))->toBe([$this->gold->id])->and((bool) $course->certificate)->toBeFalse()->and((int) $course->sort)->toBe(4);

    $lessons = \Livewire\Livewire::test(\QalamCourses\Filament\Resources\Courses\RelationManagers\LessonsRelationManager::class, ['ownerRecord' => $course, 'pageClass' => \QalamCourses\Filament\Resources\Courses\Pages\EditCourse::class]);
    $lessons->callTableAction('create', data: [
        'title' => 'النماذج', 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'minutes' => 12, 'is_preview' => false, 'body' => 'نص النماذج', 'pass_mark' => 50,
        'quiz' => [['question' => 'ما أمر إنشاء نموذج؟', 'options' => [['text' => 'make:model', 'correct' => true], ['text' => 'make:view', 'correct' => false]]]],
    ])->assertHasNoTableActionErrors();

    $lesson = Lesson::query()->where('title', 'النماذج')->firstOrFail();
    expect($lesson->course_id)->toBe($course->id)->and((int) $lesson->minutes)->toBe(12)->and((int) $lesson->pass_mark)->toBe(50)
        ->and($lesson->quiz[0]['question'])->toBe('ما أمر إنشاء نموذج؟')->and($lesson->quiz[0]['options'][0]['correct'])->toBeTrue()
        ->and($lesson->hasQuiz())->toBeTrue();

    $lessons->callTableAction('edit', $lesson, data: ['title' => 'النماذج والعلاقات', 'is_preview' => true])->assertHasNoTableActionErrors();
    expect($lesson->fresh()->title)->toBe('النماذج والعلاقات')->and((bool) $lesson->fresh()->is_preview)->toBeTrue()
        ->and($lesson->fresh()->quiz[0]['question'])->toBe('ما أمر إنشاء نموذج؟');

    $undo();
});
