<?php

namespace QalamProjects;

use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use Illuminate\Support\Facades\DB;
use QalamProjects\Models\Project;
use QalamProjects\Models\Task;
use QalamProjects\Models\TimeEntry;
use RuntimeException;
use Throwable;

final class Projects
{
    public static function plugin(): ?\App\Plugins\Plugin
    {
        return app(PluginManager::class)->instance('qalam-projects');
    }

    public static function setting(string $key, mixed $default = null): mixed
    {
        return self::plugin()?->setting($key, $default) ?? $default;
    }

    public static function active(string $slug): bool
    {
        return app(PluginManager::class)->isActive($slug);
    }

    public static function canManage(?User $user = null): bool
    {
        $user ??= auth()->user();

        return (bool) $user?->can('customers.manage');
    }

    public static function canUse(?User $user = null): bool
    {
        $user ??= auth()->user();

        return (bool) $user?->can('access admin');
    }

    public static function canWork(Project $project, ?User $user = null): bool
    {
        $user ??= auth()->user();

        return self::canManage($user) || $project->hasMember($user);
    }

    public static function team(): array
    {
        return User::query()->orderBy('name')->limit(500)->get(['id', 'name'])->filter(fn (User $u) => $u->can('access admin'))->pluck('name', 'id')->all();
    }

