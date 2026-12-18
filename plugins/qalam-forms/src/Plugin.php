<?php

namespace QalamForms;

use App\Core\Privacy\PersonalData;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use QalamForms\Blocks\FormBlock;
use QalamForms\Filament\Resources\Forms\FormResource;
use QalamForms\Models\Form;
use QalamForms\Models\Submission;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('privacy.personal_data', fn (array $sources) => $sources + [
            'qalam-forms' => [
                'label' => fn () => __('qalam-forms::messages.privacy_label'),
                'model' => Submission::class,
                'query' => fn (string $email) => Submission::query()->whereRaw("lower(data) like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], (string) json_encode($email)).'%']),
                'export' => ['data', 'page_url', 'payment_status', 'created_at'],
                'erase' => PersonalData::DELETE,
            ],
        ]);

        Hooks::filter('customers.sources', fn (array $sources) => $sources + ['forms' => true]);
        Hooks::filter('customers.records', fn (array $rows) => array_merge($rows, self::customerRows()));
        Hooks::filter('content.blocks', fn (string $html) => (new FormRenderer($this))->expand($html));
        Hooks::filter('dashboard.metrics', fn (mixed $metrics) => Dashboard::metrics($metrics));
    }

    public function activate(): void
    {
        if (Form::query()->exists()) {
            return;
        }

        Form::query()->create([
            'name' => __('qalam-forms::messages.block'),
            'slug' => 'contact',
            // Labels in every site language the plugin ships a translation for.
            'fields' => [
                ['labels' => self::builtIn('default_name'), 'name' => 'name', 'type' => 'text', 'required' => true],
                ['labels' => self::builtIn('default_email'), 'name' => 'email', 'type' => 'email', 'required' => true],
                ['labels' => self::builtIn('default_message'), 'name' => 'message', 'type' => 'textarea', 'required' => true],
            ],
            'store_submissions' => true,
            'is_active' => true,
        ]);
    }

    /**
     * A built-in text in each site language that has a translation of it.
     *
     * @return array<string, string>
     */
    public static function builtIn(string $key): array
    {
        return collect(array_keys((array) config('qalam.locales')))
            ->filter(fn ($code) => trans()->hasForLocale('qalam-forms::messages.'.$key, (string) $code))
            ->mapWithKeys(fn ($code) => [(string) $code => (string) __('qalam-forms::messages.'.$key, [], (string) $code)])
            ->all();
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(function () {
            $days = (int) $this->setting('keep_days', 0);

            if ($days > 0) {
                Submission::query()->where('created_at', '<', now()->subDays($days))->chunkById(200, fn ($submissions) => $submissions->each->delete());
            }
        })->daily()->name('qalam-forms:prune')->withoutOverlapping();

        $schedule->call(fn () => \QalamForms\Payments\Checkout::reconcile())->everyFiveMinutes()->name('qalam-forms:payments')->withoutOverlapping(10);
    }

    public function adminResources(): array
    {
        return [FormResource::class];
    }

    public function editorBlocks(): array
    {
        return [FormBlock::class];
    }

    /** Contacts for Sales -> Customers. */
    public static function customerRows(): array
    {
        return \QalamForms\Models\Submission::query()->latest('id')->limit(\App\Core\Customers\Directory::LIMIT_PER_SOURCE)->get(['data', 'created_at'])
            ->map(fn ($s) => self::contact((array) $s->data) + ['at' => $s->created_at?->getTimestamp() ?? 0])
            ->map(fn (array $row) => $row + ['source' => __('customers.from.forms')])->all();
    }

    /** The sender of a form message: the first email, phone and name-like answers it holds. */
    public static function contact(array $data): array
    {
        $contact = ['name' => '', 'email' => '', 'phone' => ''];

        foreach ($data as $key => $field) {
            $value = is_array($field) ? ($field['value'] ?? null) : $field;

            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            $label = mb_strtolower((string) $key.' '.(is_array($field) ? (string) ($field['label'] ?? '') : ''));

            if ($contact['email'] === '' && filter_var(trim($value), FILTER_VALIDATE_EMAIL)) {
                $contact['email'] = trim($value);
            } elseif ($contact['phone'] === '' && preg_match('/^[+\d\s()\-٠-٩]{8,20}$/u', trim($value))) {
                $contact['phone'] = trim($value);
            } elseif ($contact['name'] === '' && (str_contains($label, 'name') || str_contains($label, 'اسم'))) {
                $contact['name'] = trim($value);
            }
        }

        return $contact;
    }
}
