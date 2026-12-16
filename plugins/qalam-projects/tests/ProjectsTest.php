<?php

use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use QalamProjects\Filament\Resources\Projects\Pages\CreateProject;
use QalamProjects\Filament\Resources\Projects\Pages\ViewProject;
use QalamProjects\Filament\Resources\Projects\ProjectResource;
use QalamProjects\Filament\Resources\Time\Pages\ManageTime;
use QalamProjects\Filament\Resources\Time\TimeEntryResource;
use QalamProjects\Models\Project;
use QalamProjects\Models\Task;
use QalamProjects\Models\TimeEntry;
use QalamProjects\Projects;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    expect(app(PluginManager::class)->activate('qalam-projects'))->toBe([]);
    $this->admin = User::factory()->role('admin')->create(['name' => 'سارة']);
});

it('creates a project with a team and runs its task board', function () {
    $this->actingAs($this->admin);
    $editor = User::factory()->role('editor')->create(['name' => 'خالد']);

    Livewire::test(CreateProject::class)
        ->fillForm(['name' => 'موقع شركة الندى', 'code' => 'nada-web', 'status' => 'active', 'client_name' => 'شركة الندى', 'client_email' => 'INFO@nada.sa', 'budget_hours' => 40, 'hourly_rate' => 250, 'members' => [$editor->id]])
        ->call('create')->assertHasNoFormErrors();

    $project = Project::query()->sole();
    expect($project->code)->toBe('NADA-WEB')->and($project->client_email)->toBe('info@nada.sa')->and($project->manager_id)->toBe($this->admin->id)
        ->and($project->members()->pluck('users.id')->all())->toBe([$editor->id]);

    Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
        ->callAction('task', ['title' => 'تصميم الصفحة الرئيسية', 'status' => 'todo', 'assigned_to' => $editor->id])
        ->callAction('task', ['title' => 'ربط النطاق', 'status' => 'doing']);
    $this->get(ProjectResource::getUrl('view', ['record' => $project]))->assertOk()->assertSee('تصميم الصفحة الرئيسية')->assertSee('خالد');

    $task = Task::query()->where('title', 'ربط النطاق')->sole();
    Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])->call('move', $task->id, 'done');
    expect($task->fresh()->status)->toBe('done')->and($task->fresh()->done_at)->not->toBeNull();

    Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
        ->callAction('editTask', ['title' => 'ربط النطاق والبريد', 'status' => 'review'], ['task' => $task->id]);
    Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
        ->callAction('deleteTask', [], ['task' => Task::query()->where('title', 'تصميم الصفحة الرئيسية')->value('id')]);
    expect(Task::query()->pluck('status', 'title')->all())->toBe(['ربط النطاق والبريد' => 'review']);

    $other = Project::query()->create(['name' => 'مشروع آخر']);
    $foreign = $other->tasks()->create(['title' => 'مهمة غريبة']);
    Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])->call('move', $foreign->id, 'done');
    expect($foreign->fresh()->status)->toBe('todo');
});

