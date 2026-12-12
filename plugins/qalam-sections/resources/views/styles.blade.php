<style id="qalam-sections-css">
.qs{--qs-accent:var(--q-primary,var(--color-primary,var(--accent,#0f3d3e)));--qs-accent-2:var(--q-accent,var(--qs-accent));--qs-surface:var(--q-surface,rgba(127,127,127,.07));--qs-border:var(--q-border,rgba(127,127,127,.25));--qs-gap:clamp(1rem,3vw,2rem);position:relative;margin-block:clamp(1.5rem,5vw,3.5rem);padding:clamp(1.5rem,5vw,3.5rem) clamp(1rem,4vw,2.5rem);border-radius:1.25rem;background:var(--qs-bg,transparent);color:inherit}
.qs:not(.qs-filled){padding-inline:0}
.qs-full{border-radius:0;width:100vw;max-width:100vw;margin-inline:calc(50% - 50vw);padding-inline:max(1rem,calc(50vw - 36rem))}
.qs-filled:not(.qs-light){color:var(--q-text,inherit)}
html[data-mode=dark] .qs-filled:not(.qs-light),html[data-mode=dark] .qs-filled:not(.qs-light) :is(h1,h2,h3,h4,p,.qs-eyebrow){color:#1b1d1f}
.qs-light{color:#fff}.qs-light a:not(.qs-btn){color:#fff}
.qs-light h1,.qs-light h2,.qs-light h3,.qs-hero-cover h1,.qs-hero-cover h2{color:#fff}
.qs.qs-light p,.qs.qs-light .qs-eyebrow,.qs.qs-light .qs-stat span,.qs.qs-light figcaption,.qs.qs-hero-cover p,.qs.qs-hero-cover .qs-eyebrow{color:rgba(255,255,255,.85);opacity:1}
.qs *{box-sizing:border-box}
.qs h1,.qs h2,.qs h3{font-family:var(--q-font-heading,inherit)}
.qs h2{font-size:clamp(1.5rem,3.2vw,2.25rem);line-height:1.25;margin:0 0 .75rem}
.qs h3{font-size:1.15rem;margin:0 0 .4rem}
.qs p{margin:0 0 1rem;line-height:1.8;opacity:.9}
.qs img{max-width:100%;height:auto;display:block}
.qs-head{text-align:center;max-width:44rem;margin:0 auto calc(var(--qs-gap)*1.25)}
.qs-eyebrow{display:inline-block;font-size:.85rem;font-weight:700;letter-spacing:.02em;color:var(--qs-accent);margin-bottom:.6rem}
.qs-actions{display:flex;flex-wrap:wrap;gap:.75rem;margin-top:1.25rem}
.qs-btn{display:inline-flex;align-items:center;justify-content:center;padding:.8rem 1.6rem;border-radius:.75rem;font-weight:700;text-decoration:none;background:var(--qs-accent);color:#fff;border:2px solid var(--qs-accent);transition:transform .15s,opacity .15s}
.qs-btn:hover{transform:translateY(-1px);opacity:.92}
.qs-btn-ghost{background:transparent;color:var(--qs-accent)}
.qs-light .qs-btn{background:#fff;color:#111;border-color:#fff}.qs-light .qs-btn-ghost{background:transparent;color:#fff}
.qs-hero{text-align:center}
.qs-hero h1{font-size:clamp(2rem,5vw,3.5rem);line-height:1.15;margin:0 0 1rem}
.qs-hero .qs-lead{font-size:clamp(1.05rem,1.8vw,1.25rem);max-width:42rem;margin-inline:auto}
.qs-hero .qs-actions{justify-content:center}
.qs-hero-media{margin-top:var(--qs-gap);border-radius:1rem;overflow:hidden}
.qs-hero-split{text-align:start;display:grid;gap:var(--qs-gap);align-items:center;grid-template-columns:1fr}
.qs-hero-split .qs-lead{margin-inline:0}.qs-hero-split .qs-actions{justify-content:flex-start}.qs-hero-split .qs-hero-media{margin-top:0}
.qs-hero-cover{min-height:min(80vh,40rem);display:grid;place-items:center;background-size:cover;background-position:center;color:#fff;overflow:hidden}
.qs-hero-cover::before{content:"";position:absolute;inset:0;background:linear-gradient(180deg,rgba(0,0,0,.35),rgba(0,0,0,.6))}
.qs-hero-cover>*{position:relative}.qs-hero-cover .qs-btn{background:#fff;color:#111;border-color:#fff}.qs-hero-cover .qs-btn-ghost{background:transparent;color:#fff}
.qs-grid{display:grid;gap:var(--qs-gap);grid-template-columns:1fr}
.qs-card{position:relative;padding:1.5rem;border-radius:1rem;background:var(--qs-surface);border:1px solid transparent;transition:transform .15s,box-shadow .15s,border-color .15s}
.qs-light .qs-card{background:rgba(255,255,255,.08);color:#fff}
.qs-card-link{color:inherit;text-decoration:none}
.qs-card-link::after{content:"";position:absolute;inset:0;border-radius:inherit}
.qs-card-link:focus{outline:none}
.qs-card-linked:hover{transform:translateY(-2px);border-color:var(--qs-border);box-shadow:0 10px 28px rgba(0,0,0,.08)}
.qs-card-linked:hover .qs-card-link{color:var(--qs-accent)}.qs-light .qs-card-linked:hover .qs-card-link{color:#fff}
.qs-card-linked:focus-within{outline:3px solid var(--qs-accent);outline-offset:3px}
.qs-light .qs-card-linked:focus-within{outline-color:#fff}
@media (prefers-reduced-motion:reduce){.qs-card,.qs-btn{transition:none}.qs-card-linked:hover,.qs-btn:hover{transform:none}}
.qs-icon{font-size:1.75rem;line-height:1;margin-bottom:.75rem;display:inline-grid;place-items:center;width:3rem;height:3rem;border-radius:.85rem;background:color-mix(in srgb,var(--qs-accent-2) 16%,transparent)}
.qs-stats .qs-grid{text-align:center}
.qs-stat b{display:block;font-size:clamp(2rem,4vw,2.75rem);line-height:1.1;color:var(--qs-accent);font-variant-numeric:tabular-nums}
.qs-light .qs-stat b{color:inherit}
.qs-stat span{opacity:.8}
.qs-steps ol{list-style:none;margin:0;padding:0;counter-reset:qs;display:grid;gap:var(--qs-gap);grid-template-columns:1fr}
.qs-steps li{counter-increment:qs;padding-top:3.25rem;position:relative}
.qs-steps li::before{content:counter(qs);position:absolute;top:0;inset-inline-start:0;width:2.5rem;height:2.5rem;border-radius:50%;display:grid;place-items:center;font-weight:800;background:var(--qs-accent);color:#fff}
.qs-split{display:grid;gap:var(--qs-gap);align-items:center;grid-template-columns:1fr}
.qs-split-media{border-radius:1rem;overflow:hidden}
.qs-split ul{margin:0 0 1rem;padding:0;list-style:none}
.qs-split li{padding-inline-start:1.75rem;position:relative;margin-bottom:.5rem}
.qs-split li::before{content:"✓";position:absolute;inset-inline-start:0;font-weight:800;color:var(--qs-accent)}
.qs-pricing .qs-grid{align-items:stretch}
.qs-plan{display:flex;flex-direction:column;padding:1.75rem;border-radius:1rem;border:1px solid var(--qs-border);background:var(--qs-plan-bg,transparent)}
.qs-light .qs-plan{border-color:rgba(255,255,255,.3)}
.qs-plan-featured{border:2px solid var(--qs-accent);box-shadow:0 12px 32px rgba(0,0,0,.08)}
.qs-plan-badge{align-self:flex-start;font-size:.75rem;font-weight:700;padding:.2rem .6rem;border-radius:999px;background:var(--qs-accent);color:#fff;margin-bottom:.75rem}
.qs-plan .qs-price{font-size:2.25rem;font-weight:800;line-height:1.1;margin:.5rem 0 1rem}.qs-plan .qs-price small{font-size:.9rem;font-weight:500;opacity:.7}
.qs-plan ul{list-style:none;margin:0 0 1.5rem;padding:0;flex:1}.qs-plan li{padding-block:.4rem;border-bottom:1px dashed var(--qs-border)}
.qs-plan .qs-btn{width:100%}
.qs-cta{text-align:center}.qs-cta .qs-actions{justify-content:center}
.qs-logos ul{list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:clamp(1.5rem,4vw,3rem);align-items:center;justify-content:center}
.qs-logos img{max-height:3rem;width:auto}
.qs-gray img{filter:grayscale(1);opacity:.7;transition:filter .2s,opacity .2s}.qs-gray img:hover{filter:none;opacity:1}
.qs-video-frame{position:relative;aspect-ratio:16/9;border-radius:1rem;overflow:hidden;background:#000}
.qs-video-frame iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
.qs-video figcaption{text-align:center;margin-top:.75rem;opacity:.8}
.qs-spacer{padding:0;margin:0}.qs-spacer-sm{height:1.5rem}.qs-spacer-md{height:3.5rem}.qs-spacer-lg{height:6rem}
.qs-spacer hr{position:relative;top:50%;margin:0;border:0;border-top:1px solid var(--qs-border)}
.qs.qs-top-none{margin-block-start:0}.qs.qs-top-none:not(.qs-filled){padding-block-start:0}
.qs.qs-bottom-none{margin-block-end:0}.qs.qs-bottom-none:not(.qs-filled){padding-block-end:0}
.qs.qs-top-sm{margin-block-start:clamp(.75rem,2.5vw,1.5rem);padding-block-start:clamp(.75rem,2.5vw,1.5rem)}
.qs.qs-bottom-sm{margin-block-end:clamp(.75rem,2.5vw,1.5rem);padding-block-end:clamp(.75rem,2.5vw,1.5rem)}
.qs.qs-top-lg{margin-block-start:clamp(2.5rem,8vw,6rem);padding-block-start:clamp(2rem,7vw,5rem)}
.qs.qs-bottom-lg{margin-block-end:clamp(2.5rem,8vw,6rem);padding-block-end:clamp(2rem,7vw,5rem)}
.qs-buttons .qs-actions{margin-top:0}.qs-buttons.qs-align-center .qs-actions{justify-content:center}.qs-buttons.qs-align-end .qs-actions{justify-content:flex-end}
.qs-tablist{display:flex;flex-wrap:wrap;gap:.25rem;border-block-end:1px solid var(--qs-border);margin-block-end:1.25rem}
.qs-tablist[hidden],.qs-tabpanel[hidden],.qs-countdown-done[hidden]{display:none}
.qs-tab{appearance:none;background:none;border:0;border-block-end:3px solid transparent;margin-block-end:-1px;padding:.7rem 1.1rem;font:inherit;font-weight:700;color:inherit;opacity:.75;cursor:pointer;text-align:start}
.qs-tab:hover{opacity:1}
.qs-tab[aria-selected=true]{opacity:1;color:var(--qs-accent);border-block-end-color:var(--qs-accent)}
.qs-light .qs-tab[aria-selected=true]{color:#fff;border-block-end-color:#fff}
.qs-tab:focus-visible,.qs-tabpanel:focus-visible{outline:3px solid var(--qs-accent-2);outline-offset:2px;border-radius:.4rem}
.qs-tabpanel+.qs-tabpanel{margin-block-start:1.75rem}
.qs-tabs-on .qs-tabpanel+.qs-tabpanel{margin-block-start:0}
.qs-tabs-on .qs-tab-title{display:none}
.qs-countdown{text-align:center}
.qs-countdown-units{display:flex;flex-wrap:wrap;justify-content:center;gap:clamp(.5rem,2vw,1rem)}
.qs-countdown-unit{min-inline-size:5.5rem;padding:1rem .75rem;border-radius:1rem;background:var(--qs-surface);border:1px solid var(--qs-border)}
.qs-light .qs-countdown-unit{background:rgba(255,255,255,.08);border-color:rgba(255,255,255,.22)}
.qs-countdown-unit b{display:block;font-size:clamp(1.75rem,4vw,2.75rem);line-height:1.1;font-variant-numeric:tabular-nums;color:var(--qs-accent)}
.qs-light .qs-countdown-unit b{color:inherit}
.qs-countdown-unit span{font-size:.9rem;opacity:.8}
.qs .qs-countdown-done{font-size:1.15rem;font-weight:700;margin-block:1rem 0}
.qs-countdown .qs-actions{justify-content:center}
.qs .qs-ilist{list-style:none;margin:0;padding:0;display:grid;gap:1.25rem var(--qs-gap);grid-template-columns:minmax(0,1fr)}
.qs .qs-ilist>li{display:flex;gap:.9rem;align-items:flex-start;margin:0;padding:0}
.qs .qs-ilist>li::before,.qs .qs-ilist>li::marker{content:none}
.qs-ilist-icon{flex:none;display:inline-grid;place-items:center;inline-size:2.5rem;block-size:2.5rem;border-radius:.75rem;color:var(--qs-accent);background:color-mix(in srgb,var(--qs-accent-2) 14%,transparent)}
.qs-light .qs-ilist-icon{color:#fff;background:rgba(255,255,255,.14)}
.qs-svg{inline-size:1.35rem;block-size:1.35rem}
.qs .qs-ilist h3{font-size:1.05rem;line-height:1.5;margin:0 0 .25rem}
.qs .qs-ilist h3 a{color:inherit;text-decoration:none}.qs .qs-ilist h3 a:hover{color:var(--qs-accent)}.qs.qs-light .qs-ilist h3 a:hover{color:#fff;text-decoration:underline}
.qs .qs-ilist p{margin:0;font-size:.95rem;line-height:1.7}
.qs-map-figure{margin:0}
.qs-map-frame{border-radius:1rem;overflow:hidden;background:var(--qs-surface);border:1px solid var(--qs-border);max-block-size:75vh}
.qs-map-frame iframe{display:block;inline-size:100%;block-size:100%;border:0}
.qs-map-sm{block-size:16rem}.qs-map-md{block-size:24rem}.qs-map-lg{block-size:34rem}
.qs-map figcaption{display:flex;flex-wrap:wrap;justify-content:space-between;gap:.5rem 1rem;margin-block-start:.75rem;font-size:.95rem}
.qs-map figcaption a{color:var(--qs-accent);font-weight:700}.qs-light .qs-map figcaption a{color:#fff}
@media (min-width:720px){.qs .qs-ilist-2,.qs .qs-ilist-3{grid-template-columns:repeat(2,minmax(0,1fr))}.qs-tabs-vertical.qs-tabs-on .qs-tabs-body{display:grid;grid-template-columns:minmax(10rem,16rem) minmax(0,1fr);gap:var(--qs-gap);align-items:start}.qs-tabs-vertical .qs-tablist{flex-direction:column;flex-wrap:nowrap;border-block-end:0;border-inline-end:1px solid var(--qs-border);margin:0}.qs-tabs-vertical .qs-tab{border-block-end:0;margin-block-end:0;border-inline-end:3px solid transparent;margin-inline-end:-1px}.qs-tabs-vertical .qs-tab[aria-selected=true]{border-inline-end-color:var(--qs-accent)}.qs-light.qs-tabs-vertical .qs-tab[aria-selected=true]{border-inline-end-color:#fff}}
@media (min-width:1000px){.qs .qs-ilist-3{grid-template-columns:repeat(3,minmax(0,1fr))}}
{!! \QalamSections\DisplayRules\Rules::HIDE_CSS !!}
.qs-sr{position:absolute;inline-size:1px;block-size:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.qs .qs-icards{list-style:none;margin:0;padding:0;display:grid;gap:var(--qs-gap);grid-template-columns:minmax(0,1fr)}
.qs .qs-icards>li{display:flex;margin:0;padding:0;min-inline-size:0}
.qs .qs-icards>li::before,.qs .qs-icards>li::marker{content:none}
.qs-icard{position:relative;display:flex;flex-direction:column;inline-size:100%;border-radius:1rem;overflow:hidden;background:var(--qs-surface);border:1px solid var(--qs-border);color:var(--q-text,inherit);transition:transform .2s,box-shadow .2s,border-color .2s}
.qs-light .qs-icard{background:rgba(255,255,255,.08);border-color:rgba(255,255,255,.22);color:#fff}
.qs-icard-media{position:relative;aspect-ratio:4/3;overflow:hidden;background:color-mix(in srgb,var(--qs-accent) 12%,transparent)}
.qs .qs-icard-media img{inline-size:100%;block-size:100%;max-inline-size:none;object-fit:cover;object-position:center;transition:transform .4s}
.qs-icard-num{display:inline-grid;place-items:center;min-inline-size:2.5rem;block-size:2.5rem;padding-inline:.55rem;border-radius:999px;font-weight:800;font-size:.95rem;line-height:1;font-variant-numeric:tabular-nums;background:var(--qs-accent-2);color:#fff;box-shadow:0 4px 12px rgba(0,0,0,.18)}
.qs-icard-media .qs-icard-num{position:absolute;inset-block-start:.75rem;inset-inline-start:.75rem;z-index:1}
.qs-icard-body{display:flex;flex-direction:column;align-items:flex-start;flex:1;padding:1.25rem 1.25rem 1.5rem}
.qs-icard-body>.qs-icard-num{margin-block-end:.85rem}
.qs .qs-icard h3{font-size:1.15rem;line-height:1.4;margin:0 0 .5rem;color:inherit}
.qs .qs-icard p{margin:0 0 1rem;font-size:.95rem;line-height:1.75}
.qs .qs-icard .qs-btn{margin-block-start:auto;padding:.6rem 1.25rem}
.qs .qs-icard a,.qs .qs-icard a:hover,.qs .qs-icard a:focus,.qs .qs-icard a:active{text-decoration:none}
.qs .qs-icard-link{color:inherit}
.qs-icard-link::after{content:"";position:absolute;inset:0;z-index:2;border-radius:inherit}
.qs-icard-linked:hover{transform:translateY(-3px);border-color:var(--qs-accent);box-shadow:0 14px 32px rgba(0,0,0,.1)}
.qs-icard-linked:hover .qs-icard-media img{transform:scale(1.04)}
.qs .qs-icard-linked:hover .qs-icard-link{color:var(--qs-accent)}.qs.qs-light .qs-icard-linked:hover .qs-icard-link{color:#fff}
.qs-icard-link:focus{outline:none}
.qs-icard-linked:focus-within{outline:3px solid var(--qs-accent);outline-offset:3px}
.qs-light .qs-icard-linked:focus-within{outline-color:#fff}
.qs .qs-btn:focus-visible{outline:3px solid var(--qs-accent-2);outline-offset:3px}
.qs-icards-hint{padding:1rem 1.25rem;border:1px dashed var(--qs-border);border-radius:.75rem;text-align:center}
@media (prefers-reduced-motion:reduce){.qs-icard,.qs .qs-icard-media img{transition:none}.qs-icard-linked:hover,.qs-icard-linked:hover .qs-icard-media img{transform:none}}
@media (min-width:600px){.qs .qs-icards{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media (min-width:1024px){.qs .qs-icards-3{grid-template-columns:repeat(3,minmax(0,1fr))}.qs .qs-icards-4{grid-template-columns:repeat(4,minmax(0,1fr))}}
@media (min-width:720px){
.qs-hero-split{grid-template-columns:1.1fr 1fr}
.qs-cols-2{grid-template-columns:repeat(2,1fr)}.qs-cols-3{grid-template-columns:repeat(3,1fr)}.qs-cols-4{grid-template-columns:repeat(2,1fr)}
.qs-steps ol{grid-template-columns:repeat(auto-fit,minmax(12rem,1fr))}
.qs-split{grid-template-columns:1fr 1fr}.qs-split-end .qs-split-media{order:2}
}
@media (min-width:1000px){.qs-cols-4{grid-template-columns:repeat(4,1fr)}}
.qs.qs-hs-sm h1{font-size:clamp(1.6rem,3.5vw,2.4rem)}.qs.qs-hs-sm h2{font-size:clamp(1.25rem,2.4vw,1.6rem)}.qs.qs-hs-sm h3{font-size:1rem}
.qs.qs-hs-lg h1{font-size:clamp(2.4rem,6vw,4.25rem)}.qs.qs-hs-lg h2{font-size:clamp(1.85rem,4vw,2.85rem)}.qs.qs-hs-lg h3{font-size:1.3rem}
.qs.qs-hs-xl h1{font-size:clamp(2.8rem,7.5vw,5.5rem)}.qs.qs-hs-xl h2{font-size:clamp(2.2rem,5vw,3.6rem)}.qs.qs-hs-xl h3{font-size:1.5rem}
.qs.qs-ts-sm{font-size:.9em}.qs.qs-ts-lg{font-size:1.12em}
.qs.qs-ta-start,.qs.qs-ta-start :is(.qs-head,.qs-grid,.qs-card){text-align:start}.qs.qs-ta-start :is(.qs-head,.qs-lead){margin-inline:0 auto}.qs.qs-ta-start :is(.qs-actions,.qs-countdown-units){justify-content:flex-start}
.qs.qs-ta-center,.qs.qs-ta-center :is(.qs-head,.qs-grid,.qs-card){text-align:center}.qs.qs-ta-center :is(.qs-head,.qs-lead){margin-inline:auto}.qs.qs-ta-center :is(.qs-actions,.qs-countdown-units){justify-content:center}
.qs.qs-ta-end,.qs.qs-ta-end :is(.qs-head,.qs-grid,.qs-card){text-align:end}.qs.qs-ta-end :is(.qs-head,.qs-lead){margin-inline:auto 0}.qs.qs-ta-end :is(.qs-actions,.qs-countdown-units){justify-content:flex-end}
.qs.qs-hf-arabic :is(h1,h2,h3){font-family:"IBM Plex Sans Arabic","Noto Kufi Arabic","Noto Sans Arabic",Tahoma,sans-serif}
.qs.qs-hf-serif :is(h1,h2,h3){font-family:Georgia,"Times New Roman","Noto Naskh Arabic",serif}
.qs.qs-hf-sans :is(h1,h2,h3){font-family:system-ui,-apple-system,"Segoe UI",Tahoma,Arial,sans-serif}
:root .qs.qs-tc.qs-tc,:root .qs.qs-tc.qs-tc :is(h1,h2,h3,h4,p,li,figcaption,.qs-stat span){color:var(--qs-text)}
.qs.qs-grad{background-image:linear-gradient(var(--qs-gdir,180deg),var(--qs-bg,transparent),var(--qs-bg2))}
.qs-grad-end{--qs-gdir:90deg}.qs-grad-diagonal{--qs-gdir:135deg}
[dir=rtl] .qs-grad-end,.qs-grad-end[dir=rtl]{--qs-gdir:270deg}[dir=rtl] .qs-grad-diagonal,.qs-grad-diagonal[dir=rtl]{--qs-gdir:225deg}
[dir=ltr] .qs-grad-end{--qs-gdir:90deg}[dir=ltr] .qs-grad-diagonal{--qs-gdir:135deg}
.qs-grad-end:dir(ltr){--qs-gdir:90deg}.qs-grad-diagonal:dir(ltr){--qs-gdir:135deg}
.qs-grad-end:dir(rtl){--qs-gdir:270deg}.qs-grad-diagonal:dir(rtl){--qs-gdir:225deg}
.qs.qs-img{background-image:var(--qs-img);background-size:cover;background-position:center}
.qs-ov::after{content:"";position:absolute;inset:0;border-radius:inherit;background:var(--qs-ov);opacity:var(--qs-ovo,.5);pointer-events:none}
.qs-ov>*{position:relative;z-index:1}
.qs.qs-w-narrow>*{max-inline-size:42rem;margin-inline:auto}
.qs-full.qs-w-wide{padding-inline:max(1rem,calc(50vw - 42rem))}.qs-full.qs-w-full{padding-inline:clamp(1rem,4vw,2.5rem)}
.qs.qs-boxed:not(.qs-filled){padding-inline:clamp(1rem,4vw,2.5rem)}
.qs.qs-pad-none{padding-block:0}.qs.qs-pad-none:not(.qs-full){padding-inline:0}
.qs.qs-pad-sm{padding-block:1rem}.qs.qs-pad-sm:not(.qs-full){padding-inline:1rem}
.qs.qs-pad-md{padding-block:clamp(1.5rem,4vw,2.5rem)}.qs.qs-pad-md:not(.qs-full){padding-inline:clamp(1.25rem,4vw,2.5rem)}
.qs.qs-pad-lg{padding-block:clamp(2rem,6vw,4rem)}.qs.qs-pad-lg:not(.qs-full){padding-inline:clamp(1.5rem,5vw,3.5rem)}
.qs.qs-pad-xl{padding-block:clamp(3rem,9vw,6rem)}.qs.qs-pad-xl:not(.qs-full){padding-inline:clamp(1.75rem,6vw,4.5rem)}
.qs.qs-r-none{border-radius:0}.qs.qs-r-sm{border-radius:.5rem}.qs.qs-r-lg{border-radius:2rem}
.qs.qs-b-thin{border:1px solid var(--qs-border)}.qs.qs-b-accent{border:2px solid var(--qs-accent)}
.qs.qs-sh-sm{box-shadow:0 2px 8px rgba(0,0,0,.08)}.qs.qs-sh-md{box-shadow:0 10px 30px rgba(0,0,0,.12)}.qs.qs-sh-lg{box-shadow:0 24px 60px rgba(0,0,0,.18)}
.qs-anim{transition:opacity .7s ease,transform .7s ease}
.qs-d-150{transition-delay:.15s}.qs-d-300{transition-delay:.3s}.qs-d-500{transition-delay:.5s}.qs-d-800{transition-delay:.8s}
.qs-anim-on .qs-anim:not(.qs-in){opacity:0}
.qs-anim-on .qs-anim-up:not(.qs-in){transform:translateY(2rem)}
.qs-anim-on .qs-anim-start:not(.qs-in){transform:translateX(-2.5rem)}.qs-anim-on .qs-anim-start.qs-anim-rtl:not(.qs-in){transform:translateX(2.5rem)}
.qs-anim-on .qs-anim-zoom:not(.qs-in){transform:scale(.94)}
@media (prefers-reduced-motion:reduce){.qs-anim{transition:none}.qs-anim-on .qs-anim:not(.qs-in){opacity:1;transform:none}}
.qs.qs-site-menu{margin-block:0;padding-block:.75rem}
.qs-site-header>.qs:first-child,.qs-site-footer>.qs:first-child{margin-block-start:0}.qs-site-header>.qs:last-child,.qs-site-footer>.qs:last-child{margin-block-end:0}
.qs-menu-bar{display:flex;flex-wrap:wrap;align-items:center;gap:.75rem 1.5rem}
.qs-menu-brand{display:inline-flex;align-items:center;gap:.5rem;font-weight:800;font-size:1.2rem;color:inherit;text-decoration:none}
.qs .qs-menu-brand img{max-block-size:2.75rem;inline-size:auto}
.qs .qs-menu-list,.qs .qs-menu-sub{list-style:none;margin:0;padding:0}
.qs .qs-menu-list{display:flex;flex-wrap:wrap;align-items:center;gap:.25rem 1.25rem;flex:1}
.qs-menu-start .qs-menu-list{justify-content:flex-start}.qs-menu-center .qs-menu-list{justify-content:center}.qs-menu-end .qs-menu-list{justify-content:flex-end}
.qs .qs-menu-list li{position:relative;margin:0;padding:0}
.qs .qs-menu-list li::before,.qs .qs-menu-list li::marker{content:none}
.qs .qs-menu-list a{display:block;padding:.5rem .25rem;color:inherit;text-decoration:none;font-weight:600}
.qs .qs-menu-list a:hover,.qs .qs-menu-list a[aria-current=page]{color:var(--qs-accent)}
.qs.qs-light .qs-menu-list>li>a:hover,.qs.qs-light .qs-menu-list>li>a[aria-current=page]{color:#fff;text-decoration:underline}
.qs .qs-menu-list a:focus-visible,.qs-menu-toggle:focus-visible{outline:3px solid var(--qs-accent-2);outline-offset:2px;border-radius:.4rem}
.qs .qs-menu-sub{position:absolute;inset-block-start:100%;inset-inline-start:0;z-index:30;min-inline-size:12rem;padding:.5rem;border-radius:.75rem;background:var(--q-background,#fff);color:var(--q-text,#1b1d1f);box-shadow:0 12px 32px rgba(0,0,0,.14);display:none}
.qs .qs-menu-sub a{padding:.45rem .75rem}
.qs-menu-parent:hover>.qs-menu-sub,.qs-menu-parent:focus-within>.qs-menu-sub{display:block}
.qs-menu-toggle{display:none;place-items:center;inline-size:2.75rem;block-size:2.75rem;margin-inline-start:auto;padding:0;border:1px solid var(--qs-border);border-radius:.6rem;background:none;color:inherit;cursor:pointer}
.qs-menu-toggle[hidden]{display:none}
.qs-menu-bars,.qs-menu-bars::before,.qs-menu-bars::after{display:block;inline-size:1.25rem;block-size:2px;border-radius:2px;background:currentColor;position:relative}
.qs-menu-bars::before,.qs-menu-bars::after{content:"";position:absolute;inset-inline-start:0}.qs-menu-bars::before{inset-block-start:-6px}.qs-menu-bars::after{inset-block-start:6px}
@media (max-width:767px){.qs-menu-js .qs-menu-toggle:not([hidden]){display:inline-grid}.qs-menu-js .qs-menu-list{display:none;flex-basis:100%;flex-direction:column;align-items:stretch}.qs-menu-js.qs-menu-open .qs-menu-list{display:flex}.qs .qs-menu-sub{position:static;display:block;min-inline-size:0;padding:0;padding-inline-start:1rem;background:none;color:inherit;box-shadow:none}}
.qs h4{font-family:var(--q-font-heading,inherit);font-size:1.05rem;margin:0 0 .4rem}
.qs-acc{display:grid;gap:.75rem;max-inline-size:52rem;margin-inline:auto}
.qs-acc-item{border:1px solid var(--qs-border);border-radius:.9rem;background:var(--qs-surface);overflow:hidden}
.qs-light .qs-acc-item{background:rgba(255,255,255,.08);border-color:rgba(255,255,255,.22)}
.qs-acc-item>summary{display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:1rem 1.25rem;font-weight:700;line-height:1.5;cursor:pointer;list-style:none}
.qs-acc-item>summary::-webkit-details-marker{display:none}
.qs-acc-item>summary::after{content:"";flex:none;inline-size:.6rem;block-size:.6rem;border-inline-end:2px solid currentColor;border-block-end:2px solid currentColor;transform:rotate(45deg);transition:transform .2s;margin-block-start:-.3rem}
.qs-acc-item[open]>summary::after{transform:rotate(-135deg);margin-block-start:.3rem}
.qs-acc-item[open]>summary{color:var(--qs-accent)}.qs-light .qs-acc-item[open]>summary{color:#fff}
.qs-acc-item>summary:focus-visible{outline:3px solid var(--qs-accent-2);outline-offset:-3px;border-radius:.9rem}
.qs-acc-body{padding:0 1.25rem 1.1rem}
.qs .qs-acc-body p:last-child{margin-block-end:0}
.qs .qs-team,.qs .qs-tst,.qs .qs-links,.qs .qs-pl-items,.qs .qs-tl{list-style:none;margin:0;padding:0}
.qs .qs-team>li,.qs .qs-tst>li,.qs .qs-links>li,.qs .qs-pl-items>li{margin:0;padding:0}
.qs .qs-team>li::before,.qs .qs-tst>li::before,.qs .qs-links>li::before,.qs .qs-pl-items>li::before,.qs .qs-team>li::marker,.qs .qs-tst>li::marker,.qs .qs-links>li::marker,.qs .qs-pl-items>li::marker,.qs .qs-tl>li::marker{content:none}
.qs .qs-team,.qs .qs-tst{display:grid;gap:var(--qs-gap);grid-template-columns:minmax(0,1fr)}
.qs .qs-team>li,.qs .qs-tst>li{display:flex;min-inline-size:0}
.qs-member{inline-size:100%;padding:1.5rem;border-radius:1rem;background:var(--qs-surface);border:1px solid var(--qs-border);text-align:center}
.qs-light .qs-member,.qs-light .qs-tst-card{background:rgba(255,255,255,.08);border-color:rgba(255,255,255,.22)}
.qs-avatar{display:inline-grid;place-items:center;flex:none;inline-size:5.5rem;block-size:5.5rem;border-radius:50%;overflow:hidden;margin-block-end:1rem;font-weight:800;font-size:1.6rem;line-height:1;color:var(--qs-accent);background:color-mix(in srgb,var(--qs-accent-2) 16%,transparent)}
.qs-light .qs-avatar{color:#fff;background:rgba(255,255,255,.16)}
.qs .qs-avatar img{inline-size:100%;block-size:100%;max-inline-size:none;object-fit:cover}
.qs .qs-member h3{margin:0 0 .2rem}
.qs .qs-member-role{margin:0 0 .6rem;font-size:.9rem;font-weight:700;color:var(--qs-accent);opacity:1}
.qs .qs-member-bio{margin:0;font-size:.95rem;line-height:1.7}
.qs .qs-links{display:flex;flex-wrap:wrap;gap:.5rem;justify-content:center}
.qs-member .qs-links{margin-block-start:1rem}
.qs .qs-links a{display:inline-grid;place-items:center;inline-size:2.75rem;block-size:2.75rem;border-radius:50%;color:inherit;border:1px solid var(--qs-border);text-decoration:none;transition:background-color .15s,color .15s,border-color .15s}
.qs .qs-links a:hover{background:var(--qs-accent);border-color:var(--qs-accent);color:#fff}
.qs.qs-light .qs-links a{border-color:rgba(255,255,255,.4)}.qs.qs-light .qs-links a:hover{background:#fff;border-color:#fff;color:#111}
.qs .qs-links a:focus-visible,.qs-tst-nav button:focus-visible,.qs-notice-close:focus-visible,.qs .qs-tst:focus-visible,.qs-cmp-scroll:focus-visible{outline:3px solid var(--qs-accent-2);outline-offset:2px}
.qs-social{text-align:center}.qs-social.qs-align-start{text-align:start}.qs-social.qs-align-end{text-align:end}
.qs-social.qs-align-start .qs-links{justify-content:flex-start}.qs-social.qs-align-end .qs-links{justify-content:flex-end}
.qs .qs-social-title{font-size:1.15rem;margin:0 0 .9rem}
.qs-tst-card{margin:0;inline-size:100%;display:flex;flex-direction:column;gap:1rem;padding:1.5rem;border-radius:1rem;background:var(--qs-surface);border:1px solid var(--qs-border)}
.qs .qs-tst-card blockquote{flex:1;margin:0;padding:0;border:0;background:none;font-size:1.05rem;font-style:normal;line-height:1.8;color:inherit}
.qs .qs-tst-card blockquote::before,.qs .qs-tst-card blockquote::after{content:none}
.qs .qs-tst-card blockquote p{margin:0}
.qs-tst-card figcaption{display:flex;align-items:center;gap:.75rem;margin:0;text-align:start}
.qs-tst-card .qs-avatar{inline-size:3rem;block-size:3rem;margin:0;font-size:1rem}
.qs-tst-who{display:grid;line-height:1.5}.qs-tst-who span{font-size:.9rem;opacity:.8}
.qs-stars{display:flex;gap:.15rem}
.qs-star{color:var(--qs-border)}.qs-star .qs-svg{inline-size:1.1rem;block-size:1.1rem;display:block}
.qs-star-on{color:#f59e0b}.qs-star-on .qs-svg{fill:currentColor}
.qs-tst-slider .qs-tst{display:flex;overflow-x:auto;scroll-snap-type:inline mandatory;scroll-behavior:smooth;padding-block-end:.75rem;-webkit-overflow-scrolling:touch}
.qs-tst-slider .qs-tst>li{flex:0 0 min(100%,24rem);scroll-snap-align:start}
.qs-tst-nav{display:flex;justify-content:flex-end;gap:.5rem;margin-block-end:.75rem}
.qs-tst-nav[hidden],.qs-notice-close[hidden],.qs-ba-range[hidden]{display:none}
.qs-tst-nav button{appearance:none;display:inline-grid;place-items:center;inline-size:2.75rem;block-size:2.75rem;padding:0;border:1px solid var(--qs-border);border-radius:50%;background:none;color:inherit;font:inherit;font-size:1.5rem;line-height:1;cursor:pointer}
.qs-tst-nav button:hover{border-color:var(--qs-accent);color:var(--qs-accent)}.qs-light .qs-tst-nav button:hover{border-color:#fff;color:#fff}
.qs-prog{display:grid;gap:1.1rem;max-inline-size:48rem;margin-inline:auto}
.qs-prog-head{display:flex;justify-content:space-between;gap:1rem;margin-block-end:.4rem;font-weight:700}
.qs-prog-head b{font-variant-numeric:tabular-nums;color:var(--qs-accent)}.qs-light .qs-prog-head b{color:inherit}
.qs-prog-bar{block-size:.7rem;border-radius:999px;background:var(--qs-border);overflow:hidden}
.qs-prog-bar span{display:block;block-size:100%;inline-size:var(--qs-p,0%);border-radius:inherit;background:var(--qs-accent)}
.qs-light .qs-prog-bar{background:rgba(255,255,255,.22)}.qs-light .qs-prog-bar span{background:#fff}
.qs .qs-tl{position:relative;display:grid;gap:1.5rem}
.qs .qs-tl::before{content:"";position:absolute;inset-block:.4rem 0;inset-inline-start:.5rem;inline-size:2px;margin-inline-start:-1px;background:var(--qs-border)}
.qs .qs-tl>li{position:relative;margin:0;padding:0;padding-inline-start:2.25rem}
.qs .qs-tl>li::before{content:"";position:absolute;inset-block-start:.4rem;inset-inline-start:0;inline-size:1rem;block-size:1rem;border-radius:50%;background:var(--qs-accent);box-shadow:0 0 0 4px color-mix(in srgb,var(--qs-accent) 22%,transparent)}
.qs-light .qs-tl>li::before{background:#fff;box-shadow:0 0 0 4px rgba(255,255,255,.25)}
.qs-tl-date{display:inline-block;margin-block-end:.3rem;font-size:.85rem;font-weight:700;color:var(--qs-accent);font-variant-numeric:tabular-nums}
.qs-light .qs-tl-date{color:rgba(255,255,255,.85)}
.qs .qs-tl-card p{margin:0}
.qs-pl{display:grid;gap:var(--qs-gap);grid-template-columns:minmax(0,1fr)}
.qs .qs-pl-group h3{padding-block-end:.5rem;margin-block-end:.5rem;border-block-end:2px solid var(--qs-accent)}
.qs-light .qs-pl-group h3{border-block-end-color:rgba(255,255,255,.6)}
.qs .qs-pl-items>li{padding-block:.7rem}
.qs-pl-row{display:flex;align-items:baseline;gap:.75rem}
.qs-pl-name{font-weight:700}
.qs-pl-dots{flex:1;min-inline-size:1rem;border-block-end:2px dotted var(--qs-border);transform:translateY(-.3em)}
.qs-pl-price{font-weight:800;white-space:nowrap;font-variant-numeric:tabular-nums;color:var(--qs-accent)}.qs-light .qs-pl-price{color:inherit}
.qs .qs-pl-desc{margin:.2rem 0 0;font-size:.92rem;line-height:1.7}
.qs-cmp-scroll{overflow-x:auto;border:1px solid var(--qs-border);border-radius:1rem;-webkit-overflow-scrolling:touch}
.qs-light .qs-cmp-scroll{border-color:rgba(255,255,255,.3)}
.qs .qs-cmp{inline-size:100%;min-inline-size:34rem;margin:0;border:0;border-collapse:collapse;background:none}
.qs .qs-cmp :is(th,td){padding:.85rem 1rem;border:0;border-block-end:1px solid var(--qs-border);background:none;color:inherit;text-align:center;vertical-align:middle}
.qs .qs-cmp tbody tr:last-child :is(th,td){border-block-end:0}
.qs .qs-cmp :is(th,td):first-child{text-align:start}
.qs .qs-cmp thead th{font-size:1.05rem;font-weight:800}.qs .qs-cmp tbody th{font-weight:600}
.qs .qs-cmp .qs-cmp-hl{background:color-mix(in srgb,var(--qs-accent) 10%,transparent)}
.qs .qs-cmp thead .qs-cmp-hl{color:var(--qs-accent);box-shadow:inset 0 3px 0 var(--qs-accent)}
.qs-cmp-yes{color:#15803d}.qs-cmp-no{color:#b91c1c}
.qs-cmp-yes .qs-svg,.qs-cmp-no .qs-svg{display:inline-block;vertical-align:middle}
.qs.qs-light .qs-cmp .qs-cmp-hl{background:rgba(255,255,255,.12)}.qs.qs-light .qs-cmp thead .qs-cmp-hl{color:#fff;box-shadow:inset 0 3px 0 #fff}.qs-light .qs-cmp-yes,.qs-light .qs-cmp-no{color:#fff}.qs-light .qs-cmp-no{opacity:.6}
.qs-post-date{display:block;margin-block-end:.4rem;font-size:.85rem;opacity:.75;font-variant-numeric:tabular-nums}
.qs .qs-icards.qs-posts-list{grid-template-columns:minmax(0,1fr)}
.qs-posts-more{justify-content:center}
.qs-ba-box{position:relative;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.75rem;border-radius:1rem;overflow:hidden;--qs-pos:50%}
.qs-ba-pane{position:relative;margin:0;border-radius:1rem;overflow:hidden}
.qs .qs-ba-pane img{inline-size:100%;block-size:100%;max-inline-size:none;object-fit:cover}
.qs-ba-tag{position:absolute;inset-block-end:.75rem;margin:0;padding:.25rem .7rem;border-radius:999px;background:rgba(0,0,0,.6);color:#fff;font-size:.8rem;font-weight:700;opacity:1}
.qs-ba-before .qs-ba-tag{left:.75rem}.qs-ba-after .qs-ba-tag{right:.75rem}
.qs-ba-on{display:block}.qs-ba-on .qs-ba-pane{border-radius:0}
.qs-ba-on .qs-ba-after{position:absolute;inset:0;clip-path:inset(0 0 0 var(--qs-pos))}
.qs-ba-on::before{content:"";position:absolute;z-index:1;inset-block:0;left:var(--qs-pos);inline-size:3px;margin-left:-1.5px;background:#fff;box-shadow:0 0 0 1px rgba(0,0,0,.25);pointer-events:none}
.qs-ba-on::after{content:"";position:absolute;z-index:1;top:50%;left:var(--qs-pos);inline-size:2.5rem;block-size:2.5rem;margin:-1.25rem 0 0 -1.25rem;border-radius:50%;background:#fff;box-shadow:0 2px 10px rgba(0,0,0,.3);pointer-events:none}
.qs-ba-range{position:absolute;inset:0;z-index:2;inline-size:100%;block-size:100%;margin:0;opacity:0;cursor:ew-resize}
.qs-ba-on:focus-within{outline:3px solid var(--qs-accent-2);outline-offset:3px}
.qs-heading{text-align:center}.qs-heading.qs-heading-start{text-align:start}.qs-heading.qs-heading-end{text-align:end}
.qs .qs-heading-title{margin:0}
.qs h3.qs-heading-title{font-size:clamp(1.25rem,2.4vw,1.6rem)}.qs h4.qs-heading-title{font-size:1.2rem}
.qs .qs-heading-text{max-inline-size:44rem;margin:.6rem auto 0}
.qs-heading-start .qs-heading-text{margin-inline:0 auto}.qs-heading-end .qs-heading-text{margin-inline:auto 0}
.qs-heading-line{display:block;inline-size:3.5rem;block-size:3px;border-radius:3px;background:var(--qs-accent);margin:.9rem auto 0}
.qs-heading-start .qs-heading-line{margin-inline:0 auto}.qs-heading-end .qs-heading-line{margin-inline:auto 0}
.qs-light .qs-heading-line{background:#fff}
.qs-notice-box{--qs-note:var(--qs-accent);display:flex;align-items:flex-start;gap:.9rem;padding:1rem 1.25rem;border-radius:.9rem;border:1px solid color-mix(in srgb,var(--qs-note) 35%,transparent);border-inline-start:4px solid var(--qs-note);background:color-mix(in srgb,var(--qs-note) 9%,transparent)}
.qs-notice-success{--qs-note:#15803d}.qs-notice-warning{--qs-note:#b45309}.qs-notice-danger{--qs-note:#b91c1c}
.qs-notice-icon{flex:none;margin-block-start:.15rem;color:var(--qs-note)}
.qs-notice-body{flex:1;min-inline-size:0}
.qs .qs-notice-title{margin:0 0 .25rem;font-weight:800;opacity:1}
.qs .qs-notice-body p:last-child{margin-block-end:0}
.qs-notice-close{appearance:none;flex:none;display:inline-grid;place-items:center;inline-size:2rem;block-size:2rem;padding:0;border:0;border-radius:.5rem;background:none;color:inherit;font:inherit;font-size:1.4rem;line-height:1;cursor:pointer;opacity:.7}
.qs-notice-close:hover{opacity:1}
.qs-light .qs-notice-box{--qs-note:#fff}
@media (min-width:600px){.qs-posts-list .qs-icard{flex-direction:row}.qs-posts-list .qs-icard-media{flex:0 0 min(14rem,35%);aspect-ratio:auto}}
@media (min-width:720px){.qs .qs-team,.qs .qs-tst{grid-template-columns:repeat(2,minmax(0,1fr))}.qs-pl-2{grid-template-columns:repeat(2,minmax(0,1fr))}.qs .qs-tl::before{inset-inline-start:50%}.qs .qs-tl>li{inline-size:50%;padding-inline:0 2.5rem;text-align:end}.qs .qs-tl>li::before{inset-inline-start:auto;inset-inline-end:-.5rem}.qs .qs-tl>li:nth-child(even){margin-inline-start:50%;padding-inline:2.5rem 0;text-align:start}.qs .qs-tl>li:nth-child(even)::before{inset-inline-end:auto;inset-inline-start:-.5rem}}
@media (min-width:1000px){.qs .qs-team-3,.qs .qs-tst-3{grid-template-columns:repeat(3,minmax(0,1fr))}.qs .qs-team-4{grid-template-columns:repeat(4,minmax(0,1fr))}}
@media (prefers-reduced-motion:reduce){.qs .qs-links a,.qs-acc-item>summary::after{transition:none}.qs-tst-slider .qs-tst{scroll-behavior:auto}}
</style>
