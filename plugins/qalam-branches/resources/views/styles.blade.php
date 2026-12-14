@once
<style>
.qbr{--qbr-line:color-mix(in srgb,currentColor 14%,transparent);--qbr-soft:color-mix(in srgb,currentColor 5%,transparent)}
.qbr-filter{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin:1rem 0 1.5rem}
.qbr-filter select{font:inherit;padding:.45rem .8rem;border:1px solid var(--qbr-line);border-radius:.6rem;background:transparent;color:inherit;min-width:12rem}
.qbr-filter button{font:inherit;padding:.45rem 1rem;border-radius:.6rem;border:1px solid var(--qbr-line);background:var(--qbr-soft);color:inherit;cursor:pointer}
.qbr-grid{display:grid;gap:1rem;grid-template-columns:repeat(auto-fill,minmax(min(100%,18rem),1fr));padding:0;margin:0;list-style:none}
.qbr-card{border:1px solid var(--qbr-line);border-radius:14px;overflow:hidden;display:flex;flex-direction:column}
.qbr-card img{width:100%;aspect-ratio:16/9;object-fit:cover}
.qbr-card__body{padding:1rem;display:grid;gap:.45rem;flex:1}
.qbr-card h2,.qbr-card h3{margin:0;font-size:1.1rem}
.qbr-card h2 a,.qbr-card h3 a{text-decoration:none}
.qbr-place{margin:0;font-size:.9rem;opacity:.75}
.qbr-address{margin:0;font-size:.95rem}
.qbr-badge{display:inline-flex;align-items:center;gap:.35rem;font-size:.85rem;font-weight:600;padding:.15rem .6rem;border-radius:999px;width:fit-content;background:#fee2e2;color:#991b1b}
.qbr-badge::before{content:"";width:.5rem;height:.5rem;border-radius:50%;background:currentColor}
.qbr-badge--open{background:#dcfce7;color:#166534}
.qbr-links{display:flex;flex-wrap:wrap;gap:.4rem .9rem;margin-top:auto;padding-top:.4rem;font-size:.92rem;font-weight:600}
.qbr-hours{width:100%;border-collapse:collapse;margin:.5rem 0 1rem}
.qbr-hours th,.qbr-hours td{text-align:start;padding:.45rem .6rem;border-bottom:1px solid var(--qbr-line)}
.qbr-hours tr.is-today{background:var(--qbr-soft);font-weight:700}
.qbr-detail{display:grid;gap:1.5rem;grid-template-columns:repeat(auto-fit,minmax(min(100%,20rem),1fr));align-items:start}
.qbr-map{width:100%;aspect-ratio:4/3;border:0;border-radius:14px}
.qbr-contact{list-style:none;padding:0;margin:0;display:grid;gap:.5rem}
.qbr-back{display:inline-block;margin-bottom:1rem}
.qbr-empty{padding:2rem;text-align:center;border:1px dashed var(--qbr-line);border-radius:14px}
</style>
@endonce
