<?php

namespace QalamHr;

use App\Models\User;
use App\Plugins\Hooks;
use App\Plugins\PluginManager;
use App\Support\Locales;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use QalamHr\Models\Document;
use QalamHr\Models\Employee;
use QalamHr\Models\Leave;
use Throwable;

final class Hr
{
    public const WEEKENDS = ['fri_sat' => [5, 6], 'sat_sun' => [6, 0], 'fri' => [5]];

    public static function plugin(): ?\App\Plugins\Plugin
    {
        return app(PluginManager::class)->instance('qalam-hr');
    }

    public static function setting(string $key, mixed $default = null): mixed
    {
        return self::plugin()?->setting($key, $default) ?? $default;
    }

    public static function jobsActive(): bool
    {
        return app(PluginManager::class)->isActive('qalam-jobs');
    }

    public static function canManage(): bool
    {
        return (bool) auth()->user()?->can('users.manage');
    }

    public static function weekend(): array
    {
        return self::WEEKENDS[(string) self::setting('weekend', 'fri_sat')] ?? self::WEEKENDS['fri_sat'];
    }

    public static function workingDays(CarbonInterface $from, CarbonInterface $to): int
    {
        $weekend = self::weekend();
        $days = 0;
        $day = Carbon::parse($from->toDateString());
        $end = Carbon::parse($to->toDateString());

        for ($i = 0; $day->lte($end) && $i < 800; $i++, $day->addDay()) {
            if (! in_array($day->dayOfWeek, $weekend, true)) {
                $days++;
            }
        }

        return $days;
    }

    public static function allowance(Employee $employee): int
    {
        if ($employee->annual_leave !== null) {
            return (int) $employee->annual_leave;
        }

        return $employee->yearsOfService() >= 5 ? 30 : 21;
    }

    public static function usedAnnual(Employee $employee, ?int $year = null): int
    {
        $year ??= (int) now()->year;

        return (int) Leave::query()->where('employee_id', $employee->id)->where('type', 'annual')->where('status', 'approved')
            ->whereYear('starts_on', $year)->sum('days');
    }

    public static function balance(Employee $employee, ?int $year = null): int
    {
        return self::allowance($employee) - self::usedAnnual($employee, $year);
    }

    public static function decide(Leave $leave, bool $approve, ?User $by = null): Leave
    {
        $leave->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by?->id ?? auth()->id(), 'decided_at' => now()]);

        try {
            Hooks::doAction('qalam-hr.leave_decided', $leave);
        } catch (Throwable $e) {
            report($e);
        }

        $employee = Employee::query()->find($leave->employee_id);
        $email = $employee?->email;

        if ($email) {
            self::inSiteLocale(fn () => Mail::raw(
                __('qalam-hr::messages.leave_mail_body', [
                    'name' => $employee->name,
                    'type' => Leave::types()[$leave->type] ?? $leave->type,
                    'from' => $leave->starts_on->toDateString(),
                    'to' => $leave->ends_on->toDateString(),
                    'days' => $leave->days,
                    'status' => Leave::statuses()[$leave->status] ?? $leave->status,
                ]),
                fn ($m) => $m->to($email)->subject(__('qalam-hr::messages.leave_mail_subject', ['status' => Leave::statuses()[$leave->status] ?? $leave->status]))
            ));
        }

        return $leave;
    }

    public static function fromApplication(mixed $application, bool $force = false): ?Employee
    {
        if (! $application instanceof \QalamJobs\Models\Application || (! $force && ! self::setting('from_jobs', true))) {
            return null;
        }

        $existing = Employee::query()->where('application_id', $application->id)->first();

        if ($existing) {
            return $existing;
        }

        $employee = Employee::query()->create([
            'name' => mb_substr((string) $application->name, 0, 160),
            'email' => $application->email ? mb_substr((string) $application->email, 0, 190) : null,
            'phone' => $application->phone ? mb_substr((string) $application->phone, 0, 30) : null,
            'job_title' => $application->job?->title ? mb_substr((string) $application->job->title, 0, 120) : null,
            'status' => 'onboarding',
            'hired_on' => now()->toDateString(),
            'application_id' => $application->id,
        ]);

        self::copyCv($employee, $application);

        try {
            Hooks::doAction('qalam-hr.employee_created', $employee);
        } catch (Throwable $e) {
            report($e);
        }

        return $employee;
    }

    public static function importHired(): int
    {
        if (! self::jobsActive()) {
            return 0;
        }

        $taken = Employee::query()->whereNotNull('application_id')->pluck('application_id')->all();

        return \QalamJobs\Models\Application::query()->with('job:id,title')->where('status', 'hired')->whereNotIn('id', $taken)->get()
            ->filter(fn ($application) => self::fromApplication($application, true) !== null)->count();
    }

    public static function hiredWaiting(): int
    {
        if (! self::jobsActive()) {
            return 0;
        }

        return \QalamJobs\Models\Application::query()->where('status', 'hired')
            ->whereNotIn('id', Employee::query()->whereNotNull('application_id')->select('application_id'))->count();
    }

    private static function copyCv(Employee $employee, mixed $application): void
    {
        $from = (string) $application->cv_path;
        $disk = Storage::disk(Document::DISK);

        if ($from === '' || ! $disk->exists($from)) {
            return;
        }

        $extension = strtolower(pathinfo($from, PATHINFO_EXTENSION)) ?: 'pdf';
        $to = Document::DIRECTORY.'/'.$employee->id.'/cv-'.bin2hex(random_bytes(6)).'.'.$extension;

        if ($disk->copy($from, $to)) {
            $employee->documents()->create([
                'title' => __('qalam-hr::messages.cv'),
                'path' => $to,
                'file_name' => mb_substr((string) ($application->cv_name ?: basename($from)), 0, 160),
            ]);
        }
    }

    public static function remindDocuments(): int
    {
        $days = max(1, (int) self::setting('document_days', 30));
        $documents = Document::query()->whereNull('reminded_at')->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', now()->addDays($days)->toDateString())
            ->whereHas('employee', fn ($q) => $q->where('status', '!=', 'left'))
            ->with('employee:id,name,number')->orderBy('expires_on')->get();

        if ($documents->isEmpty()) {
            return 0;
        }

        $recipients = User::query()->get(['id', 'name', 'email'])->filter(fn (User $u) => $u->email && $u->can('users.manage'));

        if ($recipients->isEmpty()) {
            return 0;
        }

        self::inSiteLocale(function () use ($documents, $recipients) {
            $lines = $documents->map(fn (Document $d) => '- '.$d->employee->name.' ('.$d->employee->number.'): '.$d->title.' — '.$d->expires_on->toDateString())->implode("\n");

            foreach ($recipients as $user) {
                Mail::raw(__('qalam-hr::messages.documents_mail_body', ['name' => $user->name, 'list' => $lines, 'url' => url('/admin/qalam-hr-documents')]),
                    fn ($m) => $m->to($user->email)->subject(__('qalam-hr::messages.documents_mail_subject', ['count' => $documents->count()])));
            }
        });

        Document::query()->whereKey($documents->modelKeys())->update(['reminded_at' => now()]);

        return $documents->count();
    }

    public static function money(float|int|string|null $amount): string
    {
        return number_format((float) $amount, 2).' '.__('qalam-hr::messages.currency');
    }

    private static function inSiteLocale(callable $run): void
    {
        $visitor = app()->getLocale();
        app()->setLocale(Locales::default());

        try {
            $run();
        } catch (Throwable $e) {
            report($e);
        } finally {
            app()->setLocale($visitor);
        }
    }
}
