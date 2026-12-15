<?php

use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use QalamHr\Filament\Resources\Employees\EmployeeResource;
use QalamHr\Filament\Resources\Employees\Pages\CreateEmployee;
use QalamHr\Filament\Resources\Employees\Pages\ListEmployees;
use QalamHr\Filament\Resources\Employees\Pages\ViewEmployee;
use QalamHr\Filament\Resources\Leaves\Pages\ManageLeaves;
use QalamHr\Hr;
use QalamHr\Models\Document;
use QalamHr\Models\Employee;
use QalamHr\Models\Leave;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    config(['mail.default' => 'array']);
    expect(app(PluginManager::class)->activate('qalam-hr'))->toBe([]);
});

function hrSettings(array $values): void
{
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-hr', $values);
}

function hrMails(): array
{
    return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all();
}

function hiredApplicant(string $email = 'sara@example.com'): \QalamJobs\Models\Application
{
    $job = \QalamJobs\Models\Job::query()->create(['title' => 'مطورة ويب', 'type' => 'full_time', 'workplace' => 'onsite']);
    Storage::disk('local')->put('qalam-jobs/cv-test.pdf', "%PDF-1.4\n%%EOF");

    return $job->applications()->create(['name' => 'سارة أحمد', 'email' => $email, 'phone' => '0550000000', 'status' => 'interview', 'cv_path' => 'qalam-jobs/cv-test.pdf', 'cv_name' => 'sara-cv.pdf']);
}

it('adds an applicant moved to hired as an onboarding employee with their CV, once', function () {
    expect(app(PluginManager::class)->activate('qalam-jobs'))->toBe([]);
    $created = [];
    Hooks::action('qalam-hr.employee_created', function (Employee $employee) use (&$created) {
        $created[] = $employee->id;
    });
    $application = hiredApplicant();

    $application->update(['status' => 'hired']);
    $employee = Employee::query()->sole();

    expect($employee)->name->toBe('سارة أحمد')->email->toBe('sara@example.com')->job_title->toBe('مطورة ويب')
        ->status->toBe('onboarding')->number->toBe('EMP-0001')->application_id->toBe($application->id)
        ->and($created)->toBe([$employee->id]);

    $cv = $employee->documents()->sole();
    expect($cv->file_name)->toBe('sara-cv.pdf')->and(Storage::disk('local')->get($cv->path))->toBe("%PDF-1.4\n%%EOF");

    $application->delete();
    expect(Storage::disk('local')->exists($cv->path))->toBeTrue();

    $again = hiredApplicant('nora@example.com');
    $again->update(['status' => 'hired']);
    $again->update(['status' => 'hired', 'notes' => 'x']);
    expect(Employee::query()->count())->toBe(2)->and(Employee::query()->latest('id')->first()->number)->toBe('EMP-0002');
});

it('leaves hired applicants alone when the setting is off and adds them later on request', function () {
    expect(app(PluginManager::class)->activate('qalam-jobs'))->toBe([]);
    hrSettings(['from_jobs' => false, 'weekend' => 'fri_sat', 'document_days' => 30]);
    hiredApplicant()->update(['status' => 'hired']);

    expect(Employee::query()->count())->toBe(0)->and(Hr::hiredWaiting())->toBe(1);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(ListEmployees::class)->assertActionVisible('import')->callAction('import');

    expect(Employee::query()->count())->toBe(1)->and(Hr::hiredWaiting())->toBe(0)->and(Hr::importHired())->toBe(0);
});

it('works without the Jobs plugin', function () {
    expect(Hr::jobsActive())->toBeFalse()->and(Hr::hiredWaiting())->toBe(0)->and(Hr::importHired())->toBe(0)
        ->and(Hr::fromApplication(null))->toBeNull();

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(ListEmployees::class)->assertActionHidden('import');
});

it('counts leave days without the weekend and keeps the annual balance', function () {
    $employee = Employee::query()->create(['name' => 'خالد', 'hired_on' => now()->subYears(2)->toDateString()]);
    $thursday = Carbon::parse('2026-12-17');

    expect(Hr::workingDays($thursday, $thursday->copy()->addDays(3)))->toBe(2)
        ->and(Hr::allowance($employee))->toBe(21);

    $employee->update(['hired_on' => now()->subYears(6)->toDateString()]);
    expect(Hr::allowance($employee->fresh()))->toBe(30);
    $employee->update(['annual_leave' => 25]);
    expect(Hr::allowance($employee->fresh()))->toBe(25);

    $start = now()->startOfYear()->addDays(10);
    $leave = $employee->leaves()->create(['type' => 'annual', 'starts_on' => $start->copy()->addDays(6)->toDateString(), 'ends_on' => $start->toDateString()]);
    expect($leave->starts_on->lt($leave->ends_on))->toBeTrue()->and($leave->days)->toBe(Hr::workingDays($start, $start->copy()->addDays(6)))
        ->and(Hr::usedAnnual($employee))->toBe(0);

    Hr::decide($leave, true);
    expect(Hr::balance($employee->fresh()))->toBe(25 - $leave->days);

    hrSettings(['from_jobs' => true, 'weekend' => 'sat_sun', 'document_days' => 30]);
    expect(Hr::workingDays($thursday, $thursday->copy()->addDays(3)))->toBe(2)
        ->and(Hr::workingDays(Carbon::parse('2026-12-18'), Carbon::parse('2026-12-18')))->toBe(1);
});

