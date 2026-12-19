<?php

namespace QalamNewsletter;

use App\Core\Privacy\PersonalData;
use App\Models\Post;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Themes\ViewData;
use Illuminate\Console\Scheduling\Schedule;
use QalamNewsletter\Blocks\SignupBlock;
use QalamNewsletter\Filament\Resources\Automations\AutomationResource;
use QalamNewsletter\Filament\Resources\Campaigns\CampaignResource;
use QalamNewsletter\Filament\Resources\Segments\SegmentResource;
use QalamNewsletter\Filament\Resources\Subscribers\SubscriberResource;
use QalamNewsletter\Filament\Resources\Tags\TagResource;
use QalamNewsletter\Models\Campaign;
use QalamNewsletter\Models\Subscriber;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('privacy.personal_data', fn (array $sources) => $sources + [
            'qalam-newsletter' => [
                'label' => fn () => __('qalam-newsletter::messages.privacy_label'),
                'model' => Subscriber::class,
                'email' => 'email',
                'export' => ['email', 'name', 'locale', 'status', 'source', 'created_at'],
                'erase' => PersonalData::DELETE,
            ],
        ]);

        Hooks::filter('admin.hubs', fn (array $hubs) => $hubs + ['newsletter' => [
            'label' => __('qalam-newsletter::messages.group'),
            'icon' => 'heroicon-o-newspaper',
            'group' => __('admin.nav.sales'),
            'sort' => 60,
            'items' => [
                ['page' => CampaignResource::class],
                ['page' => AutomationResource::class],
                ['page' => SubscriberResource::class],
                ['page' => TagResource::class],
                ['page' => SegmentResource::class],
                ['plugin' => 'qalam-newsletter', 'label' => __('admin.hubs.settings')],
            ],
        ]]);
        Hooks::filter('customers.sources', fn (array $sources) => $sources + ['newsletter' => true]);
        Hooks::filter('customers.records', fn (array $rows) => auth()->user()?->can('newsletter.send') ? array_merge($rows, self::customerRows()) : $rows);
        Hooks::filter('content.blocks', fn (string $html) => (new Signup($this))->expand($html));
        Hooks::filter('theme.footer', fn (string $html) => $this->setting('footer_form', true) ? (new Signup($this))->footer().$html : $html, 20);
        Hooks::action('post.published', fn (Post $post) => $this->draftFor($post));
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => $this->sendTick())->everyMinute()->name('qalam-newsletter:send')->withoutOverlapping(10);
        $schedule->call(fn () => (new Sync($this))->run())->everyMinute()->name('qalam-newsletter:sync')->withoutOverlapping(10);
        $schedule->call(fn () => Subscriber::query()->where('status', Subscriber::PENDING)->whereNull('confirmed_at')->where('created_at', '<', now()->subDays(14))->delete())->daily()->name('qalam-newsletter:prune');
    }

    /** Automation emails go first, then campaigns use what is left of the per-minute budget. */
    public function sendTick(): int
    {
        $budget = max(1, (int) $this->setting('per_minute', 5));
        $sent = (new Automations($this))->sweep($budget);

        return $sent + ($budget > $sent ? (new Sender($this))->tick($budget - $sent) : 0);
    }

    public function adminResources(): array
    {
        return [SubscriberResource::class, CampaignResource::class, AutomationResource::class, TagResource::class, SegmentResource::class];
    }

    public function editorBlocks(): array
    {
        return [SignupBlock::class];
    }

    public function draftFor(Post $post): ?Campaign
    {
        if (! $this->setting('auto_draft', false) || $post->type !== Post::TYPE_POST) {
            return null;
        }

        $data = ViewData::post($post, false);
        $image = $data['featured_image']['large'] ?? null;
        $body = ($image ? '<p><img src="'.e($image).'" alt="" style="max-width:100%;border-radius:8px"></p>' : '')
            .'<h2>'.e($post->title).'</h2>'
            .'<p>'.e($data['excerpt']).'</p>'
            .'<p><a href="'.e($data['url']).'">'.e(__('qalam-newsletter::messages.read_more', [], $post->locale)).'</a></p>';

        return Campaign::query()->create(['subject' => $post->title, 'body' => $body, 'locale' => $post->locale, 'status' => Campaign::DRAFT]);
    }

    /** Contacts for Sales -> Customers. */
    public static function customerRows(): array
    {
        return \QalamNewsletter\Models\Subscriber::query()->toBase()->where('status', \QalamNewsletter\Models\Subscriber::ACTIVE)->latest('id')->limit(\App\Core\Customers\Directory::LIMIT_PER_SOURCE)
            ->get(['name', 'email', 'created_at'])
            ->map(fn ($s) => ['name' => $s->name, 'email' => $s->email, 'at' => strtotime((string) $s->created_at)])
            ->map(fn (array $row) => $row + ['source' => __('customers.from.newsletter')])->all();
    }
}
