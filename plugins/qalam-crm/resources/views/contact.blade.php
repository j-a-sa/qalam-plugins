<x-filament-panels::page>
    @php($contact = $this->record)
    @php($t = fn (string $key, array $r = []) => __('qalam-crm::messages.'.$key, $r))
    <style>
        .qcrm-grid{display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));align-items:start}
        .qcrm-dl{display:grid;grid-template-columns:auto 1fr;gap:.45rem 1rem;font-size:.9rem;margin:0}
        .qcrm-dl dt{opacity:.65}
        .qcrm-dl dd{margin:0;overflow-wrap:anywhere}
        .qcrm-list{display:flex;flex-direction:column;gap:.55rem;margin:0;padding:0;list-style:none}
        .qcrm-item{display:flex;gap:.6rem;align-items:flex-start;justify-content:space-between;padding:.6rem .75rem;border-radius:.6rem;background:rgba(127,127,127,.08);font-size:.9rem}
        .qcrm-item a{text-decoration:underline}
        .qcrm-muted{opacity:.65;font-size:.8rem}
        .qcrm-late{color:#b91c1c;font-weight:600}
        .qcrm-tag{display:inline-block;padding:.1rem .55rem;border-radius:1rem;background:rgba(127,127,127,.16);font-size:.75rem;white-space:nowrap}
        .qcrm-btn{border:1px solid rgba(127,127,127,.35);border-radius:.5rem;padding:.2rem .6rem;font-size:.8rem;white-space:nowrap;cursor:pointer;background:transparent}
        .qcrm-table{width:100%;border-collapse:collapse;font-size:.88rem}
        .qcrm-table th,.qcrm-table td{padding:.45rem .5rem;border-bottom:1px solid rgba(127,127,127,.18);text-align:start}
        .qcrm-scroll{overflow-x:auto}
        .qcrm-timeline{display:flex;flex-direction:column;gap:.6rem}
        .qcrm-event{padding:.7rem .9rem;border-inline-start:3px solid rgba(127,127,127,.35);border-radius:.4rem;background:rgba(127,127,127,.06);line-height:1.8}
        .qcrm-event[data-kind=form],.qcrm-event[data-kind=chat],.qcrm-event[data-kind=ticket]{border-color:#0ea5e9}
        .qcrm-event[data-kind=stage]{border-color:#16a34a}
        .qcrm-event[data-kind=document]{border-color:#7c3aed}
        .qcrm-body{white-space:pre-wrap;overflow-wrap:anywhere}
    </style>
    <div class="qcrm-grid">
        <x-filament::section :heading="$t('details')">
            <dl class="qcrm-dl">
                <dt>{{ $t('stage') }}</dt><dd><span class="qcrm-tag">{{ $t('stage_'.$contact->stage) }}</span></dd>
                @if ($contact->email)<dt>{{ $t('email') }}</dt><dd dir="ltr"><a href="mailto:{{ $contact->email }}">{{ $contact->email }}</a></dd>@endif
                @if ($contact->phone)<dt>{{ $t('phone') }}</dt><dd dir="ltr"><a href="tel:{{ $contact->phone }}">{{ $contact->phone }}</a></dd>@endif
                @if ($contact->company)<dt>{{ $t('company') }}</dt><dd><a href="{{ \QalamCrm\Filament\Resources\Companies\CompanyResource::getUrl('edit', ['record' => $contact->company]) }}" style="text-decoration:underline">{{ $contact->company->name }}</a></dd>@endif
                @if ($contact->job_title)<dt>{{ $t('job_title') }}</dt><dd>{{ $contact->job_title }}</dd>@endif
                <dt>{{ $t('owner') }}</dt><dd>{{ $contact->owner?->name ?? '—' }}</dd>
                <dt>{{ $t('source') }}</dt><dd>{{ $t('source_'.$contact->source) }}</dd>
                <dt>{{ $t('created') }}</dt><dd>{{ qalam_admin_date($contact->created_at) }}</dd>
            </dl>
            @if ($contact->notes)<p class="qcrm-body" style="margin:.8rem 0 0;font-size:.9rem">{{ $contact->notes }}</p>@endif
        </x-filament::section>

        <x-filament::section :heading="$t('deals')">
            @php($deals = $this->deals())
            @if ($deals->isEmpty())
                <p class="qcrm-muted">{{ $t('no_deals') }}</p>
            @else
                <ul class="qcrm-list">
                    @foreach ($deals as $deal)
                        <li class="qcrm-item">
                            <span><a href="{{ $this->dealUrl($deal) }}">{{ $deal->title }}</a><br><span class="qcrm-muted">{{ \QalamCrm\Crm::money($deal->value) }}@if ($deal->expected_close) · {{ qalam_admin_date($deal->expected_close, false) }}@endif</span></span>
                            <span class="qcrm-tag">{{ $t('deal_'.$deal->stage) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>

        <x-filament::section :heading="$t('tasks')">
            @php($tasks = $this->tasks())
            @if ($tasks->isEmpty())
                <p class="qcrm-muted">{{ $t('no_tasks') }}</p>
            @else
                <ul class="qcrm-list">
                    @foreach ($tasks as $task)
                        <li class="qcrm-item" @if ($task->done_at) style="opacity:.55" @endif>
                            <span>
                                @if ($task->done_at)<s>{{ $task->title }}</s>@else{{ $task->title }}@endif
                                <br><span class="qcrm-muted @if ($task->isOverdue()) qcrm-late @endif">{{ $task->due_at ? qalam_admin_date($task->due_at) : $t('no_due') }}@if ($task->assignee) · {{ $task->assignee->name }}@endif</span>
                            </span>
                            @unless ($task->done_at)
                                <button type="button" class="qcrm-btn" wire:click="completeTask({{ $task->id }})">{{ $t('mark_done') }}</button>
                            @endunless
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>
    </div>

    @php($documents = $this->documents())
    @if ($documents !== [])
        <x-filament::section :heading="$t('documents')">
            <div class="qcrm-scroll">
                <table class="qcrm-table">
                    <thead><tr><th>{{ $t('doc_type') }}</th><th>{{ $t('doc_number') }}</th><th>{{ $t('date') }}</th><th>{{ $t('status') }}</th><th>{{ $t('total') }}</th></tr></thead>
                    <tbody>
                        @foreach ($documents as $doc)
                            <tr>
                                <td>{{ $doc['type'] }}</td>
                                <td dir="ltr" style="text-align:start">@if (! empty($doc['url']))<a href="{{ $doc['url'] }}" style="text-decoration:underline">{{ $doc['number'] }}</a>@else{{ $doc['number'] }}@endif</td>
                                <td>{{ ! empty($doc['date']) ? qalam_admin_date($doc['date'], false) : '—' }}</td>
                                <td>{{ $doc['status'] ?? '—' }}</td>
                                <td>{{ $doc['total'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif

    <x-filament::section :heading="$t('history')">
        @php($timeline = $this->timeline())
        @if ($timeline->isEmpty())
            <p class="qcrm-muted">{{ $t('no_history') }}</p>
        @else
            <div class="qcrm-timeline">
                @foreach ($timeline as $event)
                    <div class="qcrm-event" data-kind="{{ $event->kind }}">
                        <div class="qcrm-muted">{{ $t('kind_'.$event->kind) }} · {{ qalam_admin_date($event->created_at) }}@if ($event->user) · {{ $event->user->name }}@endif @if ($event->deal) · {{ $event->deal->title }}@endif</div>
                        <div class="qcrm-body">{{ $event->body }}</div>
                        @if ($event->link && str_starts_with($event->link, url('/')))<a href="{{ $event->link }}" style="text-decoration:underline;font-size:.85rem">{{ $t('open_link') }}</a>@endif
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
