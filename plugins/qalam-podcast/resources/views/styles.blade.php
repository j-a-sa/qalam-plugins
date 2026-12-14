@once
<style>
.qpod{--qpod-line:color-mix(in srgb,currentColor 14%,transparent);--qpod-soft:color-mix(in srgb,currentColor 5%,transparent)}
.qpod-head{display:flex;gap:1.25rem;align-items:center;margin-bottom:1.5rem;flex-wrap:wrap}
.qpod-head img{width:132px;height:132px;border-radius:14px;object-fit:cover;flex:none}
.qpod-head h1{margin:0 0 .35rem}
.qpod-head p{margin:0 0 .6rem;opacity:.85}
.qpod-feed{display:inline-flex;gap:.4rem;align-items:center;font-size:.9rem;font-weight:600}
.qpod-list{display:grid;gap:1rem;padding:0;margin:0;list-style:none}
.qpod-card{border:1px solid var(--qpod-line);border-radius:14px;padding:1rem 1.1rem;display:grid;gap:.5rem}
.qpod-card h2,.qpod-card h3{margin:0;font-size:1.15rem}
.qpod-card h2 a,.qpod-card h3 a{text-decoration:none}
.qpod-meta{display:flex;flex-wrap:wrap;gap:.35rem 1rem;font-size:.85rem;opacity:.75}
.qpod-card p{margin:0}
.qpod-player{display:grid;gap:.6rem;border:1px solid var(--qpod-line);border-radius:14px;padding:1rem;background:var(--qpod-soft);margin-block:1rem}
.qpod-player__top{display:flex;gap:.9rem;align-items:center}
.qpod-player__top img{width:64px;height:64px;border-radius:10px;object-fit:cover;flex:none}
.qpod-player__title{margin:0;font-weight:700}
.qpod-player audio{width:100%}
.qpod-notes{margin-top:1.5rem}
.qpod-back{display:inline-block;margin-bottom:1rem}
.qpod-empty{padding:2rem;text-align:center;border:1px dashed var(--qpod-line);border-radius:14px}
</style>
@endonce
