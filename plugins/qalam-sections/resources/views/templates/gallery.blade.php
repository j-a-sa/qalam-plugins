@php($t = fn (string $key, array $replace = []) => __('qalam-sections::templates.'.$key, $replace))
<x-filament-panels::page>
    <style>
        .qt-bar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem 1.5rem}
        .qt-filters{display:flex;flex-wrap:wrap;gap:.35rem}
        .qt-filter{padding:.4rem .9rem;border-radius:999px;border:1px solid color-mix(in oklab,var(--gray-500) 30%,transparent);font-size:.85rem;background:transparent;cursor:pointer}
        .qt-filter[aria-pressed=true]{background:var(--primary-600);border-color:var(--primary-600);color:#fff}
        .qt-filter:focus-visible,.qt-select:focus-visible,.qt-open:focus-visible{outline:2px solid var(--primary-500);outline-offset:2px}
        .qt-language{display:flex;align-items:center;gap:.5rem;font-size:.85rem}
        .qt-note{margin:.35rem 0 0;font-size:.8rem;opacity:.75}
        .qt-select{border-radius:.5rem;border:1px solid color-mix(in oklab,var(--gray-500) 30%,transparent);padding:.4rem 2rem .4rem .6rem;background-color:transparent;font-size:.85rem}
        .qt-grid{display:grid;gap:1.25rem;grid-template-columns:repeat(auto-fill,minmax(18rem,1fr))}
        .qt-card{display:flex;flex-direction:column;border:1px solid color-mix(in oklab,var(--gray-500) 20%,transparent);border-radius:.75rem;overflow:hidden;background:var(--color-white,#fff)}
        .dark .qt-card{background:color-mix(in oklab,var(--gray-900) 90%,transparent)}
        .qt-shot{position:relative;aspect-ratio:4/3;overflow:hidden;background:#fff;border-block-end:1px solid color-mix(in oklab,var(--gray-500) 20%,transparent)}
        .qt-shot iframe{position:absolute;inset-block-start:0;inset-inline-start:0;width:400%;height:400%;border:0;transform:scale(.25);transform-origin:0 0;pointer-events:none}
        [dir=rtl] .qt-shot iframe{transform-origin:100% 0}
        .qt-body{display:flex;flex-direction:column;gap:.4rem;flex:1;padding:1rem}
        .qt-category{align-self:flex-start;font-size:.7rem;padding:.1rem .5rem;border-radius:999px;background:color-mix(in oklab,var(--primary-500) 12%,transparent);color:var(--primary-600)}
        .qt-body h2{font-weight:600;font-size:1rem;margin:0}
        .qt-body p{font-size:.85rem;opacity:.75;margin:0;flex:1}
        .qt-actions{display:flex;flex-wrap:wrap;align-items:center;gap:.75rem;margin-block-start:.6rem}
        .qt-open{font-size:.85rem;text-decoration:underline;color:var(--primary-600)}
    </style>

    <div x-data="{ category: '' }" style="display:flex;flex-direction:column;gap:1.25rem">
        <div class="qt-bar">
            <div class="qt-filters" role="group" aria-label="{{ $t('filter') }}">
                <button type="button" class="qt-filter" x-on:click="category = ''" x-bind:aria-pressed="category === '' ? 'true' : 'false'" aria-pressed="true">{{ $t('all') }}</button>
                @foreach ($categories as $id => $label)
                    <button type="button" class="qt-filter" x-on:click="category = '{{ $id }}'" x-bind:aria-pressed="category === '{{ $id }}' ? 'true' : 'false'" aria-pressed="false">{{ $label }}</button>
                @endforeach
            </div>
            @if (count($locales) > 1)
                <div class="qt-language-box">
                    <label class="qt-language">
                        <span>{{ $t('language') }}</span>
                        <select class="qt-select" wire:model.live="locale">
                            @foreach ($locales as $code => $name)
                                <option value="{{ $code }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if ($note)<p class="qt-note" role="status">{{ $note }}</p>@endif
                </div>
            @endif
        </div>

        <div class="qt-grid">
            @foreach ($cards as $card)
                <article class="qt-card" wire:key="qt-{{ $card['key'] }}-{{ $current }}" data-qt-category="{{ $card['category'] }}" x-show="category === '' || category === '{{ $card['category'] }}'">
                    <div class="qt-shot"><iframe src="{{ $card['preview'] }}" title="{{ $t('preview_of', ['name' => $card['name']]) }}" loading="lazy" tabindex="-1"></iframe></div>
                    <div class="qt-body">
                        <span class="qt-category">{{ $card['categoryLabel'] }}</span>
                        <h2>{{ $card['name'] }}</h2>
                        <p>{{ $card['description'] }}</p>
                        <div class="qt-actions">
                            @if ($canCreate)
                                <x-filament::button size="sm" icon="heroicon-m-plus" wire:click="createPage('{{ $card['key'] }}')" wire:loading.attr="disabled" wire:target="createPage">{{ $t('create') }}</x-filament::button>
                            @endif
                            <a class="qt-open" href="{{ $card['preview'] }}" target="_blank" rel="noopener">{{ $t('preview') }}</a>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
