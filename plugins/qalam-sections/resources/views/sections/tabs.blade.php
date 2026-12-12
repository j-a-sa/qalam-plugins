@php
    use QalamSections\Blocks\TabsBlock;
    use QalamSections\Section;
    $tabs = TabsBlock::items($c);
    $vertical = ($c['orientation'] ?? 'horizontal') === 'vertical';
    $id = $tabs !== [] ? TabsBlock::domId($c) : '';
@endphp
@if ($tabs !== [])
<section {!! Section::wrapper($c, 'tabs', $vertical ? 'qs-tabs-vertical' : '') !!} data-qs-tabs="{{ $vertical ? 'vertical' : 'horizontal' }}">
    @if (filled($c['heading'] ?? null))<div class="qs-head"><h2>{{ $c['heading'] }}</h2></div>@endif
    <div class="qs-tabs-body">
        <div class="qs-tablist" role="tablist" aria-orientation="{{ $vertical ? 'vertical' : 'horizontal' }}"@if (filled($c['heading'] ?? null)) aria-label="{{ $c['heading'] }}"@endif hidden>
            @foreach ($tabs as $i => $tab)<button type="button" class="qs-tab" role="tab" id="{{ $id }}-tab-{{ $i + 1 }}" aria-controls="{{ $id }}-panel-{{ $i + 1 }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? '0' : '-1' }}">{{ $tab['title'] }}</button>@endforeach
        </div>
        <div class="qs-tabpanels">
            @foreach ($tabs as $i => $tab)
                <div class="qs-tabpanel" role="tabpanel" id="{{ $id }}-panel-{{ $i + 1 }}" aria-labelledby="{{ $id }}-tab-{{ $i + 1 }}" tabindex="0">
                    <h3 class="qs-tab-title">{{ $tab['title'] }}</h3>
                    {!! $tab['body'] !!}
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif
