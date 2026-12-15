<x-filament-panels::page>
    @php($t = fn (string $key, array $r = []) => __('qalam-crm::messages.'.$key, $r))
    <style>
        .qcrm-board{display:flex;gap:.8rem;overflow-x:auto;padding-bottom:.6rem;scroll-snap-type:x mandatory}
        .qcrm-col{flex:0 0 min(82vw,270px);scroll-snap-align:start;display:flex;flex-direction:column;gap:.55rem;padding:.7rem;border-radius:.8rem;background:rgba(127,127,127,.08)}
        .qcrm-col h3{margin:0;font-size:.95rem;font-weight:700;display:flex;justify-content:space-between;gap:.5rem}
        .qcrm-sum{font-size:.78rem;opacity:.7;font-weight:400}
        .qcrm-card{display:flex;flex-direction:column;gap:.35rem;padding:.65rem .7rem;border-radius:.6rem;background:var(--qcrm-card,#fff);box-shadow:0 1px 2px rgba(0,0,0,.08);font-size:.88rem}
        .dark .qcrm-card{--qcrm-card:rgba(255,255,255,.06)}
        .qcrm-card a{font-weight:600;text-decoration:none}
        .qcrm-card a:hover{text-decoration:underline}
        .qcrm-meta{font-size:.78rem;opacity:.7}
        .qcrm-card select{font:inherit;font-size:.8rem;padding:.25rem .4rem;border-radius:.4rem;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit}
        .qcrm-empty{font-size:.8rem;opacity:.55}
        .qcrm-filter{display:flex;gap:.5rem;align-items:center;flex-wrap:wrap;font-size:.88rem}
        .qcrm-filter select{font:inherit;padding:.3rem .5rem;border-radius:.45rem;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit}
    </style>
    <div class="qcrm-filter">
        <label for="qcrm-owner">{{ $t('owner') }}</label>
        <select id="qcrm-owner" wire:change="filterOwner($event.target.value === '' ? null : parseInt($event.target.value))">
            <option value="">{{ $t('everyone') }}</option>
            @foreach ($this->team() as $id => $name)<option value="{{ $id }}" @selected($this->owner === $id)>{{ $name }}</option>@endforeach
        </select>
    </div>
    <div class="qcrm-board">
        @foreach ($this->columns() as $column)
            <section class="qcrm-col" aria-label="{{ $column['label'] }}">
                <h3><span>{{ $column['label'] }} <span class="qcrm-sum">({{ $column['deals']->count() }})</span></span><span class="qcrm-sum">{{ $column['total'] }}</span></h3>
                @forelse ($column['deals'] as $deal)
                    <article class="qcrm-card" wire:key="deal-{{ $deal->id }}">
                        <a href="{{ $this->editUrl($deal) }}">{{ $deal->title }}</a>
                        <span class="qcrm-meta">{{ \QalamCrm\Crm::money($deal->value) }}@if ($deal->contact) · {{ $deal->contact->name }}@endif</span>
                        @if ($deal->expected_close)<span class="qcrm-meta">{{ $t('expected_close') }}: {{ qalam_admin_date($deal->expected_close, false) }}</span>@endif
                        <select aria-label="{{ $t('move_to') }}" wire:change="move({{ $deal->id }}, $event.target.value)">
                            @foreach (\QalamCrm\Models\Deal::stages() as $key => $label)<option value="{{ $key }}" @selected($deal->stage === $key)>{{ $label }}</option>@endforeach
                        </select>
                    </article>
                @empty
                    <p class="qcrm-empty">{{ $t('no_deals') }}</p>
                @endforelse
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
