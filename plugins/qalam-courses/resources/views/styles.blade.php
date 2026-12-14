<style>
    .qc [hidden]{display:none!important}
    .qc a{color:inherit}
    .qc-btn{display:inline-block;padding:.7rem 1.4rem;border:0;border-radius:.6rem;background:var(--q-primary,#0f3d3e);color:#fff!important;font:inherit;font-weight:700;text-decoration:none;cursor:pointer}
    .qc-btn:focus-visible,.qc a:focus-visible,.qc input:focus-visible{outline:2px solid var(--q-primary,#0f3d3e);outline-offset:2px}
    .qc-btn--quiet{background:transparent;color:var(--q-primary,#0f3d3e)!important;border:1px solid currentColor}
    .qc-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:1rem;margin-top:1.2rem}
    .qc-card{display:flex;flex-direction:column;border:1px solid var(--q-border,rgba(0,0,0,.12));border-radius:.9rem;overflow:hidden;text-decoration:none;background:var(--q-surface,transparent)}
    .qc-card img{width:100%;aspect-ratio:16/9;object-fit:cover;display:block}
    .qc-card div{padding:1rem;display:grid;gap:.4rem}
    .qc-card h2{margin:0;font-size:1.1rem}
    .qc-card p{margin:0;opacity:.85;font-size:.93rem}
    .qc-meta{display:flex;gap:.4rem;flex-wrap:wrap;font-size:.82rem}
    .qc-tag{padding:.15rem .55rem;border-radius:1rem;background:rgba(127,127,127,.14)}
    .qc-note{padding:.8rem 1rem;border-radius:.6rem;margin:1rem 0}
    .qc-ok{background:#ecfdf3;color:#166534}
    .qc-warn{background:#fffbeb;color:#92400e}
    .qc-bar{height:.6rem;border-radius:1rem;background:rgba(127,127,127,.18);overflow:hidden;margin:.4rem 0}
    .qc-bar span{display:block;height:100%;background:var(--q-primary,#0f3d3e)}
    .qc-outline{list-style:none;margin:1rem 0;padding:0;border:1px solid var(--q-border,rgba(0,0,0,.12));border-radius:.8rem;overflow:hidden}
    .qc-outline li{display:flex;align-items:center;gap:.6rem;padding:.75rem 1rem;border-top:1px solid var(--q-border,rgba(0,0,0,.08))}
    .qc-outline li:first-child{border-top:0}
    .qc-outline li.qc-current{background:rgba(127,127,127,.1);font-weight:700}
    .qc-outline .qc-mark{width:1.4rem;text-align:center;flex:none}
    .qc-outline .qc-min{margin-inline-start:auto;font-size:.82rem;opacity:.7;white-space:nowrap}
    .qc-layout{display:grid;grid-template-columns:minmax(0,1fr) 280px;gap:1.5rem;align-items:start}
    .qc-layout aside .qc-outline{margin-top:0}
    .qc-video{position:relative;aspect-ratio:16/9;border-radius:.8rem;overflow:hidden;background:#000;margin:1rem 0}
    .qc-video iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
    .qc-body{line-height:1.9}
    .qc-quiz{display:grid;gap:1rem;padding:1.2rem;border:1px solid var(--q-border,rgba(0,0,0,.12));border-radius:.9rem;margin:1.5rem 0}
    .qc-quiz fieldset{border:0;margin:0;padding:0;display:grid;gap:.4rem}
    .qc-quiz legend{font-weight:700;margin-bottom:.4rem}
    .qc-quiz label{display:flex;gap:.5rem;align-items:flex-start;cursor:pointer}
    .qc-nav{display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin-top:1.5rem}
    .qc-cert{max-width:820px;margin:0 auto;padding:3rem 2rem;border:6px double var(--q-primary,#0f3d3e);border-radius:1rem;text-align:center;background:#fff;color:#111}
    .qc-cert h1{margin:.4rem 0 1rem;font-size:2rem}
    .qc-cert .qc-name{font-size:1.8rem;font-weight:700;margin:.6rem 0}
    .qc-cert .qc-course{font-size:1.3rem;margin:.4rem 0 1.4rem}
    .qc-cert small{display:block;margin-top:1.5rem;opacity:.7}
    @media (max-width:860px){.qc-layout{grid-template-columns:1fr}}
    @media print{body *{visibility:hidden}.qc-cert,.qc-cert *{visibility:visible}.qc-cert{position:absolute;inset:0;margin:auto;border-width:6px}.qc-print{display:none}}
</style>