it('logs time by hand and by timer with rounding', function () {
    $this->actingAs($this->admin);
    app(\App\Core\Settings\Settings::class)->set('plugin.qalam-projects', ['round_minutes' => '15']);
    $project = Project::query()->create(['name' => 'تطبيق', 'billable' => false]);
    $task = $project->tasks()->create(['title' => 'واجهة الدخول']);

    expect(Projects::minutesFrom('1:30'))->toBe(90)->and(Projects::minutesFrom('2.25'))->toBe(135)->and(Projects::minutesFrom('1,5'))->toBe(90)
        ->and(Projects::hours(135))->toBe('2:15');

    Livewire::test(ManageTime::class)
        ->callAction('create', ['project_id' => $project->id, 'task_id' => $task->id, 'work_date' => now()->toDateString(), 'duration' => '1:30', 'note' => 'تصميم', 'billable' => false])
        ->assertHasNoActionErrors();
    Livewire::test(ManageTime::class)->callAction('create', ['project_id' => $project->id, 'work_date' => now()->toDateString(), 'duration' => 'abc'])->assertHasActionErrors(['duration']);

    $this->travelTo(now()->setTime(10, 0));
    Livewire::test(ManageTime::class)->callAction('start', ['project_id' => $project->id, 'task_id' => $task->id]);
    expect(Projects::running())->not->toBeNull()->and(Projects::running()->billable)->toBeFalse();

    $this->travel(17)->minutes();
    Livewire::test(ManageTime::class)->assertActionVisible('stop')->callAction('stop');
    expect(Projects::running())->toBeNull()
        ->and(TimeEntry::query()->orderBy('id')->pluck('minutes')->all())->toBe([90, 30])
        ->and($project->minutes())->toBe(120);

    $other = Project::query()->create(['name' => 'آخر']);
    Projects::start($this->admin, $project);
    $this->travel(5)->minutes();
    Projects::start($this->admin, $other);
    expect(TimeEntry::query()->running()->count())->toBe(1)->and(TimeEntry::query()->running()->value('project_id'))->toBe($other->id)
        ->and((int) $project->entries()->latest('id')->value('minutes'))->toBe(15);
});

it('keeps team members to their own projects and time', function () {
    $editor = User::factory()->role('editor')->create();
    $mine = Project::query()->create(['name' => 'مشروعي']);
    $mine->members()->attach($editor->id);
    $hidden = Project::query()->create(['name' => 'مشروع سري']);
    $others = TimeEntry::query()->create(['project_id' => $mine->id, 'user_id' => $this->admin->id, 'work_date' => now()->toDateString(), 'minutes' => 60]);

    $this->actingAs($editor);
    $this->get(ProjectResource::getUrl('index'))->assertOk()->assertSee('مشروعي')->assertDontSee('مشروع سري');
    $this->get(ProjectResource::getUrl('view', ['record' => $mine]))->assertOk();
    $this->get(ProjectResource::getUrl('view', ['record' => $hidden]))->assertNotFound();
    $this->get(ProjectResource::getUrl('create'))->assertForbidden();
    $this->get(ProjectResource::getUrl('edit', ['record' => $mine]))->assertForbidden();
    expect(Projects::projectOptions())->toBe([$mine->id => 'مشروعي']);

    Livewire::test(ManageTime::class)
        ->callAction('create', ['project_id' => $mine->id, 'work_date' => now()->toDateString(), 'duration' => '2'])
        ->assertCanNotSeeTableRecords([$others]);
    expect(TimeEntry::query()->where('user_id', $editor->id)->value('minutes'))->toBe(120)
        ->and(TimeEntryResource::canEdit($others))->toBeFalse();

    expect(fn () => Projects::start($editor, $hidden))->toThrow(RuntimeException::class);
    Livewire::test(ViewProject::class, ['record' => $mine->getRouteKey()])->assertActionHidden('invoice')->assertActionVisible('log');
});

