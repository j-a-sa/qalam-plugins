<div class="qkb-suggest" data-qkb-suggest data-url="{{ $suggest }}" data-locale="{{ $locale }}" style="margin:1rem 0;padding:1.1rem 1.3rem;border:1px solid var(--q-border,rgba(0,0,0,.12));border-radius:.9rem;background:var(--q-surface,rgba(0,0,0,.03))">
    <h2 style="margin:0 0 .4rem;font-size:1.1rem">{{ __('qalam-knowledge-base::messages.before_ticket') }}</h2>
    <p data-qkb-heading style="margin:0 0 .5rem;opacity:.8">{{ __('qalam-knowledge-base::messages.popular') }}</p>
    <ul data-qkb-list style="margin:0 0 .6rem;padding-inline-start:1.2rem;display:grid;gap:.3rem">
        @foreach ($popular as $item)<li><a href="{{ \QalamKnowledgeBase\KnowledgeBase::url($item, $locale) }}">{{ $item->title }}</a></li>@endforeach
    </ul>
    <a href="{{ $search }}" style="font-weight:700">{{ __('qalam-knowledge-base::messages.browse_all') }}</a>
    <span data-qkb-matches hidden>{{ __('qalam-knowledge-base::messages.matching') }}</span>
</div>
<script nonce="{{ \App\Core\Security\Csp::nonce() }}">
(function () {
    function init() {
        var box = document.querySelector('[data-qkb-suggest]');
        var form = document.querySelector('[data-qh-form]');
        if (!box || !form || !window.fetch) return;
        var input = form.querySelector('input[name=subject]');
        var list = box.querySelector('[data-qkb-list]');
        var heading = box.querySelector('[data-qkb-heading]');
        var original = list.innerHTML;
        var originalHeading = heading.textContent;
        var timer = null;
        var last = '';
        if (!input) return;
        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                var q = input.value.trim();
                if (q === last) return;
                last = q;
                if (q.length < 3) { list.innerHTML = original; heading.textContent = originalHeading; return; }
                fetch(box.dataset.url + '?locale=' + encodeURIComponent(box.dataset.locale) + '&q=' + encodeURIComponent(q), {headers: {'Accept': 'application/json'}})
                    .then(function (r) { return r.ok ? r.json() : []; })
                    .then(function (items) {
                        if (q !== last || !Array.isArray(items) || items.length === 0) return;
                        list.textContent = '';
                        items.forEach(function (item) {
                            var li = document.createElement('li');
                            var a = document.createElement('a');
                            a.href = item.url;
                            a.textContent = item.title;
                            li.appendChild(a);
                            list.appendChild(li);
                        });
                        heading.textContent = box.querySelector('[data-qkb-matches]').textContent;
                    })
                    .catch(function () {});
            }, 350);
        });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
</script>