    public static function projectOptions(?User $user = null): array
    {
        return Project::query()->visibleTo($user ?? auth()->user())->whereIn('status', Project::OPEN)->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function taskOptions(?int $projectId): array
    {
        if (! $projectId) {
            return [];
        }

        return Task::query()->where('project_id', $projectId)->where('status', '!=', 'done')->orderBy('sort')->pluck('title', 'id')->all();
    }

    public static function running(?User $user = null): ?TimeEntry
    {
        $user ??= auth()->user();

        return $user ? TimeEntry::query()->running()->where('user_id', $user->id)->with('project:id,name')->latest('started_at')->first() : null;
    }

    public static function start(User $user, Project $project, ?int $taskId = null, ?string $note = null): TimeEntry
    {
        if (! self::canWork($project, $user)) {
            throw new RuntimeException(__('qalam-projects::messages.not_member'));
        }

        if ($running = self::running($user)) {
            self::stop($running);
        }

        return TimeEntry::query()->create([
            'project_id' => $project->id, 'task_id' => $taskId, 'user_id' => $user->id, 'work_date' => now()->toDateString(),
            'minutes' => 0, 'note' => $note ? mb_substr($note, 0, 500) : null, 'billable' => $project->billable, 'started_at' => now(),
        ]);
    }

    public static function stop(TimeEntry $entry): TimeEntry
    {
        if (! $entry->isRunning()) {
            return $entry;
        }

        $minutes = max(1, (int) ceil($entry->started_at->diffInSeconds(now()) / 60));
        $step = max(1, (int) self::setting('round_minutes', 1));
        $minutes = (int) (ceil($minutes / $step) * $step);
        $entry->update(['minutes' => min(TimeEntry::MAX_MINUTES, $minutes), 'started_at' => null]);

        return $entry;
    }

    public static function minutesFrom(mixed $hours): int
    {
        $value = trim((string) $hours);

        if (preg_match('/^(\d{1,2}):([0-5]\d)$/', $value, $m)) {
            return (int) $m[1] * 60 + (int) $m[2];
        }

        return (int) round(max(0.0, (float) str_replace(',', '.', $value)) * 60);
    }

    public static function hours(int|float|null $minutes): string
    {
        $minutes = (int) $minutes;

        return intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }

    public static function decimalHours(int|float|null $minutes): float
    {
        return round(((int) $minutes) / 60, 2);
    }

    public static function weekStart(): \Illuminate\Support\Carbon
    {
        return now()->startOfWeek(\Carbon\CarbonInterface::SUNDAY);
    }

    public static function money(float|int|string|null $amount): string
    {
        return number_format((float) $amount, 2).' '.__('qalam-projects::messages.currency');
    }

    public static function unbilledMinutes(Project $project): int
    {
        return (int) $project->entries()->unbilled()->sum('minutes');
    }

    public static function client(Project $project): array
    {
        $client = ['name' => $project->client_name, 'email' => $project->client_email, 'phone' => null];

        if ($project->contact_id && self::active('qalam-crm')) {
            $contact = \QalamCrm\Models\Contact::query()->with('company:id,name')->find($project->contact_id);

            if ($contact) {
                $client = ['name' => $contact->company?->name ?: $contact->name, 'email' => $contact->email, 'phone' => $contact->phone];
            }
        }

        return $client;
    }

    public static function invoice(Project $project): mixed
    {
        if (! self::active('qalam-invoice')) {
            throw new RuntimeException(__('qalam-projects::messages.invoice_off'));
        }

        if (! \QalamInvoice\Access::allowed()) {
            throw new RuntimeException(__('qalam-projects::messages.invoice_denied'));
        }

        $entries = $project->entries()->unbilled()->with('task:id,title')->orderBy('work_date')->get();

        if ($entries->isEmpty()) {
            throw new RuntimeException(__('qalam-projects::messages.nothing_to_bill'));
        }

        $rate = $project->rate();
        $client = self::client($project);

        $invoice = DB::transaction(function () use ($project, $entries, $rate, $client) {
            $invoice = \QalamInvoice\Models\Invoice::query()->create([
                'customer_name' => trim((string) ($client['name'] ?: $project->name)),
                'customer_email' => $client['email'],
                'customer_phone' => $client['phone'],
                'notes_ar' => __('qalam-projects::messages.invoice_note', ['project' => $project->name, 'from' => $entries->first()->work_date->toDateString(), 'to' => $entries->last()->work_date->toDateString()], 'ar'),
                'notes_en' => __('qalam-projects::messages.invoice_note', ['project' => $project->name, 'from' => $entries->first()->work_date->toDateString(), 'to' => $entries->last()->work_date->toDateString()], 'en'),
            ]);

            $sort = 0;

            foreach ($entries->groupBy(fn (TimeEntry $e) => (int) $e->task_id) as $taskId => $group) {
                $title = $taskId ? (string) $group->first()->task?->title : '';
                $invoice->items()->create([
                    'name_ar' => mb_substr($project->name.($title !== '' ? ' — '.$title : ''), 0, 200),
                    'name_en' => mb_substr($project->name.($title !== '' ? ' — '.$title : ''), 0, 200),
                    'quantity' => self::decimalHours($group->sum('minutes')),
                    'unit_price' => number_format($rate, 2, '.', ''),
                    'tax_category' => 'S',
                    'sort' => $sort++,
                ]);
            }

            $invoice->recalculate();
            TimeEntry::query()->whereKey($entries->modelKeys())->update(['invoice_id' => $invoice->id, 'invoiced_at' => now()]);

            return $invoice;
        });

        try {
            Hooks::doAction('qalam-projects.invoiced', $project, $invoice);
        } catch (Throwable $e) {
            report($e);
        }

        return $invoice;
    }

    public static function summary(Project $project): array
    {
        $minutes = $project->minutes();
        $budget = $project->budget_hours !== null ? (float) $project->budget_hours * 60 : null;
        $tasks = $project->tasks()->get(['id', 'status']);

        return [
            'minutes' => $minutes,
            'unbilled' => self::unbilledMinutes($project),
            'budget' => $budget,
            'used' => $budget ? (int) min(999, round($minutes / $budget * 100)) : null,
            'tasks' => $tasks->count(),
            'done' => $tasks->where('status', 'done')->count(),
            'value' => round(self::decimalHours(self::unbilledMinutes($project)) * $project->rate(), 2),
        ];
    }
}
