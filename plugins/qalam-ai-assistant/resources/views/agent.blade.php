@php($t = fn (string $key, array $replace = []) => __('qalam-ai-assistant::messages.'.$key, $replace))
@php($tool = fn (string $name) => trans()->has('qalam-ai-assistant::messages.agent_tools.'.$name) ? $t('agent_tools.'.$name) : $name)
@php($pending = $state['pending'] ?? null)
@php($isPlan = ($pending['name'] ?? null) === 'propose_site_plan')
<x-filament-panels::page>
    <style>
        .qai-feed{display:flex;flex-direction:column;gap:.75rem}
        .qai-msg{padding:.75rem 1rem;border-radius:.75rem;max-width:48rem;white-space:normal;overflow-wrap:anywhere}
        .qai-user{align-self:flex-end;background:color-mix(in oklab,var(--primary-500) 12%,transparent);white-space:pre-wrap}
        .qai-assistant{align-self:flex-start;background:color-mix(in oklab,var(--gray-500) 8%,transparent)}
        .qai-assistant p,.qai-assistant ul,.qai-assistant ol{margin:.25rem 0}
        .qai-assistant ul{list-style:disc;padding-inline-start:1.25rem}
        .qai-assistant ol{list-style:decimal;padding-inline-start:1.25rem}
        .qai-assistant a{text-decoration:underline}
        .qai-tool{font-size:.8rem;opacity:.75;display:flex;gap:.5rem;flex-wrap:wrap;align-items:baseline}
        .qai-tool code{font-size:.75rem;overflow-wrap:anywhere}
        .qai-error{color:var(--danger-600)}
        .qai-notice{font-size:.85rem;color:var(--warning-600)}
        .qai-changes{width:100%;border-collapse:collapse;font-size:.875rem}
        .qai-changes th,.qai-changes td{padding:.5rem;border-bottom:1px solid color-mix(in oklab,var(--gray-500) 20%,transparent);text-align:start;vertical-align:top;white-space:pre-wrap;overflow-wrap:anywhere}
        .qai-before{opacity:.65;text-decoration:line-through}
        .qai-form{display:flex;flex-direction:column;gap:.75rem}
        .qai-actions{display:flex;gap:.5rem;flex-wrap:wrap}
        .qai-input{width:100%;min-height:5rem;padding:.75rem;border:0;background:transparent;resize:vertical}
        .qai-edit{display:grid;gap:.5rem;margin-bottom:1rem}
        .qai-edit label{display:flex;gap:.5rem;align-items:center;font-size:.875rem}
        .qai-edit label>span{flex:0 0 8rem}
        .qai-edit input[type=text]{flex:1;min-width:0;padding:.4rem .6rem;border:1px solid color-mix(in oklab,var(--gray-500) 30%,transparent);border-radius:.5rem;background:transparent}
        .qai-build{display:grid;gap:.5rem;font-size:.875rem}
        .qai-build li{display:flex;gap:.5rem;flex-wrap:wrap;align-items:baseline;padding:.35rem 0;border-bottom:1px solid color-mix(in oklab,var(--gray-500) 15%,transparent)}
        .qai-build a{text-decoration:underline}
        .qai-badge{font-size:.75rem;padding:.1rem .5rem;border-radius:999px;background:color-mix(in oklab,var(--gray-500) 15%,transparent)}
        .qai-badge-done{background:color-mix(in oklab,var(--success-500) 20%,transparent)}
        .qai-badge-failed{background:color-mix(in oklab,var(--danger-500) 20%,transparent)}
        .qai-sub{margin-top:.75rem;font-weight:600}
        .qai-todo{list-style:disc;padding-inline-start:1.25rem}
        .qai-todo li{display:list-item;border:0;padding:.1rem 0}
    </style>

    <div class="qai-feed">
        @forelse ($state['feed'] ?? [] as $entry)
            @switch($entry['type'])
                @case('user')
                    <div class="qai-msg qai-user" dir="auto">{{ $entry['text'] }}</div>
                    @break
                @case('assistant')
                    <div class="qai-msg qai-assistant" dir="auto">{!! strip_tags(\Illuminate\Support\Str::markdown($entry['text'], ['html_input' => 'escape', 'allow_unsafe_links' => false]), '<p><br><ul><ol><li><strong><em><a><code><pre><blockquote><h1><h2><h3><h4><table><thead><tbody><tr><th><td>') !!}</div>
                    @break
                @case('tool')
                    <div class="qai-tool">
                        <x-filament::icon icon="heroicon-m-wrench-screwdriver" class="h-4 w-4" />
                        <strong>{{ $tool($entry['name']) }}</strong>
                        @if ($entry['input'] !== '')<code dir="auto">{{ $entry['input'] }}</code>@endif
                        @if ($entry['error'])<span class="qai-error" dir="auto">{{ $t('agent_tool_error') }}: {{ $entry['error'] }}</span>@endif
                    </div>
                    @break
                @case('decision')
                    <div class="qai-tool {{ $entry['approved'] ? '' : 'qai-error' }}">{{ $t($entry['approved'] ? 'agent_approved' : 'agent_rejected', ['tool' => $tool($entry['name'])]) }}</div>
                    @break
                @default
                    <div class="qai-notice" dir="auto">{{ $entry['text'] ?? '' }}</div>
            @endswitch
        @empty
            <p class="qai-tool">{{ $t('agent_empty') }}</p>
        @endforelse
    </div>

    @if ($build)
        <x-filament::section :heading="$t('build_heading')" :description="$t('build_status.'.$build['status'], ['done' => $build['done'], 'total' => $build['total']])" icon="heroicon-o-squares-plus">
            @if ($build['status'] === 'building')
                <div wire:init="buildStep" wire:key="qai-build-{{ $build['id'] }}-{{ $build['tick'] }}" class="qai-notice">{{ $t('build_working') }}</div>
            @endif
            <ul class="qai-build">
                @foreach ($build['pages'] as $page)
                    <li>
                        <strong dir="auto">{{ $page['title'] }}</strong>
                        <span class="qai-badge qai-badge-{{ $page['status'] }}">{{ $t('build_page.'.$page['status']) }}</span>
                        @foreach ($page['posts'] as $post)
                            <span>
                                @if (count($page['posts']) > 1)<span class="qai-badge">{{ $post['locale'] }}</span>@endif
                                <a href="{{ $post['edit'] }}">{{ $t('build_edit') }}</a>
                                @if ($post['visual'])· <a href="{{ $post['visual'] }}">{{ $t('build_visual') }}</a>@endif
                                @if ($post['status'] !== 'draft')· {{ $t('build_not_draft') }}@endif
                            </span>
                        @endforeach
                        @if ($page['error'])<span class="qai-error" dir="auto">{{ $page['error'] }}</span>@endif
                    </li>
                @endforeach
            </ul>
            @if ($build['note'])<p class="qai-notice" dir="auto">{{ $build['note'] }}</p>@endif
            @if ($build['todo'] !== [])
                <p class="qai-sub">{{ $t('build_todo') }}</p>
                <ul class="qai-build qai-todo">
                    @foreach ($build['todo'] as $item)
                        <li dir="auto">{{ $item['page'] }}: {{ $item['item'] }}</li>
                    @endforeach
                </ul>
            @endif
            @if ($build['followups'] !== [])
                <p class="qai-sub">{{ $t('build_followups_heading') }}</p>
                <ul class="qai-build">
                    @foreach ($build['followups'] as $followup)
                        <li>
                            <span>{{ $followup['label'] }}</span>
                            <span class="qai-badge {{ $followup['status'] === 'applied' ? 'qai-badge-done' : '' }}">{{ $t('build_followup_status.'.$followup['status']) }}</span>
                            @if ($followup['reason'])<span class="qai-tool" dir="auto">{{ $followup['reason'] }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($build['undo'])
                <p class="qai-notice" dir="auto">{{ $t('build_undone', ['pages' => $build['undo']['trashed'], 'changes' => $build['undo']['reverted']]) }} @if ($build['undo']['skipped'] !== []){{ $t('build_undo_skipped', ['items' => implode('، ', $build['undo']['skipped'])]) }}@endif</p>
            @else
                <p class="qai-tool" style="margin-top:.75rem">{{ $t('build_publish_help') }}</p>
                <div class="qai-actions" style="margin-top:.75rem">
                    @if ($build['status'] === 'paused')
                        @if ($build['retry'])<x-filament::button wire:click="resumeBuild" icon="heroicon-m-arrow-path" wire:loading.attr="disabled">{{ $t('build_resume') }}</x-filament::button>@endif
                        <x-filament::button wire:click="finishBuild" color="gray" outlined wire:loading.attr="disabled">{{ $t('build_finish') }}</x-filament::button>
                    @endif
                    <x-filament::button wire:click="undoBuild" wire:confirm="{{ $t('build_undo_confirm') }}" icon="heroicon-m-arrow-uturn-left" color="danger" outlined wire:loading.attr="disabled">{{ $t('build_undo') }}</x-filament::button>
                </div>
            @endif
        </x-filament::section>
    @endif

    @if ($pending)
        <x-filament::section :heading="$t('agent_approval').': '.$tool($pending['name'])" :description="$t($isPlan ? 'build_plan_help' : 'agent_approval_help')" icon="heroicon-o-shield-check">
            <p style="margin-bottom:.75rem"><strong>{{ $t('agent_target') }}:</strong> <span dir="auto">{{ $pending['preview']['target'] ?? $t('agent_new') }}</span></p>
            @if ($isPlan)
                <div class="qai-edit">
                    <label><span>{{ $t('agent_fields.site_title') }}</span><input type="text" wire:model="planEdits.site_title" maxlength="120" dir="auto"></label>
                    <label><span>{{ $t('agent_fields.tagline') }}</span><input type="text" wire:model="planEdits.tagline" maxlength="255" dir="auto"></label>
                    @foreach ($pending['preview']['plan']['pages'] ?? [] as $page)
                        <label wire:key="qai-plan-{{ $page['key'] }}"><span><input type="checkbox" wire:model="planEdits.pages.{{ $page['key'] }}.include"> {{ $t('build_include') }}</span><input type="text" wire:model="planEdits.pages.{{ $page['key'] }}.title" maxlength="160" dir="auto"></label>
                    @endforeach
                </div>
            @endif
            <table class="qai-changes">
                <thead><tr><th>{{ $t('agent_field') }}</th><th>{{ $t('agent_before') }}</th><th>{{ $t('agent_after') }}</th></tr></thead>
                <tbody>
                    @foreach ($pending['preview']['changes'] as $change)
                        <tr>
                            <th>{{ $change['label'] ?? (trans()->has('qalam-ai-assistant::messages.agent_fields.'.$change['field']) ? $t('agent_fields.'.$change['field']) : $change['field']) }}</th>
                            <td class="{{ $change['before'] !== null && $change['before'] !== $change['after'] ? 'qai-before' : '' }}" dir="auto">{{ $change['before'] ?? '—' }}</td>
                            <td dir="auto">{{ $change['after'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="qai-actions" style="margin-top:1rem">
                <x-filament::button wire:click="approve" icon="heroicon-m-check" color="success" wire:loading.attr="disabled">{{ $t('agent_approve') }}</x-filament::button>
                <x-filament::button wire:click="reject" icon="heroicon-m-x-mark" color="danger" outlined wire:loading.attr="disabled">{{ $t('agent_reject') }}</x-filament::button>
            </div>
        </x-filament::section>
    @else
        <form wire:submit="send" class="qai-form">
            <x-filament::input.wrapper :valid="! $errors->has('prompt')">
                <textarea wire:model="prompt" class="qai-input" dir="auto" maxlength="4000" placeholder="{{ $t('agent_placeholder') }}" @disabled(! \QalamAiAssistant\Ai::configured())></textarea>
            </x-filament::input.wrapper>
            <div class="qai-actions">
                <x-filament::button type="submit" icon="heroicon-m-paper-airplane" wire:loading.attr="disabled" :disabled="! \QalamAiAssistant\Ai::configured()">
                    <span wire:loading.remove wire:target="send">{{ $t('agent_send') }}</span>
                    <span wire:loading wire:target="send">{{ $t('agent_working') }}</span>
                </x-filament::button>
                @if (($state['feed'] ?? []) !== [])
                    <x-filament::button type="button" wire:click="restart" color="gray" outlined>{{ $t('agent_restart') }}</x-filament::button>
                @endif
            </div>
        </form>
    @endif
</x-filament-panels::page>
