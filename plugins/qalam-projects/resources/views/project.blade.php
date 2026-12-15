@php($t = fn ($key, $r = []) => __('qalam-projects::messages.'.$key, $r))
@php($h = fn ($m) => \QalamProjects\Projects::hours($m))
@php($s = $this->summary())
@php($p = $this->record)
@php($client = $this->client())
@php($work = $this->canWork())
<x-filament-panels::page>
    <style>
        .qpj-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.8rem}
        .qpj-kpi{padding:1rem 1.1rem;border:1px solid rgba(127,127,127,.25);border-radius:.8rem}
        .qpj-kpi small{display:block;opacity:.7}
        .qpj-kpi b{display:block;font-size:1.3rem;margin-top:.2rem}
        .qpj-kpi .late{color:#b91c1c;opacity:1}
        .qpj-bar{height:.4rem;border-radius:1rem;background:rgba(127,127,127,.2);margin-top:.5rem;overflow:hidden}
        .qpj-bar i{display:block;height:100%;background:#0f766e}
        .qpj-bar i.over{background:#b91c1c}
        .qpj-meta{display:flex;flex-wrap:wrap;gap:.4rem 1.4rem;font-size:.88rem;opacity:.85}
        .qpj-meta b{font-weight:600}
        .qpj-board{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.8rem;align-items:start}
        .qpj-col{border-radius:.8rem;background:rgba(127,127,127,.08);padding:.7rem;min-height:6rem}
        .qpj-col h3{display:flex;justify-content:space-between;font-weight:700;font-size:.9rem;margin:0 0 .6rem}
        .qpj-col h3 span{opacity:.6;font-weight:500}
        .qpj-card{display:block;width:100%;text-align:start;background:#fff;border:1px solid rgba(127,127,127,.22);border-radius:.6rem;padding:.6rem .7rem;margin-bottom:.5rem}
        .dark .qpj-card{background:rgba(255,255,255,.04)}
        .qpj-title{font-weight:600;display:block;line-height:1.4;text-align:start;width:100%}
        button.qpj-title{cursor:pointer}
        button.qpj-title:focus-visible{outline:2px solid #0f766e;outline-offset:2px}
        .qpj-card p{margin:.3rem 0 0;font-size:.78rem;opacity:.75;display:flex;flex-wrap:wrap;gap:.2rem .7rem}
        .qpj-card .late{color:#b91c1c;opacity:1}
        .qpj-card select{margin-top:.45rem;width:100%;font-size:.78rem;border:1px solid rgba(127,127,127,.3);border-radius:.4rem;padding:.2rem .4rem;background:transparent}
        .qpj-empty{opacity:.55;font-size:.82rem;margin:0}
        .qpj-grid{display:grid;grid-template-columns:2fr 1fr;gap:1rem;align-items:start}
        .qpj-panel{padding:1rem 1.1rem;border:1px solid rgba(127,127,127,.25);border-radius:.8rem}
        .qpj-panel h3{margin:0 0 .6rem;font-weight:700}
        .qpj-panel table{width:100%;border-collapse:collapse;font-size:.86rem}
        .qpj-panel td,.qpj-panel th{padding:.4rem .3rem;border-bottom:1px solid rgba(127,127,127,.16);text-align:start;vertical-align:top}
        .qpj-panel th{opacity:.7;font-weight:600}
        .qpj-panel td.n,.qpj-panel th.n{text-align:end;white-space:nowrap}
        .qpj-scroll{overflow-x:auto}
        .qpj-desc{white-space:pre-line;font-size:.9rem;margin:0}
        @media (max-width:1100px){.qpj-board{grid-template-columns:repeat(2,minmax(0,1fr))}.qpj-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
        @media (max-width:800px){.qpj-grid{grid-template-columns:1fr}}
        @media (max-width:520px){.qpj-board{grid-template-columns:1fr}.qpj-kpis{grid-template-columns:1fr}}
    </style>
    <div class="qpj-kpis">
        <div class="qpj-kpi"><small>{{ $t('hours_logged') }}</small><b>{{ $h($s['minutes']) }}</b>
            @if ($s['budget'])<small>{{ $t('of_budget', ['budget' => $h($s['budget']), 'percent' => $s['used']]) }}</small><div class="qpj-bar" role="presentation"><i class="{{ $s['used'] > 100 ? 'over' : '' }}" style="width:{{ min(100, $s['used']) }}%"></i></div>@endif
        </div>
        <div class="qpj-kpi"><small>{{ $t('tasks_done') }}</small><b>{{ $s['done'] }} / {{ $s['tasks'] }}</b></div>
        <div class="qpj-kpi"><small>{{ $t('unbilled') }}</small><b>{{ $h($s['unbilled']) }}</b>@if ($p->billable && $s['value'] > 0)<small>{{ \QalamProjects\Projects::money($s['value']) }}</small>@endif</div>
        <div class="qpj-kpi"><small>{{ $t('status') }}</small><b>{{ \QalamProjects\Models\Project::statuses()[$p->status] ?? $p->status }}</b>@if ($p->due_on)<small class="{{ $p->isLate() ? 'late' : '' }}">{{ $t('due_on') }}: {{ qalam_date($p->due_on) }}</small>@endif</div>
    </div>
    <div class="qpj-meta">
        @if ($client['name'])<span><b>{{ $t('client') }}:</b> {{ $client['name'] }}@if ($client['email']) — <span dir="ltr">{{ $client['email'] }}</span>@endif</span>@endif
        @if ($p->manager)<span><b>{{ $t('manager') }}:</b> {{ $p->manager->name }}</span>@endif
        @if ($p->members->isNotEmpty())<span><b>{{ $t('members') }}:</b> {{ $p->members->pluck('name')->join('، ') }}</span>@endif
        @if ($p->code)<span><b>{{ $t('code') }}:</b> <span dir="ltr">{{ $p->code }}</span></span>@endif
    </div>
    <div class="qpj-board">
        @foreach ($this->board() as $status => $tasks)
            <section class="qpj-col" aria-label="{{ \QalamProjects\Models\Task::statuses()[$status] }}">
                <h3>{{ \QalamProjects\Models\Task::statuses()[$status] }} <span>{{ $tasks->count() }}</span></h3>
                @forelse ($tasks as $task)
                    <div class="qpj-card" wire:key="task-{{ $task->id }}">
                        @if ($work)
                            <button type="button" class="qpj-title" wire:click="mountAction('editTask', { task: {{ $task->id }} })">{{ $task->title }}</button>
                        @else
                            <span class="qpj-title">{{ $task->title }}</span>
                        @endif
                        <p>
                            @if ($task->assignee)<span>{{ $task->assignee->name }}</span>@endif
                            @if ($task->due_on)<span class="{{ $task->isLate() ? 'late' : '' }}">{{ qalam_date($task->due_on) }}</span>@endif
                            @if ($task->entries_sum_minutes || $task->estimate_hours)<span>{{ $h((int) $task->entries_sum_minutes) }}@if ($task->estimate_hours) / {{ rtrim(rtrim(number_format((float) $task->estimate_hours, 2), '0'), '.') }}@endif</span>@endif
                        </p>
                        @if ($work)
                            <label class="sr-only" for="qpj-move-{{ $task->id }}">{{ $t('move_to') }}</label>
                            <select id="qpj-move-{{ $task->id }}" wire:change="move({{ $task->id }}, $event.target.value)">
                                @foreach (\QalamProjects\Models\Task::statuses() as $key => $label)<option value="{{ $key }}" @selected($key === $status)>{{ $label }}</option>@endforeach
                            </select>
                        @endif
                    </div>
                @empty
                    <p class="qpj-empty">{{ $t('no_tasks') }}</p>
                @endforelse
            </section>
        @endforeach
    </div>
    <div class="qpj-grid">
        <div class="qpj-panel">
            <h3>{{ $t('recent_time') }}</h3>
            @php($recent = $this->recent())
            @if ($recent->isEmpty())
                <p class="qpj-empty">{{ $t('no_time') }}</p>
            @else
                <div class="qpj-scroll"><table>
                    <thead><tr><th>{{ $t('work_date') }}</th><th>{{ $t('person') }}</th><th>{{ $t('note') }}</th><th class="n">{{ $t('duration') }}</th></tr></thead>
                    <tbody>
                        @foreach ($recent as $entry)
                            <tr><td>{{ qalam_date($entry->work_date) }}</td><td>{{ $entry->user?->name }}</td><td>{{ collect([$entry->task?->title, $entry->note])->filter()->join(' — ') }}</td><td class="n">{{ $entry->isRunning() ? $t('running') : $h($entry->minutes) }}</td></tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>
        <div class="qpj-panel">
            <h3>{{ $t('by_person') }}</h3>
            @php($people = $this->people())
            @if ($people->isEmpty())
                <p class="qpj-empty">{{ $t('no_time') }}</p>
            @else
                <table><tbody>
                    @foreach ($people as $row)<tr><td>{{ $row->user?->name }}</td><td class="n">{{ $h((int) $row->total) }}</td></tr>@endforeach
                </tbody></table>
            @endif
            @if (filled($p->description))
                <h3 style="margin-top:1rem">{{ $t('description') }}</h3>
                <p class="qpj-desc">{{ $p->description }}</p>
            @endif
        </div>
    </div>
</x-filament-panels::page>
