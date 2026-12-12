<?php

namespace QalamAiAssistant\Agent;

use Illuminate\Database\Eloquent\Model;

/**
 * One "build a site from a prompt" run: the plan the admin approved, each page with the drafts made
 * for it, the follow-up changes offered afterwards (menu, home page, colours…) and the before-snapshot
 * of every change that was applied, which is what "Undo this build" works from.
 */
class SiteBuild extends Model
{
    public const BUILDING = 'building';

    public const PAUSED = 'paused';

    public const DONE = 'done';

    public const UNDONE = 'undone';

    public const PAGE_PENDING = 'pending';

    public const PAGE_DONE = 'done';

    public const PAGE_FAILED = 'failed';

    protected $table = 'qalam_ai_builds';

    protected $fillable = ['user_id', 'status', 'proposal', 'plan', 'pages', 'followups', 'changes', 'result', 'tokens'];

    protected function casts(): array
    {
        return [
            'plan' => 'array',
            'pages' => 'array',
            'followups' => 'array',
            'changes' => 'array',
            'result' => 'array',
            'tokens' => 'integer',
        ];
    }

    public function subject(): string
    {
        return 'ai_build:'.$this->getKey();
    }

    /** @return list<int> the ids of every draft this build made */
    public function postIds(): array
    {
        $ids = [];

        foreach ((array) $this->pages as $page) {
            foreach ((array) ($page['posts'] ?? []) as $post) {
                $ids[] = (int) ($post['id'] ?? 0);
            }
        }

        return array_values(array_filter($ids));
    }

    public function pending(): int
    {
        return count(array_filter((array) $this->pages, fn (array $page) => ($page['status'] ?? '') !== self::PAGE_DONE));
    }
}