it('turns unbilled hours into one draft invoice when Invoices is active', function () {
    $this->actingAs($this->admin);
    $project = Project::query()->create(['name' => 'متجر الورد', 'client_name' => 'محل الورد', 'client_email' => 'rose@example.com', 'hourly_rate' => 200]);
    $design = $project->tasks()->create(['title' => 'التصميم']);
    TimeEntry::query()->create(['project_id' => $project->id, 'task_id' => $design->id, 'user_id' => $this->admin->id, 'work_date' => '2026-12-01', 'minutes' => 90]);
    TimeEntry::query()->create(['project_id' => $project->id, 'task_id' => $design->id, 'user_id' => $this->admin->id, 'work_date' => '2026-12-02', 'minutes' => 60]);
    TimeEntry::query()->create(['project_id' => $project->id, 'user_id' => $this->admin->id, 'work_date' => '2026-12-03', 'minutes' => 30]);
    TimeEntry::query()->create(['project_id' => $project->id, 'user_id' => $this->admin->id, 'work_date' => '2026-12-03', 'minutes' => 45, 'billable' => false]);

    expect(fn () => Projects::invoice($project))->toThrow(RuntimeException::class);
    Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])->assertActionHidden('invoice');

    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-invoice'))->toBe([]);
    \QalamInvoice\Config::save(['mode' => 'nontax']);

    Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])->assertActionVisible('invoice')->callAction('invoice');

    $invoice = \QalamInvoice\Models\Invoice::query()->sole();
    $items = $invoice->items()->orderBy('sort')->get();
    expect($invoice->customer_name)->toBe('محل الورد')->and($invoice->customer_email)->toBe('rose@example.com')->and($invoice->isDraft())->toBeTrue()
        ->and($items->map(fn ($i) => [$i->name_ar, (float) $i->quantity, (float) $i->unit_price])->all())->toBe([['متجر الورد — التصميم', 2.5, 200.0], ['متجر الورد', 0.5, 200.0]])
        ->and(TimeEntry::query()->whereNotNull('invoiced_at')->count())->toBe(3)
        ->and(Projects::unbilledMinutes($project))->toBe(0);

    $locked = TimeEntry::query()->whereNotNull('invoiced_at')->first();
    expect(TimeEntryResource::canEdit($locked))->toBeFalse();
    expect(fn () => Projects::invoice($project))->toThrow(RuntimeException::class);
});

it('lists projects on the CRM contact page and on the dashboard', function () {
    $this->actingAs($this->admin);
    expect(app(PluginManager::class)->activate('qalam-crm'))->toBe([]);
    $contact = \QalamCrm\Models\Contact::query()->create(['name' => 'منى', 'email' => 'mona@example.com']);
    Project::query()->create(['name' => 'هوية منى', 'contact_id' => $contact->id, 'status' => 'active']);
    Project::query()->create(['name' => 'متأخر', 'status' => 'active', 'due_on' => now()->subDays(3)->toDateString()]);

    $docs = \QalamCrm\Crm::documents($contact);
    expect(collect($docs)->pluck('number')->all())->toBe(['هوية منى'])
        ->and(Projects::client(Project::query()->where('contact_id', $contact->id)->sole())['email'])->toBe('mona@example.com');

    $metric = collect(\App\Plugins\Hooks::applyFilters('dashboard.metrics', []))->firstWhere('key', 'qalam-projects.hours');
    expect($metric)->not->toBeNull()->and($metric['attention']['count'])->toBe(1);

    $first = Project::query()->first();
    foreach ([ProjectResource::getUrl('index'), ProjectResource::getUrl('create'), ProjectResource::getUrl('view', ['record' => $first]), ProjectResource::getUrl('edit', ['record' => $first]), '/admin/qalam-projects-time'] as $url) {
        $this->get($url)->assertOk();
    }
});

it('leaves invoicing to staff with the sales permission', function () {
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-invoice'))->toBe([]);
    \QalamInvoice\Config::save(['mode' => 'nontax']);
    $manager = User::factory()->role('editor')->create();
    $manager->givePermissionTo(['access admin', 'customers.manage']);
    $this->actingAs($manager);
    $project = Project::query()->create(['name' => 'متجر الورد', 'client_name' => 'محل الورد', 'client_email' => 'rose@example.com', 'hourly_rate' => 200]);
    TimeEntry::query()->create(['project_id' => $project->id, 'user_id' => $manager->id, 'work_date' => '2026-12-01', 'minutes' => 90]);

    expect(fn () => Projects::invoice($project))->toThrow(RuntimeException::class);
    Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])->assertActionHidden('invoice');
    expect(\QalamInvoice\Models\Invoice::query()->count())->toBe(0)
        ->and(TimeEntry::query()->whereNotNull('invoiced_at')->count())->toBe(0);
});
