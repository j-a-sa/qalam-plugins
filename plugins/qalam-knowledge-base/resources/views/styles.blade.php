<style>
    .qkb{max-width:860px}
    .qkb h1{margin:0 0 .5rem;font-size:1.9rem;line-height:1.3}
    .qkb-crumbs{display:flex;flex-wrap:wrap;gap:.35rem;font-size:.85rem;opacity:.75;margin:0 0 .8rem;padding:0;list-style:none}
    .qkb-crumbs li+li::before{content:"/";margin-inline-end:.35rem;opacity:.6}
    .qkb-crumbs a{color:inherit}
    .qkb-intro{font-size:1.05rem;opacity:.85;margin:0 0 1.2rem}
    .qkb-search{display:flex;gap:.5rem;margin:1rem 0 1.6rem}
    .qkb-search input{flex:1;min-width:0;padding:.75rem .9rem;border:1px solid var(--q-border,rgba(0,0,0,.18));border-radius:.6rem;font:inherit;background:var(--q-background,#fff);color:var(--q-text,inherit)}
    .qkb-search button,.qkb-vote button{padding:.7rem 1.2rem;border:0;border-radius:.6rem;background:var(--q-primary,#0f3d3e);color:#fff;font:inherit;font-weight:700;cursor:pointer}
    .qkb input:focus-visible,.qkb textarea:focus-visible,.qkb button:focus-visible,.qkb a:focus-visible{outline:2px solid var(--q-primary,#0f3d3e);outline-offset:2px}
    .qkb-cats{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:.8rem;margin:0 0 1.8rem;padding:0;list-style:none}
    .qkb-cats a{display:block;height:100%;box-sizing:border-box;padding:1rem 1.1rem;border:1px solid var(--q-border,rgba(0,0,0,.12));border-radius:.8rem;color:inherit;text-decoration:none}
    .qkb-cats a:hover{border-color:var(--q-primary,#0f3d3e)}
    .qkb-cats b{display:block;font-size:1.05rem}
    .qkb-cats span{display:block;font-size:.86rem;opacity:.75;margin-top:.25rem}
    .qkb h2{font-size:1.2rem;margin:1.6rem 0 .7rem}
    .qkb-list{margin:0;padding:0;list-style:none;border-top:1px solid var(--q-border,rgba(0,0,0,.1))}
    .qkb-list li{border-bottom:1px solid var(--q-border,rgba(0,0,0,.1))}
    .qkb-list a{display:block;padding:.75rem .2rem;color:inherit;text-decoration:none}
    .qkb-list a:hover b{text-decoration:underline}
    .qkb-list span{display:block;font-size:.88rem;opacity:.75;margin-top:.15rem}
    .qkb-body{line-height:1.85;font-size:1.03rem}
    .qkb-body img{max-width:100%;height:auto}
    .qkb-body table{border-collapse:collapse;max-width:100%;display:block;overflow-x:auto}
    .qkb-body td,.qkb-body th{border:1px solid var(--q-border,rgba(0,0,0,.15));padding:.4rem .6rem}
    .qkb-meta{font-size:.82rem;opacity:.65;margin:.2rem 0 1.2rem}
    .qkb-vote{margin:2rem 0;padding:1.1rem 1.2rem;border:1px solid var(--q-border,rgba(0,0,0,.12));border-radius:.8rem}
    .qkb-vote form{display:grid;gap:.7rem}
    .qkb-vote p{margin:0;font-weight:700}
    .qkb-vote .qkb-buttons{display:flex;flex-wrap:wrap;gap:.5rem}
    .qkb-vote button.qkb-no{background:transparent;color:var(--q-primary,#0f3d3e);border:1px solid currentColor}
    .qkb-vote label{display:grid;gap:.3rem;font-size:.9rem}
    .qkb-vote textarea{width:100%;box-sizing:border-box;min-height:80px;padding:.6rem .75rem;border:1px solid var(--q-border,rgba(0,0,0,.18));border-radius:.55rem;font:inherit;background:var(--q-background,#fff);color:var(--q-text,inherit)}
    .qkb-hp{position:absolute!important;width:1px!important;height:1px!important;overflow:hidden!important;clip-path:inset(50%)!important;white-space:nowrap}
    .qkb-help{margin-top:1.6rem;padding:1rem 1.2rem;border-radius:.8rem;background:var(--q-surface,rgba(0,0,0,.04))}
    .qkb-help a{font-weight:700}
    .qkb-empty{opacity:.75}
    @media (max-width:520px){.qkb h1{font-size:1.5rem}.qkb-search{flex-direction:column}.qkb-search button{width:100%}}
</style>
