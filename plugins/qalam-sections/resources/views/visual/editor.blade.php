@php($t = fn (string $key, array $replace = []) => __('qalam-sections::visual.'.$key, $replace))
@php($count = count($nodes))
<x-filament-panels::page>
    <style>
        .qv{display:grid;grid-template-columns:minmax(0,1fr) 24rem;gap:1rem;align-items:start}
        @media (max-width:1100px){.qv{grid-template-columns:minmax(0,1fr)}}
        .qv-stage{display:flex;flex-direction:column;gap:.5rem;min-width:0}
        .qv-devices{display:flex;gap:.25rem;justify-content:center}
        .qv-device{padding:.35rem .75rem;border-radius:.5rem;border:1px solid color-mix(in oklab,var(--gray-500) 30%,transparent);font-size:.85rem;background:transparent;cursor:pointer}
        .qv-device[aria-pressed=true]{background:var(--primary-600);border-color:var(--primary-600);color:#fff}
        .qv-device:focus-visible,.qv-label:focus-visible,.qv-handle:focus-visible,.qv-pick:focus-visible,.qv-select:focus-visible{outline:2px solid var(--primary-500);outline-offset:2px}
        .qv-frame-wrap{display:flex;justify-content:center;background:color-mix(in oklab,var(--gray-500) 10%,transparent);border-radius:.75rem;padding:.5rem;overflow:auto}
        .qv-frame{display:block;width:100%;height:calc(100vh - 13rem);min-height:32rem;border:0;border-radius:.5rem;background:#fff;transition:width .2s ease}
        .qv-frame-wrap[data-device=tablet] .qv-frame{width:768px;max-width:none}
        .qv-frame-wrap[data-device=mobile] .qv-frame{width:375px;max-width:none}
        .qv-panel{display:flex;flex-direction:column;gap:1rem;position:sticky;top:4.5rem;max-height:calc(100vh - 5.5rem);overflow:auto;padding-inline-end:.25rem}
        .qv-card{border:1px solid color-mix(in oklab,var(--gray-500) 20%,transparent);border-radius:.75rem;padding:.875rem;background:var(--color-white,#fff)}
        .dark .qv-card{background:color-mix(in oklab,var(--gray-900) 90%,transparent)}
        .qv-card-head{display:flex;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.75rem}
        .qv-card-head h2{font-weight:600;font-size:.95rem;margin:0}
        .qv-status{font-size:.8rem;opacity:.75}
        .qv-status-dirty{color:var(--warning-600);opacity:1}
        .qv-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:.35rem}
        .qv-item{display:flex;align-items:center;gap:.35rem;padding:.35rem;border:1px solid color-mix(in oklab,var(--gray-500) 18%,transparent);border-radius:.5rem}
        .qv-item-selected{border-color:var(--primary-500);background:color-mix(in oklab,var(--primary-500) 8%,transparent)}
        .qv-item-hidden .qv-label{opacity:.55}
        .qv-handle{cursor:grab;padding:.15rem .25rem;opacity:.6;user-select:none;line-height:1;background:transparent;border:0}
        .qv-label{flex:1;min-width:0;text-align:start;background:transparent;border:0;padding:.15rem .25rem;cursor:pointer;font-size:.85rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .qv-type{display:block;font-size:.7rem;opacity:.6}
        .qv-badge{font-size:.7rem;padding:0 .35rem;border-radius:.35rem;background:color-mix(in oklab,var(--gray-500) 15%,transparent);margin-inline-start:.25rem}
        .qv-tools{display:flex;align-items:center;flex-shrink:0}
        .qv-empty{font-size:.85rem;opacity:.7;margin:0}
        .qv-help{margin:.5rem 0 0;font-size:.75rem;opacity:.7}
        .qv-add{display:flex;flex-direction:column;gap:.5rem}
        .qv-add label{font-size:.8rem;font-weight:500}
        .qv-select{width:100%;border-radius:.5rem;border:1px solid color-mix(in oklab,var(--gray-500) 30%,transparent);padding:.4rem .5rem;background:transparent;font-size:.85rem}
        .qv-picker{display:flex;flex-direction:column;gap:.75rem;max-height:24rem;overflow:auto;padding:.125rem}
        .qv-group h3{font-size:.75rem;font-weight:600;opacity:.7;margin:0 0 .35rem}
        .qv-picks{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.35rem}
        .qv-pick{width:100%;height:100%;text-align:start;padding:.45rem .6rem;border-radius:.5rem;border:1px solid color-mix(in oklab,var(--gray-500) 25%,transparent);background:transparent;font-size:.8rem;line-height:1.35;cursor:pointer}
        .qv-pick:hover{border-color:var(--primary-500);background:color-mix(in oklab,var(--primary-500) 8%,transparent)}
        .qv-form-actions{display:flex;gap:.5rem;margin-top:1rem;flex-wrap:wrap}
        .qv-note{font-size:.85rem;margin:0 0 .5rem}
        .fi-sortable-ghost{opacity:.35}
    </style>

    <div class="qv" id="qalam-visual" data-preview="{{ $previewUrl }}" data-leave="{{ $t('leave_warning') }}">
        <div class="qv-stage">
            <div wire:ignore>
                <div class="qv-devices" role="group" aria-label="{{ $t('device') }}">
                    <button type="button" class="qv-device" data-qv-device="desktop" aria-pressed="true">{{ $t('desktop') }}</button>
                    <button type="button" class="qv-device" data-qv-device="tablet" aria-pressed="false">{{ $t('tablet') }}</button>
                    <button type="button" class="qv-device" data-qv-device="mobile" aria-pressed="false">{{ $t('mobile') }}</button>
                </div>
                <div class="qv-frame-wrap" data-device="desktop">
                    <iframe class="qv-frame" id="qalam-visual-frame" src="{{ $previewUrl }}" title="{{ $t('preview') }}"></iframe>
                </div>
            </div>
        </div>

        <aside class="qv-panel" aria-label="{{ $t('panel') }}">
            @if ($editingBlock !== null)
                <section class="qv-card" id="qv-form" aria-labelledby="qv-form-title">
                    <div class="qv-card-head">
                        <h2 id="qv-form-title">{{ $insertAt !== null ? $t('adding', ['block' => $editingLabel]) : $editingLabel }}</h2>
                        <x-filament::icon-button icon="heroicon-m-x-mark" color="gray" size="sm" :label="$t('close')" wire:click="closeBlock" />
                    </div>
                    <form wire:submit="applyBlock">
                        {{ $this->blockForm }}
                        <div class="qv-form-actions">
                            <x-filament::button type="submit">{{ $insertAt !== null ? $t('insert') : $t('apply') }}</x-filament::button>
                            <x-filament::button color="gray" wire:click="closeBlock">{{ $t('cancel') }}</x-filament::button>
                        </div>
                    </form>
                </section>
            @elseif ($selected !== null && isset($nodes[$selected]))
                <section class="qv-card">
                    <div class="qv-card-head">
                        <h2>{{ $nodes[$selected]['type'] ?? $nodes[$selected]['label'] }}</h2>
                        <x-filament::icon-button icon="heroicon-m-x-mark" color="gray" size="sm" :label="$t('close')" wire:click="closeBlock" />
                    </div>
                    <p class="qv-note">{{ $nodes[$selected]['block'] ? $t('not_editable') : $t('text_hint') }}</p>
                    <x-filament::link :href="$editUrl">{{ $t('normal_editor') }}</x-filament::link>
                </section>
            @endif

            <section class="qv-card" aria-labelledby="qv-structure-title">
                <div class="qv-card-head">
                    <h2 id="qv-structure-title">{{ $t('structure') }}</h2>
                    <span @class(['qv-status', 'qv-status-dirty' => $dirty]) role="status">{{ $dirty ? $t('unsaved') : $t('all_saved') }}</span>
                </div>
                <p class="fi-sr-only" role="status" aria-live="polite" aria-atomic="true">{{ $announcement }}</p>
                @if ($count === 0)
                    <p class="qv-empty">{{ $t('empty') }}</p>
                @endif
                <ol class="qv-list" id="qalam-visual-list" aria-describedby="qv-list-help">
                    @foreach ($nodes as $node)
                        <li wire:key="qv-{{ $revision }}-{{ $node['index'] }}" data-qv-index="{{ $node['index'] }}" @class(['qv-item', 'qv-item-selected' => $selected === $node['index'], 'qv-item-hidden' => $node['hidden']])>
                            <span class="qv-handle" aria-hidden="true" title="{{ $t('drag') }}">&#8942;&#8942;</span>
                            <button type="button" class="qv-label" data-qv-action="select" wire:click="selectNode({{ $node['index'] }})" @if ($selected === $node['index']) aria-current="true" @endif title="{{ $node['label'] }}">
                                @if ($node['type'])<span class="qv-type">{{ $node['type'] }}</span>@endif
                                {{ $node['label'] !== '' ? $node['label'] : $t('empty_node') }}
                                @if ($node['hidden'])<span class="qv-badge">{{ $t('hidden') }}</span>@endif
                            </button>
                            <div class="qv-tools">
                                <x-filament::icon-button icon="heroicon-m-arrow-up" color="gray" size="sm" data-qv-action="up" :label="$t('move_up', ['position' => $node['index'] + 1])" :disabled="$node['index'] === 0" wire:click="moveUp({{ $node['index'] }})" />
                                <x-filament::icon-button icon="heroicon-m-arrow-down" color="gray" size="sm" data-qv-action="down" :label="$t('move_down', ['position' => $node['index'] + 1])" :disabled="$node['index'] === $count - 1" wire:click="moveDown({{ $node['index'] }})" />
                                <x-filament::icon-button icon="heroicon-m-document-duplicate" color="gray" size="sm" data-qv-action="duplicate" :label="$t('duplicate', ['position' => $node['index'] + 1])" wire:click="duplicateNode({{ $node['index'] }})" />
                                @if ($node['hideable'])
                                    <x-filament::icon-button :icon="$node['hidden'] ? 'heroicon-m-eye' : 'heroicon-m-eye-slash'" color="gray" size="sm" data-qv-action="toggle" :label="$t($node['hidden'] ? 'show' : 'hide', ['position' => $node['index'] + 1])" wire:click="toggleNode({{ $node['index'] }})" />
                                @endif
                                <x-filament::icon-button icon="heroicon-m-trash" color="danger" size="sm" data-qv-action="delete" :label="$t('delete', ['position' => $node['index'] + 1])" wire:click="removeNode({{ $node['index'] }})" />
                            </div>
                        </li>
                    @endforeach
                </ol>
                <p class="qv-help" id="qv-list-help">{{ $t('list_help') }}</p>
            </section>

            <section class="qv-card" aria-labelledby="qv-add-title">
                <div class="qv-card-head"><h2 id="qv-add-title">{{ $t('add') }}</h2></div>
                <div class="qv-add" x-data="{ q: '', has(text) { const q = this.q.trim().toLowerCase(); return q === '' || String(text).toLowerCase().includes(q) }, any(texts) { return texts.some((text) => this.has(text)) } }">
                    <label for="qv-new-position">{{ $t('add_where') }}</label>
                    <select id="qv-new-position" class="qv-select" wire:model="newPosition">
                        <option value="end">{{ $t('at_end') }}</option>
                        <option value="start">{{ $t('at_start') }}</option>
                        @foreach ($nodes as $node)
                            <option value="after:{{ $node['index'] }}">{{ $t('after', ['position' => $node['index'] + 1, 'label' => mb_strimwidth($node['label'] !== '' ? $node['label'] : ($node['type'] ?? ''), 0, 40, '…')]) }}</option>
                        @endforeach
                    </select>
                    <label for="qv-search">{{ $t('search') }}</label>
                    <input type="search" id="qv-search" class="qv-select" x-model="q" x-on:keydown.enter.prevent autocomplete="off" placeholder="{{ $t('search_placeholder') }}" aria-controls="qv-picker" aria-describedby="qv-pick-help">
                    <div class="qv-picker" id="qv-picker">
                        @foreach ($picker as $group)
                            <section class="qv-group" aria-labelledby="qv-group-{{ $loop->index }}" x-show="any(@js($group['search']))">
                                <h3 id="qv-group-{{ $loop->index }}">{{ $group['label'] }}</h3>
                                <ul class="qv-picks">
                                    @foreach ($group['blocks'] as $block)
                                        <li x-show="has(@js($block['search']))"><button type="button" class="qv-pick" data-qv-action="pick" wire:click="pick(@js($block['id']))">{{ $block['label'] }}</button></li>
                                    @endforeach
                                </ul>
                            </section>
                        @endforeach
                        <p class="qv-empty" role="status" x-cloak x-show="! any(@js($pickerSearch))">{{ $t('no_results') }}</p>
                    </div>
                    <p class="qv-help" id="qv-pick-help" style="margin:0">{{ $t('pick_help') }}</p>
                </div>
            </section>

            <section class="qv-card" aria-labelledby="qv-template-title">
                <div class="qv-card-head"><h2 id="qv-template-title">{{ __('qalam-sections::templates.insert') }}</h2></div>
                <form class="qv-add" wire:submit="insertTemplate">
                    <label for="qv-new-template">{{ __('qalam-sections::templates.title') }}</label>
                    <select id="qv-new-template" class="qv-select" wire:model="newTemplate" required>
                        <option value="">{{ __('qalam-sections::templates.choose') }}</option>
                        @foreach ($templates as $group => $options)
                            <optgroup label="{{ $group }}">
                                @foreach ($options as $value => $name)
                                    <option value="{{ \Illuminate\Support\Str::after($value, \QalamSections\Templates\Library::PREFIX) }}">{{ $name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <p class="qv-help" style="margin:0">{{ __('qalam-sections::templates.insert_help') }}</p>
                    @if ($templateNote)<p class="qv-help" style="margin:0">{{ $templateNote }}</p>@endif
                    <div><x-filament::button type="submit" icon="heroicon-m-rectangle-stack" size="sm" color="gray">{{ __('qalam-sections::templates.insert_button') }}</x-filament::button></div>
                </form>
            </section>
        </aside>
    </div>

    @script
    <script nonce="{{ \App\Core\Security\Csp::nonce() }}">
        const root = document.getElementById('qalam-visual');
        const frame = document.getElementById('qalam-visual-frame');
        const wrap = root.querySelector('.qv-frame-wrap');
        const origin = window.location.origin;
        const base = root.dataset.preview;
        let selected = $wire.selected;
        let scrollY = 0;

        const send = (message) => {
            if (frame.contentWindow) frame.contentWindow.postMessage(Object.assign({ source: 'qalam-visual' }, message), origin);
        };

        window.addEventListener('message', (event) => {
            if (event.origin !== origin || event.source !== frame.contentWindow || !event.data || event.data.source !== 'qalam-visual-frame') return;
            if (event.data.type === 'ready') {
                send({ type: 'scroll', y: scrollY });
                send({ type: 'highlight', index: selected, reveal: false });
            } else if (event.data.type === 'scrolled') {
                scrollY = Number(event.data.y) || 0;
            } else if (event.data.type === 'select' && Number.isInteger(event.data.index)) {
                $wire.selectNode(event.data.index);
            }
        });

        $wire.on('qalam-visual-refresh', (params) => {
            selected = Number.isInteger(params.selected) ? params.selected : null;
            frame.src = base + (base.includes('?') ? '&' : '?') + 'r=' + params.revision;
        });

        $wire.on('qalam-visual-select', (params) => {
            selected = Number.isInteger(params.index) ? params.index : null;
            send({ type: 'highlight', index: selected, reveal: true });
        });

        root.querySelectorAll('[data-qv-device]').forEach((button) => {
            button.addEventListener('click', () => {
                wrap.dataset.device = button.dataset.qvDevice;
                root.querySelectorAll('[data-qv-device]').forEach((other) => other.setAttribute('aria-pressed', other === button ? 'true' : 'false'));
            });
        });

        const list = document.getElementById('qalam-visual-list');
        const panel = root.querySelector('.qv-panel');
        let pending = null;
        let pendingTimer = null;

        const expect = (find) => {
            pending = find;
            clearTimeout(pendingTimer);
            pendingTimer = setTimeout(() => { pending = null; }, 8000);
        };

        new MutationObserver(() => requestAnimationFrame(() => {
            const target = pending ? pending() : null;
            if (target) {
                pending = null;
                target.focus();
            }
        })).observe(panel, { childList: true, subtree: true });

        panel.addEventListener('click', (event) => {
            const button = event.target.closest ? event.target.closest('[data-qv-action]') : null;
            if (!button || button.disabled) return;
            const action = button.dataset.qvAction;
            if (action === 'pick') {
                expect(() => panel.querySelector('#qv-form input:not([type=hidden]), #qv-form select, #qv-form textarea'));
                return;
            }
            const item = button.closest('[data-qv-index]');
            if (!item || action === 'select') return;
            const index = Number(item.dataset.qvIndex);
            const total = panel.querySelectorAll('[data-qv-index]').length;
            const next = action === 'up' ? index - 1 : (action === 'down' || action === 'duplicate' ? index + 1 : (action === 'delete' ? Math.min(index, total - 2) : index));
            const revision = $wire.revision;
            expect(() => {
                if ($wire.revision === revision) return null;
                const row = panel.querySelector('[data-qv-index="' + next + '"]');
                if (!row) return document.getElementById('qv-new-position');
                const same = action === 'delete' ? null : row.querySelector('[data-qv-action="' + action + '"]');
                return same && !same.disabled ? same : row.querySelector('[data-qv-action="select"]');
            });
        });

        if (window.Sortable && list) {
            window.Sortable.create(list, {
                handle: '.qv-handle',
                draggable: '.qv-item',
                animation: 150,
                ghostClass: 'fi-sortable-ghost',
                onEnd(event) {
                    const from = event.oldDraggableIndex;
                    const to = event.newDraggableIndex;
                    if (from === to || from === undefined || to === undefined) return;
                    event.item.remove();
                    list.insertBefore(event.item, list.children[from] || null);
                    $wire.moveNode(from, to);
                },
            });
        }

        document.addEventListener('keydown', (event) => {
            if (!(event.ctrlKey || event.metaKey) || event.altKey || !document.body.contains(root)) return;
            if (event.target.closest && event.target.closest('input,textarea,select,[contenteditable],.fi-modal')) return;
            const key = event.key.toLowerCase();
            if (key === 'z' && !event.shiftKey) {
                event.preventDefault();
                $wire.undo();
            } else if ((key === 'z' && event.shiftKey) || key === 'y') {
                event.preventDefault();
                $wire.redo();
            }
        });

        window.addEventListener('beforeunload', (event) => {
            if (document.body.contains(root) && $wire.dirty) {
                event.preventDefault();
                event.returnValue = '';
            }
        });

        document.addEventListener('livewire:navigate', (event) => {
            if (document.body.contains(root) && $wire.dirty && !window.confirm(root.dataset.leave)) event.preventDefault();
        });
    </script>
    @endscript
</x-filament-panels::page>
