@php($t = fn ($key, $r = []) => __('qalam-hr::messages.'.$key, $r))
@php($e = $this->record)
@php($sum = $this->summary())
@php($days = (int) \QalamHr\Hr::setting('document_days', 30))
<x-filament-panels::page>
    <style>
        .qhr{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2fr);gap:1rem;align-items:start}
        .qhr-col{display:grid;gap:1rem}
        .qhr-card{padding:1.1rem 1.2rem;border:1px solid rgba(127,127,127,.25);border-radius:.8rem}
        .qhr-card h3{margin:0 0 .7rem;font-weight:700}
        .qhr-big{font-size:2rem;font-weight:800;line-height:1.1}
        .qhr-sub{opacity:.7;font-size:.85rem}
        .qhr-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.6rem;margin-top:.8rem;text-align:center}
        .qhr-stats div{padding:.5rem;border-radius:.6rem;background:rgba(127,127,127,.08)}
        .qhr-stats b{display:block;font-size:1.15rem}
        .qhr dl{display:grid;grid-template-columns:auto 1fr;gap:.35rem .8rem;margin:0;font-size:.88rem}
        .qhr dt{opacity:.65}
        .qhr dd{margin:0;overflow-wrap:anywhere}
        .qhr table{width:100%;border-collapse:collapse;font-size:.88rem}
        .qhr th,.qhr td{padding:.45rem .4rem;border-bottom:1px solid rgba(127,127,127,.18);text-align:start;vertical-align:top}
        .qhr th{font-weight:600;opacity:.7}
        .qhr-scroll{overflow-x:auto}
        .qhr-pill{display:inline-block;font-size:.72rem;padding:.08rem .5rem;border-radius:1rem;background:rgba(127,127,127,.15)}
        .qhr-ok{background:rgba(22,163,74,.15);color:#15803d}
        .qhr-warn{background:rgba(217,119,6,.15);color:#b45309}
        .qhr-bad{background:rgba(220,38,38,.15);color:#b91c1c}
        .qhr-link{color:rgb(var(--primary-600));text-decoration:underline;cursor:pointer;background:none;border:0;padding:0;font:inherit}
        .qhr-empty{opacity:.6;margin:0}
        @media (max-width:900px){.qhr{grid-template-columns:1fr}}
    </style>
    <div class="qhr">
        <div class="qhr-col">
            <div class="qhr-card">
                <h3>{{ $t('annual_balance') }}</h3>
                <div class="qhr-big">{{ $sum['balance'] }} <small style="font-size:.9rem;font-weight:400">{{ $t('days_unit') }}</small></div>
                <div class="qhr-stats">
                    <div><b>{{ $sum['allowance'] }}</b><span class="qhr-sub">{{ $t('allowance') }}</span></div>
                    <div><b>{{ $sum['used'] }}</b><span class="qhr-sub">{{ $t('used') }}</span></div>
                    <div><b>{{ $sum['years'] }}</b><span class="qhr-sub">{{ $t('years_service') }}</span></div>
                </div>
            </div>
            <div class="qhr-card">
                <h3>{{ $t('overview') }}</h3>
                <dl>
                    <dt>{{ $t('number') }}</dt><dd dir="ltr">{{ $e->number }}</dd>
                    <dt>{{ $t('status') }}</dt><dd><span class="qhr-pill">{{ \QalamHr\Models\Employee::statuses()[$e->status] ?? $e->status }}</span></dd>
                    @if ($e->job_title)<dt>{{ $t('job_title') }}</dt><dd>{{ $e->job_title }}</dd>@endif
                    @if ($e->department)<dt>{{ $t('department') }}</dt><dd>{{ $e->department->name }}</dd>@endif
                    @if ($e->manager)<dt>{{ $t('manager') }}</dt><dd><a class="qhr-link" href="{{ \QalamHr\Filament\Resources\Employees\EmployeeResource::getUrl('view', ['record' => $e->manager_id]) }}">{{ $e->manager->name }}</a></dd>@endif
                    <dt>{{ $t('contract_type') }}</dt><dd>{{ \QalamHr\Models\Employee::contracts()[$e->contract_type] ?? $e->contract_type }}</dd>
                    @if ($e->hired_on)<dt>{{ $t('hired_on') }}</dt><dd>{{ $e->hired_on->toDateString() }}</dd>@endif
                    @if ($e->left_on)<dt>{{ $t('left_on') }}</dt><dd>{{ $e->left_on->toDateString() }}</dd>@endif
                    @if ($e->salary !== null)<dt>{{ $t('salary') }}</dt><dd>{{ \QalamHr\Hr::money($e->salary) }}</dd>@endif
                    @if ($e->email)<dt>{{ $t('email') }}</dt><dd dir="ltr"><a class="qhr-link" href="mailto:{{ $e->email }}">{{ $e->email }}</a></dd>@endif
                    @if ($e->phone)<dt>{{ $t('phone') }}</dt><dd dir="ltr">{{ $e->phone }}</dd>@endif
                    @if ($e->national_id)<dt>{{ $t('national_id') }}</dt><dd dir="ltr">{{ $e->national_id }}</dd>@endif
                    @if ($e->nationality)<dt>{{ $t('nationality') }}</dt><dd>{{ $e->nationality }}</dd>@endif
                    @if ($e->user)<dt>{{ $t('user') }}</dt><dd>{{ $e->user->name }}</dd>@endif
                    @if ($e->application_id)<dt>{{ $t('source') }}</dt><dd>{{ $t('from_jobs') }}</dd>@endif
                </dl>
                @if ($e->notes)<p style="margin:.8rem 0 0;white-space:pre-line">{{ $e->notes }}</p>@endif
            </div>
            @php($team = $this->team())
            @if ($team->isNotEmpty())
                <div class="qhr-card">
                    <h3>{{ $t('team') }}</h3>
                    @foreach ($team as $member)
                        <div><a class="qhr-link" href="{{ \QalamHr\Filament\Resources\Employees\EmployeeResource::getUrl('view', ['record' => $member->id]) }}">{{ $member->name }}</a> <span class="qhr-sub">{{ $member->job_title }}</span></div>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="qhr-col">
            <div class="qhr-card">
                <h3>{{ $t('leaves') }}</h3>
                @php($leaves = $this->leaves())
                @if ($leaves->isEmpty())
                    <p class="qhr-empty">{{ $t('no_leaves') }}</p>
                @else
                    <div class="qhr-scroll"><table>
                        <thead><tr><th>{{ $t('leave_type') }}</th><th>{{ $t('period') }}</th><th>{{ $t('days') }}</th><th>{{ $t('status') }}</th></tr></thead>
                        <tbody>
                        @foreach ($leaves as $leave)
                            <tr>
                                <td>{{ \QalamHr\Models\Leave::types()[$leave->type] ?? $leave->type }}</td>
                                <td>{{ $t('period_value', ['from' => $leave->starts_on->toDateString(), 'to' => $leave->ends_on->toDateString()]) }}</td>
                                <td>{{ $leave->days }}</td>
                                <td><span class="qhr-pill {{ ['approved' => 'qhr-ok', 'rejected' => 'qhr-bad', 'pending' => 'qhr-warn'][$leave->status] ?? '' }}">{{ \QalamHr\Models\Leave::statuses()[$leave->status] ?? $leave->status }}</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                @endif
            </div>
            <div class="qhr-card">
                <h3>{{ $t('documents') }}</h3>
                @php($documents = $this->documents())
                @if ($documents->isEmpty())
                    <p class="qhr-empty">{{ $t('no_documents') }}</p>
                @else
                    <div class="qhr-scroll"><table>
                        <thead><tr><th>{{ $t('document_title') }}</th><th>{{ $t('expires_on') }}</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($documents as $document)
                            <tr>
                                <td>{{ $document->title }}</td>
                                <td>
                                    @if ($document->expires_on)
                                        <span class="qhr-pill {{ $document->expired() ? 'qhr-bad' : ($document->expiresSoon($days) ? 'qhr-warn' : '') }}">{{ $document->expires_on->toDateString() }}</span>
                                    @else
                                        <span class="qhr-sub">{{ $t('no_expiry') }}</span>
                                    @endif
                                </td>
                                <td>@if ($document->hasFile())<button type="button" class="qhr-link" wire:click="download({{ $document->id }})">{{ $t('download') }}</button>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                @endif
            </div>
        </div>
    </div>
</x-filament-panels::page>
