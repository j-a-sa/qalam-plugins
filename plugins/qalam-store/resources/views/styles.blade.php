<style>
    .qs-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:1.1rem}
    .qs-card{display:flex;flex-direction:column;border:1px solid rgba(0,0,0,.08);border-radius:.9rem;overflow:hidden;color:inherit;text-decoration:none;background:var(--q-surface,#fff);transition:transform .15s,box-shadow .15s}
    .qs-card:hover{transform:translateY(-2px);box-shadow:0 8px 22px rgba(0,0,0,.08)}
    .qs-card__media{aspect-ratio:1/1;background:rgba(0,0,0,.04);display:block}
    .qs-card__media img{width:100%;height:100%;object-fit:cover;display:block}
    .qs-card__body{display:grid;gap:.3rem;padding:.8rem .9rem 1rem}
    .qs-price{font-weight:700;color:var(--q-primary,#0f3d3e)}
    .qs-price s{font-weight:400;opacity:.55;font-size:.88em;margin-inline-start:.35rem}
    .qs-back__arrow{display:inline-block}[dir=rtl] .qs-back__arrow{transform:scaleX(-1)}
    .qs-badge{justify-self:start;font-size:.75rem;padding:.1rem .5rem;border-radius:1rem;background:#fee2e2;color:#991b1b}
    .qs-btn{display:inline-flex;align-items:center;justify-content:center;gap:.4rem;padding:.75rem 1.4rem;border:0;border-radius:.65rem;background:var(--q-primary,#0f3d3e);color:#fff;font:inherit;font-weight:700;cursor:pointer;text-decoration:none}
    .qs-btn[disabled]{opacity:.55;cursor:not-allowed}
    .qs-btn--ghost{background:transparent;color:inherit;border:1px solid rgba(0,0,0,.15)}
    .qs-input{width:100%;box-sizing:border-box;padding:.65rem .8rem;border:1px solid rgba(0,0,0,.18);border-radius:.55rem;font:inherit;background:#fff;color:inherit}
    .qs-note{padding:.8rem 1rem;border-radius:.6rem;background:rgba(0,0,0,.04)}
    .qs-error{background:#fef2f2;color:#991b1b}
</style>
