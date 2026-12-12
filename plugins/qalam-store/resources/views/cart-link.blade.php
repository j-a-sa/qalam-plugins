<a class="qs-cart-link" href="{{ $url }}" aria-label="{{ $label }}" style="position:relative;display:inline-flex;align-items:center;padding:.35rem;color:inherit;text-decoration:none">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6h15l-1.5 9h-12z"/><path d="M6 6 5 3H2"/><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/></svg>
    <span data-qs-count hidden style="position:absolute;top:-2px;inset-inline-end:-4px;min-width:18px;height:18px;padding:0 4px;border-radius:9px;background:var(--q-accent,#c9a227);color:#111;font-size:11px;font-weight:700;display:grid;place-items:center"></span>
</a>
<script nonce="{{ \App\Core\Security\Csp::nonce() }}">
    (function () {
        function update() {
            var cart = {};
            try { cart = JSON.parse(localStorage.getItem('qalam-store-cart') || '{}') || {}; } catch (e) {}
            var count = 0;
            Object.keys(cart).forEach(function (k) { count += parseInt(cart[k], 10) || 0; });
            document.querySelectorAll('[data-qs-count]').forEach(function (el) { el.textContent = count; el.hidden = count === 0; });
        }
        update();
        window.addEventListener('qalam-store:cart', update);
        window.addEventListener('storage', update);
    })();
</script>
