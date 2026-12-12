<?php

namespace QalamAiAssistant\Filament;

use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use QalamAiAssistant\Agent\Agent;
use QalamAiAssistant\Agent\SiteBuilder;
use QalamAiAssistant\Agent\ToolError;
use QalamAiAssistant\Ai;
use Throwable;
use UnitEnum;

class AgentPage extends Page
{
    protected static ?string $slug = 'qalam-ai/agent';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-ellipsis';

    protected static ?int $navigationSort = 21;

    protected string $view = 'qalam-ai-assistant::agent';

    #[Locked]
    public array $state = [];

    public string $prompt = '';

    /** The admin's own edits to a site plan that is waiting for approval: title, tagline, page titles and pages left out. */
    public array $planEdits = [];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return __('admin.nav.content');
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-ai-assistant::messages.agent');
    }

    public function getTitle(): string
    {
        return __('qalam-ai-assistant::messages.agent');
    }

    public function getSubheading(): ?string
    {
        return Ai::configured() ? __('qalam-ai-assistant::messages.agent_help') : __('qalam-ai-assistant::messages.no_key');
    }

    /** Users who can edit posts or pages; never on the public demo, where it would spend the site's API key. */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return ! config('qalam.demo.enabled') && $user !== null
            && ($user->can('posts.edit_own') || $user->can('posts.edit_any') || $user->can('pages.manage'));
    }

    public function mount(): void
    {
        $this->open();
    }

    public function send(): void
    {
        $this->validate(['prompt' => ['required', 'string', 'max:4000']]);
        $text = $this->prompt;
        $this->prompt = '';
        $this->step(fn (Agent $agent) => $agent->send($text));
    }

    public function approve(): void
    {
        $edits = $this->planEdits;
        $this->step(fn (Agent $agent) => $agent->approve($edits));
    }

    public function reject(): void
    {
        $this->step(fn (Agent $agent) => $agent->reject());
    }

    public function restart(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->prompt = '';
        $this->open();
    }

    /** Writes the next page of the site build. The page calls it again by itself until the build stops. */
    public function buildStep(): void
    {
        $this->step(fn (Agent $agent) => $agent->advance());
    }

    public function resumeBuild(): void
    {
        $this->step(fn (Agent $agent) => $agent->resume());
    }

    public function finishBuild(): void
    {
        $this->step(fn (Agent $agent) => $agent->finish());
    }

    public function undoBuild(): void
    {
        $this->step(fn (Agent $agent) => $agent->undo());
    }

    protected function getViewData(): array
    {
        $builder = new SiteBuilder(auth()->user());
        $build = $builder->find($this->state['build'] ?? null);

        return ['build' => $build ? $builder->summary($build) : null];
    }

    /** A new conversation; an unfinished or recent site build of this user is shown again, with the changes it still offers. */
    private function open(): void
    {
        $this->state = Agent::fresh();
        $this->planEdits = [];

        if (auth()->user()->can('pages.manage')) {
            $this->state['build'] = SiteBuilder::current(auth()->user())?->id;
        }

        if ($this->state['build'] !== null) {
            $this->step(fn (Agent $agent) => $agent->promote());
        }
    }

    private function step(callable $callback): void
    {
        abort_unless(static::canAccess(), 403);
        @set_time_limit(300);
        $agent = new Agent($this->state, auth()->user());

        try {
            $callback($agent);
        } catch (ToolError $e) {
            $agent->notice(__('qalam-ai-assistant::messages.failed').': '.$e->getMessage());
            Notification::make()->title(__('qalam-ai-assistant::messages.failed'))->body($e->getMessage())->danger()->send();
        } catch (Throwable $e) {
            report($e);
            $agent->notice(__('qalam-ai-assistant::messages.failed_generic'));
            Notification::make()->title(__('qalam-ai-assistant::messages.failed'))->body(__('qalam-ai-assistant::messages.failed_generic'))->danger()->send();
        } finally {
            $this->state = $agent->state;
            $plan = ($this->state['pending']['name'] ?? null) === 'propose_site_plan' ? ($this->state['pending']['preview']['plan'] ?? null) : null;
            $this->planEdits = is_array($plan) ? [
                'site_title' => (string) $plan['site_title'],
                'tagline' => (string) $plan['tagline'],
                'pages' => collect($plan['pages'])->mapWithKeys(fn (array $page) => [$page['key'] => ['title' => $page['title'], 'include' => true]])->all(),
            ] : [];
        }
    }
}