it('lets an admin approve or reject leave, emails the employee and announces it', function () {
    $admin = User::factory()->role('admin')->create();
    $this->actingAs($admin);
    $decided = [];
    Hooks::action('qalam-hr.leave_decided', function (Leave $leave) use (&$decided) {
        $decided[] = $leave->status;
    });
    $employee = Employee::query()->create(['name' => 'منى', 'email' => 'mona@example.com']);
    $first = $employee->leaves()->create(['type' => 'annual', 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-22']);
    $second = $employee->leaves()->create(['type' => 'sick', 'starts_on' => '2026-12-27', 'ends_on' => '2026-12-27']);

    Livewire::test(ManageLeaves::class)
        ->callTableAction('approve', $first)->assertHasNoTableActionErrors()
        ->callTableAction('reject', $second)->assertHasNoTableActionErrors();

    expect($first->fresh())->status->toBe('approved')->decided_by->toBe($admin->id)
        ->and($second->fresh()->status)->toBe('rejected')
        ->and($decided)->toBe(['approved', 'rejected'])
        ->and(hrMails())->toHaveCount(2)
        ->and(hrMails()[0]->getOriginalMessage()->getTo()[0]->getAddress())->toBe('mona@example.com');
});

it('records leave and documents from the employee page', function () {
    $this->actingAs(User::factory()->role('admin')->create());
    $employee = Employee::query()->create(['name' => 'فهد', 'email' => 'fahad@example.com']);

    Livewire::test(ViewEmployee::class, ['record' => $employee->getRouteKey()])
        ->assertOk()
        ->callAction('leave', ['type' => 'annual', 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-21', 'status' => 'approved', 'reason' => 'سفر'])
        ->assertHasNoActionErrors()
        ->callAction('document', ['title' => 'الإقامة', 'expires_on' => now()->addDays(10)->toDateString()])
        ->assertHasNoActionErrors();

    expect($employee->leaves()->sole())->status->toBe('approved')->days->toBe(2)
        ->and($employee->documents()->sole()->title)->toBe('الإقامة');
});

it('emails admins once about documents that expire soon', function () {
    User::factory()->role('admin')->create(['email' => 'boss@example.com']);
    User::factory()->role('editor')->create(['email' => 'editor@example.com']);
    $employee = Employee::query()->create(['name' => 'ريم']);
    $left = Employee::query()->create(['name' => 'سابق', 'status' => 'left']);
    $soon = $employee->documents()->create(['title' => 'الإقامة', 'expires_on' => now()->addDays(12)->toDateString()]);
    $employee->documents()->create(['title' => 'جواز السفر', 'expires_on' => now()->addYear()->toDateString()]);
    $left->documents()->create(['title' => 'الإقامة', 'expires_on' => now()->addDays(3)->toDateString()]);

    expect(Hr::remindDocuments())->toBe(1)->and(hrMails())->toHaveCount(1)
        ->and(hrMails()[0]->getOriginalMessage()->getTo()[0]->getAddress())->toBe('boss@example.com')
        ->and(hrMails()[0]->getOriginalMessage()->getTextBody())->toContain('ريم')
        ->and(Hr::remindDocuments())->toBe(0);

    $soon->update(['expires_on' => now()->addDays(20)->toDateString()]);
    expect($soon->fresh()->reminded_at)->toBeNull();
});

it('creates employees from the form and keeps HR to admins', function () {
    $this->actingAs(User::factory()->role('admin')->create());

    Livewire::test(CreateEmployee::class)
        ->fillForm(['name' => 'عبدالله', 'email' => 'a@example.com', 'contract_type' => 'full_time', 'status' => 'active', 'salary' => 9000])
        ->call('create')->assertHasNoFormErrors();
    Livewire::test(CreateEmployee::class)->fillForm(['name' => ''])->call('create')->assertHasFormErrors(['name' => 'required']);

    $employee = Employee::query()->sole();
    expect($employee->number)->toBe('EMP-0001');
    $employee->documents()->create(['title' => 'عقد', 'path' => 'qalam-hr/x/contract.pdf', 'file_name' => 'contract.pdf']);
    Storage::disk('local')->put('qalam-hr/x/contract.pdf', 'pdf');

    foreach (['/admin/qalam-hr-employees', '/admin/qalam-hr-employees/create', '/admin/qalam-hr-employees/'.$employee->id, '/admin/qalam-hr-employees/'.$employee->id.'/edit', '/admin/qalam-hr-leaves', '/admin/qalam-hr-documents', '/admin/qalam-hr-departments'] as $url) {
        $this->get($url)->assertOk();
    }

    $employee->delete();
    expect(Storage::disk('local')->exists('qalam-hr/x/contract.pdf'))->toBeFalse();

    $this->actingAs(User::factory()->role('editor')->create());
    expect($this->get('/admin/qalam-hr-employees')->status())->toBeIn([302, 403]);
});
