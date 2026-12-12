@php
    $t = fn (string $key, array $replace = []) => $profile->t($key, $replace);
    $portrait = $orientation === 'portrait';
    $pw = $portrait ? 210 : 297;
    $ph = $portrait ? 297 : 210;
    $preview = $profile->config('access') !== 'public';
    $reader = ['book' => $t('book.view_book'), 'pages' => $t('book.view_pages'), 'prev' => $t('book.prev'), 'next' => $t('book.next'), 'fullscreen' => $t('book.fullscreen'), 'page' => $t('book.page'), 'making' => $t('book.pdf_making')];
    $pdfName = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/u', ' ', $meta['name'].' - '.$t('book.file')) ?? '', ' .').'.pdf';
    $icons = [
        'phone' => '<path d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1z"/>',
        'whatsapp' => '<path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm5.3 14.1c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.3-.7-2.8-1.1-4.5-3.9-4.7-4.1-.1-.2-1.1-1.5-1.1-2.9s.7-2 1-2.3c.3-.3.6-.3.8-.3h.6c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .6l-.4.6-.4.4c-.1.2-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.1 1.3 2.4 1.5.3.1.5.1.6-.1l.9-1c.2-.3.4-.2.7-.1l1.9.9c.3.1.5.2.5.4.1.1.1.8-.1 1.4z"/>',
        'mail' => '<path d="M3 5h18a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1zm9 7.2L4.5 7.4v.1L12 13l7.5-5.5v-.1z"/>',
        'globe' => '<path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm6.9 6h-2.9a15.6 15.6 0 0 0-1.4-3.6A8 8 0 0 1 18.9 8zM12 4c.8 1.2 1.5 2.5 1.9 4h-3.8c.4-1.5 1.1-2.8 1.9-4zM4.3 14a8.2 8.2 0 0 1 0-4h3.4a16.5 16.5 0 0 0 0 4zm.8 2h2.9c.3 1.3.8 2.5 1.4 3.6A8 8 0 0 1 5.1 16zM8 8H5.1a8 8 0 0 1 4.3-3.6C8.8 5.5 8.3 6.7 8 8zm4 12c-.8-1.2-1.5-2.5-1.9-4h3.8c-.4 1.5-1.1 2.8-1.9 4zm2.3-6H9.7a14.7 14.7 0 0 1 0-4h4.6a14.7 14.7 0 0 1 0 4zm.3 5.6c.6-1.1 1.1-2.3 1.4-3.6h2.9a8 8 0 0 1-4.3 3.6zm1.7-5.6a16.5 16.5 0 0 0 0-4h3.4a8.2 8.2 0 0 1 0 4z"/>',
        'pin' => '<path d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7zm0 9.5a2.5 2.5 0 1 1 0-5 2.5 2.5 0 0 1 0 5z"/>',
        'clock' => '<path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm1 10.4 3.5 2.1-.8 1.3L11 13V6h2z"/>',
    ];
@endphp
<!doctype html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $meta['name'] }} — {{ $t('company_profile') }}</title>
@if ($meta['slogan'] !== '')<meta name="description" content="{{ $meta['slogan'] }}">@endif
<meta property="og:title" content="{{ $meta['name'] }} — {{ $t('company_profile') }}">
@if ($meta['cover'])<meta property="og:image" content="{{ $meta['cover'] }}">@endif
{{-- qalam-sections loads its stylesheet through head.tags, which this standalone page doesn't run;
     print it here (before the profile's own rules, which override it for print). --}}
@if (app(\App\Plugins\PluginManager::class)->isActive('qalam-sections') && view()->exists('qalam-sections::styles'))
{!! \QalamSections\Section::styles() !!}
@endif
<style>
{!! $font['faces'] !!}
:root{--p:{{ $colors['primary'] }};--a:{{ $colors['accent'] }};--ink:#1b1d1f;--muted:#666b73;--line:#e7e4dd;--tint:color-mix(in srgb,var(--p) 7%,#fff);--pw:{{ $pw }}mm;--ph:{{ $ph }}mm;--zoom:1;--font:{!! $font['family'] !!};
    /* Theme tokens for blocks embedded from site pages (qalam-sections and other plugins read these). */
    --q-primary:{{ $colors['primary'] }};--q-accent:{{ $colors['accent'] }};--q-text:#1b1d1f;--q-surface:#fff;--color-primary:{{ $colors['primary'] }}}
@page{size:A4 {{ $orientation }};margin:16mm 15mm 18mm}
@page full{margin:0}
@if ($meta['page_numbers'])
@page{@bottom-center{content:counter(page{{ $meta['numerals'] === 'arabic' ? ', arabic-indic' : '' }});font:9pt/1 sans-serif;color:#8a8f96}}
@page full{@bottom-center{content:none}}
@endif
*{box-sizing:border-box}
html,body{margin:0}
body{background:#e9e6df;color:var(--ink);font-family:var(--font);font-size:11pt;line-height:1.75;-webkit-print-color-adjust:exact;print-color-adjust:exact;text-rendering:optimizeLegibility}
img{max-width:100%}
a{color:inherit}
bdi{unicode-bidi:isolate}

/* toolbar */
.bar{position:sticky;top:0;z-index:20;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 16px;background:rgba(255,255,255,.94);backdrop-filter:blur(8px);border-bottom:1px solid var(--line);font-size:14px;line-height:1.4}
.bar__title{display:flex;align-items:center;gap:10px;min-width:0}
.bar__title img{height:28px;width:auto}
.bar__title strong{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.bar__actions{display:flex;align-items:center;gap:10px;flex-shrink:0}
.bar__back{color:var(--muted);text-decoration:none;white-space:nowrap}
.bar__btn{display:inline-flex;align-items:center;gap:8px;background:var(--p);color:#fff;border:0;border-radius:999px;padding:9px 18px;font:inherit;font-weight:600;cursor:pointer;white-space:nowrap}
.bar__btn svg{width:16px;height:16px;fill:currentColor}
.bar__btn[aria-busy=true]{cursor:progress;opacity:.85}
.bar__btn[aria-busy=true] svg{animation:qcp-pulse 1s ease-in-out infinite alternate}
.bar__btn[aria-busy=true] .bar__btn-text{display:inline;font-variant-numeric:tabular-nums}
@keyframes qcp-pulse{to{opacity:.3}}
.pdf-frame{position:fixed;top:0;left:-30000px;border:0;opacity:0;pointer-events:none}
.bar__hint{color:var(--muted);font-size:12px;line-height:1.35;max-width:17em;min-width:0}
.notice{background:#fff4dc;color:#7a4b00;text-align:center;padding:6px 12px;font-size:13px}
/* The PDF hint is a nice-to-have: it goes first when the bar gets crowded. */
@media (max-width:1100px){.bar__hint{display:none}}
@media (max-width:640px){.bar__back span{display:none}.bar__title strong{max-width:40vw}.bar{gap:8px;padding-inline:12px}.bar__actions{gap:6px}.bar__btn{padding:8px 14px}}
@media (max-width:420px){.bar__view span,.bar__btn .bar__btn-text{display:none}.bar__btn{padding:9px}}

/* sheets */
.book{zoom:var(--zoom);padding:28px 0 56px;display:flex;flex-direction:column;align-items:center;gap:28px}
.book.spread{display:grid;grid-template-columns:repeat(2,var(--pw));justify-content:center;align-items:stretch;gap:0;row-gap:32px}
.book.spread .solo{grid-column:1/-1;justify-self:center}
.book.spread .sheet:not(.solo){box-shadow:0 12px 32px rgba(0,0,0,.08)}
.sheet{width:var(--pw);min-height:var(--ph);background:#fff;position:relative;padding:20mm 18mm 24mm;box-shadow:0 1px 2px rgba(0,0,0,.06),0 12px 32px rgba(0,0,0,.08);overflow:hidden}
.sheet.full{height:var(--ph);padding:0}
.foot{position:absolute;bottom:9mm;inset-inline:18mm;display:flex;justify-content:space-between;gap:8mm;font-size:8pt;color:var(--muted);border-top:.2mm solid var(--line);padding-top:2.5mm}

/* section heading */
.sh{margin-bottom:10mm}
.sh__n{display:block;font-size:30pt;font-weight:700;line-height:1;color:var(--a)}
.sh h2{margin:2.5mm 0 0;font-size:23pt;line-height:1.3;color:var(--p)}
.sh::after{content:"";display:block;width:22mm;height:1.3mm;margin-top:5mm;border-radius:1mm;background:var(--a)}
@if (! $portrait).sh{margin-bottom:7mm}.sh::after{margin-top:3.5mm}.sh__n{font-size:26pt}@endif
.lead{font-size:13pt;color:#2c2f33}
p{margin:0 0 4mm}

/* cover */
.cover{background:var(--p);color:#fff}
.cv{position:absolute;inset:0;display:flex;flex-direction:column;padding:22mm 20mm;isolation:isolate}
.cv__top{display:flex;justify-content:space-between;align-items:flex-start;gap:10mm}
.cv__logo{display:block;height:{{ $portrait ? '30mm' : '26mm' }};width:auto;max-width:min(110mm,100%);object-fit:contain}
/* A dark logo on a dark cover sits on a generous white plate; a light logo (cover_logo) stands on its own. */
.cv__logo.is-plate,.bk__logo.is-plate{background:#fff;padding:5mm 7mm;border-radius:4mm;box-shadow:0 2mm 6mm rgba(0,0,0,.14);height:{{ $portrait ? '40mm' : '35mm' }}}
.cv__logo:not(.is-plate),.bk__logo:not(.is-plate){background:none!important;padding:0!important;box-shadow:none!important}
.cv__media{position:absolute;inset:0;z-index:-1;background-size:cover;background-position:center}
.cv__media::after{content:"";position:absolute;inset:0;background:linear-gradient(to top,var(--p) 10%,color-mix(in srgb,var(--p) 60%,transparent) 55%,color-mix(in srgb,var(--p) 25%,transparent))}
.cv__deco{position:absolute;z-index:-1;inset-inline-end:-38mm;top:-38mm;width:130mm;height:130mm;border-radius:50%;background:var(--a);opacity:.95}
.cv__deco::after{content:"";position:absolute;inset-inline-end:58mm;top:140mm;width:70mm;height:70mm;border-radius:50%;border:1.2mm solid color-mix(in srgb,#fff 35%,transparent)}
.cv__main{margin-top:auto}
.cv__edition{display:inline-block;font-size:11pt;font-weight:700;letter-spacing:.06em;color:var(--a);border-bottom:.6mm solid var(--a);padding-bottom:1.5mm}
.cv__name{margin:6mm 0 4mm;font-size:40pt;line-height:1.15;font-weight:700}
.cv__slogan{margin:0;font-size:15pt;line-height:1.6;opacity:.92;max-width:150mm}
.cv__bottom{margin-top:14mm;font-size:10pt;opacity:.8;direction:ltr;text-align:end}

/* back cover */
.back{background:var(--p);color:#fff}
.bk{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;gap:6mm;padding:20mm}
.bk__logo{display:block;height:{{ $portrait ? '28mm' : '24mm' }};width:auto;max-width:min(100mm,100%);object-fit:contain}
.bk__logo.is-plate{height:{{ $portrait ? '38mm' : '33mm' }}}
.bk__name{margin:0;font-size:24pt;line-height:1.3}
.bk__slogan{margin:0;opacity:.85;font-size:12pt;max-width:140mm}
.qr{display:inline-flex;flex-direction:column;align-items:center;gap:2.5mm;font-size:9pt}
.qr__code{width:32mm;height:32mm;padding:2.5mm;background:#fff;border-radius:2.5mm}
.qr__code svg{width:100%;height:100%;display:block}
.qr__code svg path,.qr__code svg rect{fill:#111}
.bk__url{direction:ltr;font-size:11pt;letter-spacing:.02em;opacity:.9}

/* toc */
.toc{list-style:none;margin:0;padding:0;column-gap:14mm}
.toc--two{columns:2}
.toc li{display:flex;align-items:baseline;gap:6mm;padding:4.2mm 0;border-bottom:.25mm solid var(--line);font-size:14pt;break-inside:avoid}
.toc__n{font-weight:700;color:var(--a);min-width:12mm;font-size:15pt}
.toc__t{flex:1}

/* text & html */
.cols{display:grid;grid-template-columns:{{ $portrait ? '1fr' : '1.35fr 1fr' }};gap:10mm;align-items:start}
.figure{margin:0;border-radius:3mm;overflow:hidden;background:var(--tint)}
.figure img{display:block;width:100%;height:{{ $portrait ? '80mm' : '110mm' }};object-fit:cover}
.prose{font-size:11pt}
.prose h2,.prose h3,.prose h4{color:var(--p);line-height:1.35;margin:6mm 0 3mm}
.prose h2{font-size:16pt}.prose h3{font-size:13.5pt}
.prose img{height:auto;border-radius:2mm}
.prose ul,.prose ol{padding-inline-start:6mm;margin:0 0 4mm}
.prose blockquote{margin:5mm 0;padding:2mm 6mm;border-inline-start:1mm solid var(--a);color:#3b3f45;background:var(--tint)}
.prose table{width:100%;border-collapse:collapse;font-size:9.5pt;margin:4mm 0}
.prose th,.prose td{border:.25mm solid var(--line);padding:2mm 3mm;text-align:start}
.prose figure{margin:5mm 0}
.prose iframe,.prose video{display:none}
/* Landing-page blocks from a site page, laid out for paper (their buttons and forms are already removed). */
.prose .qs{margin-block:6mm;border-radius:3mm}
.prose .qs:not(.qs-filled){padding:0}
.prose .qs-filled{padding:6mm 7mm}
.prose .qs-full{width:auto;max-width:none;margin-inline:0;border-radius:3mm}
.prose .qs-hero{text-align:start;min-height:0}
.prose .qs-hero h1{font-size:20pt;line-height:1.3;margin:0 0 3mm;color:var(--p)}
.prose .qs h2{font-size:15pt;line-height:1.35;margin:0 0 3mm;color:var(--p)}
.prose .qs h3{font-size:12pt;color:var(--p)}
.prose .qs p{opacity:1;line-height:1.75}
.prose .qs-hero .qs-lead{margin-inline:0;max-width:none;font-size:12.5pt}
.prose .qs-head{text-align:start;max-width:none;margin:0 0 5mm}
.prose .qs-hero-media,.prose .qs-split-media{border-radius:3mm;margin-top:5mm}
.prose .qs-hero-media img,.prose .qs-split-media img{width:100%;max-height:{{ $portrait ? '90mm' : '75mm' }};object-fit:cover;border-radius:0}
.prose .qs-split{grid-template-columns:1fr 1fr;gap:7mm}
.prose .qs-split-media{margin-top:0}
.prose .qs-grid{gap:5mm}
.prose .qs-card{padding:4mm 5mm;border-radius:3mm;background:var(--tint);break-inside:avoid}
.prose .qs-icon{width:10mm;height:10mm;font-size:14pt;margin-bottom:2mm}
.prose .qs-stat b{font-size:24pt;color:var(--p)}
.prose .qs-steps li::before{background:var(--p)}
.prose .qs-logos img{max-height:14mm}
.prose .qs-gray img{filter:none;opacity:1}
.sec.is-keep{break-inside:avoid}
.card h3 a{text-decoration:none;color:inherit}
.card h3 a:hover{text-decoration:underline;text-decoration-color:var(--a)}

/* cards & grids */
.grid{display:grid;gap:6mm}
.grid>*{min-width:0}
.g2{grid-template-columns:repeat(2,minmax(0,1fr))}
.g3{grid-template-columns:repeat({{ $portrait ? 2 : 3 }},minmax(0,1fr))}
.g3.has-img{grid-template-columns:repeat({{ $portrait ? 3 : 4 }},minmax(0,1fr));gap:5mm}
.g3.has-img .card__body{padding:3.5mm 4mm 4.5mm}
.g3.has-img .card h3{font-size:11pt}
.g3.has-img .card p{font-size:8.5pt;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
@if (! $portrait).g3.has-img .card__img{aspect-ratio:16/9}@endif
.g4{grid-template-columns:repeat({{ $portrait ? 2 : 4 }},minmax(0,1fr))}
.g-team{grid-template-columns:repeat({{ $portrait ? 3 : 4 }},minmax(0,1fr))}
.g-logos{grid-template-columns:repeat({{ $portrait ? 4 : 6 }},minmax(0,1fr));gap:4mm}
.card{background:var(--tint);border-radius:3mm;overflow:hidden;break-inside:avoid;display:flex;flex-direction:column}
.card__img{display:block;width:100%;aspect-ratio:3/2;object-fit:cover;background:#ddd}
.card__body{padding:5mm 5.5mm 6mm}
.card__meta{font-size:8.5pt;color:var(--muted);margin-bottom:1mm}
.card h3{margin:0 0 2mm;font-size:12.5pt;line-height:1.4;color:var(--p)}
.card p{margin:0;font-size:9.5pt;color:#43474d;line-height:1.65}
.card__index{font-size:20pt;font-weight:700;color:var(--a);line-height:1;margin-bottom:3mm}
.card__icon{width:11mm;height:11mm;border-radius:2.5mm;background:var(--p);color:#fff;display:flex;align-items:center;justify-content:center;margin-bottom:4mm}
.card__icon svg{width:6.2mm;height:6.2mm}
.sec + .sec{margin-top:14mm}
.sh{break-inside:avoid;break-after:avoid;page-break-after:avoid}
.banner{display:block;width:100%;height:{{ $portrait ? '68mm' : '50mm' }};object-fit:cover;border-radius:3mm;margin-bottom:8mm;break-after:avoid}

.vm{display:grid;grid-template-columns:repeat(2,1fr);gap:7mm;margin-bottom:9mm}
.vm__card{border-radius:3mm;padding:7mm;background:var(--p);color:#fff;break-inside:avoid}
.vm__card:nth-child(2){background:var(--tint);color:var(--ink)}
.vm__label{font-weight:700;font-size:10pt;letter-spacing:.05em;color:var(--a);margin-bottom:3mm}
.vm__text{font-size:13pt;line-height:1.7;margin:0}
.values__label{font-weight:700;color:var(--p);margin-bottom:4mm;font-size:12pt}
.chips{display:flex;flex-wrap:wrap;gap:3mm}
.chip{border:.35mm solid color-mix(in srgb,var(--p) 30%,#fff);border-radius:999px;padding:1.5mm 5mm;font-size:10.5pt;break-inside:avoid}

.stat{border-radius:3mm;padding:7mm 6mm;background:var(--tint);break-inside:avoid}
.stat__v{display:block;font-size:30pt;font-weight:700;line-height:1.1;color:var(--p)}
.stat__l{display:block;margin-top:2mm;color:var(--muted);font-size:10pt}

.quote{position:relative;padding:8mm 7mm 6mm;border-radius:3mm;background:var(--tint);break-inside:avoid}
.quote::before{content:"\201D";position:absolute;top:-2mm;inset-inline-start:5mm;font-size:46pt;line-height:1;color:var(--a);font-family:Georgia,serif}
.quote p{font-size:11pt;margin:0 0 4mm}
.quote__who{display:flex;align-items:center;gap:3mm;font-size:9.5pt}
.quote__who img{width:11mm;height:11mm;border-radius:50%;object-fit:cover}
.quote__who strong{display:block;color:var(--p)}
.stars{color:var(--a);letter-spacing:.1em;font-size:10pt}

.logo-box{aspect-ratio:3/2;display:flex;align-items:center;justify-content:center;border:.25mm solid var(--line);border-radius:2mm;padding:3mm;background:#fff;break-inside:avoid}
.logo-box img{width:auto;height:auto;max-width:100%;max-height:20mm;object-fit:contain}

.member{text-align:center;break-inside:avoid}
.member__photo{width:30mm;height:30mm;margin:0 auto 3mm;border-radius:50%;object-fit:cover;display:flex;align-items:center;justify-content:center;background:var(--p);color:#fff;font-size:18pt;font-weight:700;border:1mm solid #fff;box-shadow:0 0 0 .5mm var(--a)}
.member h3{margin:0;font-size:11.5pt;color:var(--p);line-height:1.4}
.member__role{font-size:9pt;color:var(--a);font-weight:700}
.member p{font-size:8.5pt;color:var(--muted);margin:1.5mm 0 0;line-height:1.55}

.news{list-style:none;margin:0;padding:0}
.news li{display:grid;grid-template-columns:{{ $portrait ? '28mm' : '36mm' }} 1fr;gap:6mm;padding:5mm 0;border-bottom:.25mm solid var(--line);break-inside:avoid}
.news img{width:100%;aspect-ratio:1;object-fit:cover;border-radius:2mm}
.news h3{margin:0 0 1mm;font-size:12pt;color:var(--p)}
.news time{font-size:8.5pt;color:var(--muted)}
.news p{margin:1mm 0 0;font-size:9.5pt;color:#43474d}

.kv{width:100%;border-collapse:collapse;font-size:11pt}
.kv th,.kv td{text-align:start;padding:4mm 3mm;border-bottom:.25mm solid var(--line);vertical-align:top}
.kv th{width:42%;color:var(--muted);font-weight:500}

.contact{display:grid;grid-template-columns:{{ $portrait ? '1fr' : '1.4fr 1fr' }};gap:10mm;align-items:start}
.contact__list{list-style:none;margin:0;padding:0;display:grid;gap:5mm}
.contact__list li{display:flex;align-items:center;gap:4mm;break-inside:avoid}
.ico{flex-shrink:0;width:11mm;height:11mm;border-radius:50%;background:var(--p);display:flex;align-items:center;justify-content:center}
.ico svg{width:5.5mm;height:5.5mm;fill:#fff}
.contact__label{display:block;font-size:8.5pt;color:var(--muted)}
.contact__value{display:block;font-size:12pt;text-decoration:none}
.contact__qr{text-align:center;background:var(--tint);border-radius:3mm;padding:7mm}
.contact__note{margin-top:8mm;padding:5mm 6mm;border-radius:2.5mm;background:var(--tint);font-size:10.5pt}

/* ---------- classic ---------- */
.design-classic .cover,.design-classic .back{background:#fff;color:var(--ink)}
.design-classic .cover::before,.design-classic .back::before{content:"";position:absolute;inset:9mm;border:.6mm solid var(--p);outline:.25mm solid var(--p);outline-offset:-2.2mm;z-index:1;pointer-events:none}
.design-classic .cv{align-items:center;text-align:center;padding:26mm 26mm}
.design-classic .cv__top{justify-content:center}
.design-classic .cv__logo{background:none;padding:0}
.design-classic .cv__media{position:static;z-index:auto;flex:1;width:100%;margin:10mm 0 8mm;border-radius:0;min-height:40mm}
.design-classic .cv__media::after{display:none}
.design-classic .cv__deco{display:none}
.design-classic .cv__main{margin-top:{{ '' }}auto}
.design-classic .cv__edition{color:var(--p);border:0;letter-spacing:.25em;font-size:10pt}
.design-classic .cv__name{color:var(--p);font-size:34pt}
.design-classic .cv__slogan{opacity:1;color:var(--muted);margin-inline:auto}
.design-classic .cv__bottom{text-align:center;color:var(--muted)}
.design-classic .bk__logo{background:none}
.design-classic .bk__name{color:var(--p)}
.design-classic .bk__slogan{color:var(--muted)}
.design-classic .qr__code{box-shadow:0 0 0 .3mm var(--line)}
.design-classic .sh{text-align:center}
.design-classic .sh__n{font-size:11pt;letter-spacing:.08em;color:var(--muted);font-weight:500}
.design-classic .sh h2{font-size:22pt}
.design-classic .sh::after{width:44mm;height:1.6mm;margin-inline:auto;border-radius:0;background:none;border-top:.35mm solid var(--p);border-bottom:.35mm solid var(--p)}
.design-classic .sheet:not(.full)::before{content:"";position:absolute;inset:7mm;border:.25mm solid color-mix(in srgb,var(--p) 30%,#fff);pointer-events:none}
.design-classic .card,.design-classic .stat,.design-classic .quote,.design-classic .vm__card:nth-child(2),.design-classic .contact__qr,.design-classic .contact__note{background:#fff;border:.3mm solid var(--line)}
.design-classic .vm__card{background:#fff;color:var(--ink);border:.3mm solid var(--p)}
.design-classic .vm__label{color:var(--p)}

/* ---------- minimal ---------- */
.design-minimal .cover,.design-minimal .back{background:#fff;color:var(--ink)}
.design-minimal .cv__logo,.design-minimal .bk__logo{background:none;padding:0}
.design-minimal .cv__deco{inset:0 0 auto;top:0;width:auto;height:3mm;border-radius:0;background:var(--a);opacity:1;z-index:0}
.design-minimal .cv__deco::after{display:none}
.design-minimal .cv__media{position:static;z-index:auto;flex:1;margin:12mm 0 10mm;min-height:40mm}
.design-minimal .cv__media::after{display:none}
.design-minimal .cv__edition{color:var(--muted);border-color:var(--line);font-weight:500}
.design-minimal .cv__name{font-size:42pt;color:var(--ink)}
.design-minimal .cv__slogan{color:var(--muted);opacity:1}
.design-minimal .cv__bottom{color:var(--muted)}
.design-minimal .bk__name{color:var(--ink)}
.design-minimal .bk__slogan{color:var(--muted)}
.design-minimal .qr__code{box-shadow:0 0 0 .3mm var(--line)}
.design-minimal .sh__n{font-size:11pt;color:var(--muted);font-weight:500;letter-spacing:.15em}
.design-minimal .sh h2{color:var(--ink);font-size:24pt;font-weight:600}
.design-minimal .sh::after{width:100%;height:0;border-top:.25mm solid var(--ink);background:none;border-radius:0}
.design-minimal .card,.design-minimal .stat,.design-minimal .quote,.design-minimal .contact__qr,.design-minimal .contact__note,.design-minimal .vm__card:nth-child(2){background:#fff;border-radius:0;border-top:.5mm solid var(--ink)}
.design-minimal .card__body{padding-inline:0}
.design-minimal .stat{padding-inline:0}
.design-minimal .stat__v{color:var(--ink)}
.design-minimal .vm__card{background:#fff;color:var(--ink);border-radius:0;border-top:.5mm solid var(--a);padding-inline:0}
.design-minimal .card h3,.design-minimal .member h3,.design-minimal .news h3{color:var(--ink)}
.design-minimal .ico{background:none;border:.3mm solid var(--ink)}
.design-minimal .card__icon{background:none;color:var(--ink);border:.3mm solid var(--ink);border-radius:50%}
.design-minimal .banner{border-radius:0}
.design-classic .card__icon{background:#fff;color:var(--p);border:.35mm solid var(--p);border-radius:50%}
.design-minimal .ico svg{fill:var(--ink)}
.design-minimal .member__photo{box-shadow:none;border:0;background:var(--ink)}

/* ---------- curves & side band: shared ---------- */
.design-curves,.design-side{--band:color-mix(in srgb,var(--p) 80%,#454545);--soft:color-mix(in srgb,var(--a) 20%,#fff);--pat:repeating-linear-gradient(45deg,rgba(255,255,255,.07) 0 .5mm,transparent .5mm 7mm),repeating-linear-gradient(-45deg,rgba(255,255,255,.07) 0 .5mm,transparent .5mm 7mm)}
.design-curves .back,.design-side .back{background:var(--pat),var(--band)}
.design-curves .bk__url,.design-side .bk__url{background:#fff;color:var(--band);border-radius:999px;padding:2mm 8mm;opacity:1;font-weight:600}
.design-curves .bk__logo,.design-side .bk__logo{border-radius:2mm;border-start-end-radius:8mm;border-end-start-radius:8mm}

/* ---------- curves ---------- */
.design-curves .cover{background:#fff;color:var(--ink)}
.design-curves .cv{padding:0}
.design-curves .cv__top{position:absolute;top:20mm;inset-inline-start:22mm;z-index:2}
.design-curves .cv__logo{box-shadow:0 2mm 6mm rgba(0,0,0,.12);border-radius:2mm;border-start-end-radius:7mm;border-end-start-radius:7mm}
.design-curves .cv__media,.design-curves .cv__deco{position:absolute;z-index:0;top:14mm;bottom:{{ $portrait ? '44%' : '40%' }};inset-inline:14mm;width:auto;height:auto;border-radius:3mm;border-start-end-radius:{{ $portrait ? '42mm' : '32mm' }};border-end-start-radius:{{ $portrait ? '42mm' : '32mm' }};outline:.8mm solid var(--a);outline-offset:3mm;opacity:1}
.design-curves .cv__media::after,.design-curves .cv__deco::after{display:none}
.design-curves .cv__deco{background:var(--pat),var(--band)}
.design-curves .cv__main{position:absolute;inset:auto 0 0;height:{{ $portrait ? '36%' : '33%' }};margin:0;padding:{{ $portrait ? '10mm 18mm 20mm' : '6mm 18mm 16mm' }};background:var(--pat),var(--band);color:#fff;border-start-end-radius:18mm;display:flex;flex-direction:column;justify-content:center}
.design-curves .cv__edition{align-self:flex-start;color:var(--a);border-color:var(--a)}
.design-curves .cv__name{font-size:{{ $portrait ? '34pt' : '30pt' }};margin:4mm 0 3mm}
.design-curves .cv__bottom{position:absolute;z-index:2;bottom:{{ $portrait ? '8mm' : '6mm' }};left:50%;transform:translateX(-50%);margin:0;background:#fff;color:var(--band);border-radius:999px;padding:1.8mm 9mm;opacity:1;font-weight:600;text-align:center}

.design-curves .sh{display:flex;align-items:center;gap:3mm;margin-bottom:8mm}
.design-curves .sh::after{content:"";flex:1;width:auto;height:.5mm;margin:0;border-radius:0;background:var(--soft)}
.design-curves .sh__n{flex-shrink:0;width:10mm;height:10mm;border-radius:50%;background:var(--a);color:#fff;font-size:11pt;display:flex;align-items:center;justify-content:center;box-shadow:0 0 0 1mm var(--soft)}
.design-curves .sh h2{margin:0;font-size:15pt;line-height:1.4;background:var(--band);color:#fff;padding:1.6mm 7mm;border-radius:999px}
.design-curves .sheet > .sec:first-child > .sh:first-child{margin:-20mm -18mm 9mm;padding:12mm 18mm 8mm;background:var(--pat),var(--band);border-end-end-radius:16mm;gap:4mm}
.design-curves .sheet > .sec:first-child > .sh:first-child::after{display:none}
.design-curves .sheet > .sec:first-child > .sh:first-child h2{background:none;padding:0;border-radius:0;font-size:{{ $portrait ? '22pt' : '19pt' }}}
.design-curves .sheet > .sec:first-child > .sh:first-child h2::after{content:"..";color:var(--a)}
.design-curves .lead{background:var(--soft);margin-inline-start:-18mm;padding:5mm 7mm;padding-inline-start:18mm;border-end-end-radius:14mm;font-size:12pt}
.design-curves .figure{border-radius:3mm;border-start-end-radius:30mm;border-end-start-radius:30mm;outline:.7mm solid var(--a);outline-offset:2.5mm;margin:3mm}
.design-curves .banner{border-radius:3mm;border-start-end-radius:24mm;border-end-start-radius:24mm}
.design-curves .card,.design-curves .quote,.design-curves .contact__qr,.design-curves .contact__note,.design-curves .vm__card{border-radius:2mm;border-start-end-radius:10mm;border-end-start-radius:10mm}
.design-curves .card{background:#fff;border:.3mm solid var(--line)}
.design-curves .card__icon{background:var(--a);border-radius:1.5mm;border-start-end-radius:5.5mm;border-end-start-radius:5.5mm}
.design-curves .stat{background:var(--pat),var(--band);color:#fff;border-radius:2mm;border-start-end-radius:10mm;border-end-start-radius:10mm}
.design-curves .stat__v{color:#fff}
.design-curves .stat__l{color:var(--a);font-weight:600}
.design-curves .vm__card{background:var(--pat),var(--band)}
.design-curves .vm__card:nth-child(2){background:var(--soft)}
.design-curves .chip{background:var(--soft);border:0;border-radius:1.5mm;border-start-end-radius:4mm;border-end-start-radius:4mm}
.design-curves .chip::before{content:"";display:inline-block;width:1.6mm;height:1.6mm;border-radius:50%;background:var(--a);margin-inline-end:2mm;vertical-align:middle}
.design-curves .quote{background:#fff;border:.3mm solid var(--line)}
.design-curves .toc li{border-bottom-color:var(--soft)}
.design-curves .toc__n{min-width:11mm;padding:.8mm 0;text-align:center;font-size:12pt;color:#fff;background:var(--a);border-radius:1.5mm;border-start-end-radius:4mm;border-end-start-radius:4mm}
.design-curves .member__photo{border-radius:3mm;border-start-end-radius:14mm;border-end-start-radius:14mm;background:var(--band)}
.design-curves .ico{background:var(--a);border-radius:1.5mm;border-start-end-radius:5mm;border-end-start-radius:5mm}
.design-curves .logo-box,.design-curves .news img{border-radius:1.5mm;border-start-end-radius:6mm;border-end-start-radius:6mm}
.design-curves .kv th{color:var(--band);font-weight:600}
.design-curves .kv td,.design-curves .kv th{border-bottom-color:var(--soft)}
.design-curves .foot{border-top-color:var(--soft)}
.design-curves .contact__qr,.design-curves .contact__note{background:var(--soft)}

/* ---------- side band ---------- */
.design-side .cover{background:var(--pat),var(--band)}
.design-side .cv__media,.design-side .cv__deco{position:absolute;z-index:-1;inset:0;inset-inline-start:{{ $portrait ? '40%' : '46%' }};width:auto;height:auto;border-radius:0;border-end-start-radius:{{ $portrait ? '70mm' : '60mm' }};opacity:1}
.design-side .cv__media::after,.design-side .cv__deco::after{display:none}
.design-side .cv__deco{background:var(--a)}
.design-side .cv__top,.design-side .cv__main,.design-side .cv__bottom{width:calc(var(--pw) * {{ $portrait ? '.4' : '.46' }} - 30mm)}
.design-side .cv__name{font-size:{{ $portrait ? '27pt' : '28pt' }}}
.design-side .cv__slogan{font-size:12.5pt}
.design-side .cv__bottom{text-align:start}

.design-side .sheet:not(.full){padding-inline-start:32mm}
.design-side .sheet:not(.full)::before{content:"";position:absolute;top:0;bottom:0;inset-inline-start:0;width:15mm;background:var(--pat),var(--band)}
.design-side .sheet:not(.full)::after{content:"";position:absolute;top:20mm;inset-inline-start:15mm;width:3.5mm;height:30mm;background:var(--a);border-start-end-radius:2mm;border-end-end-radius:2mm}
.design-side .foot{inset-inline-start:32mm}
.design-side .sh__n{font-size:38pt;color:transparent;-webkit-text-stroke:.35mm var(--a)}
.design-side .sh h2{display:inline;color:var(--band);text-decoration:underline 2.6mm var(--soft);text-underline-offset:-1.4mm;text-decoration-skip-ink:none}
.design-side .sh::after{background:var(--band);width:14mm;height:1mm}
.design-side .figure{border-radius:40mm}
.design-side .banner{border-radius:999px}
.design-side .card,.design-side .quote,.design-side .contact__note{border-radius:3mm;border-start-start-radius:0;border-end-start-radius:0;border-inline-start:1.2mm solid var(--a)}
.design-side .card__icon{background:#fff;color:var(--band);border:.5mm solid var(--a);border-radius:50%}
.design-side .stat{background:#fff;border:.3mm solid var(--line);border-bottom:1.2mm solid var(--a)}
.design-side .stat__v{color:var(--band)}
.design-side .vm__card{background:var(--pat),var(--band);border-radius:3mm;border-start-start-radius:14mm}
.design-side .vm__card:nth-child(2){background:var(--soft);border-start-start-radius:3mm;border-end-end-radius:14mm}
.design-side .chip{border-color:var(--a)}
.design-side .toc__n{color:var(--band);font-size:20pt}
.design-side .toc li{border-bottom-style:dashed}
.design-side .member__photo{box-shadow:0 0 0 .6mm var(--a);background:var(--band)}
.design-side .ico{background:var(--band)}
.design-side .contact__qr{background:var(--soft);border-radius:40mm 40mm 3mm 3mm}
.design-side .kv th{color:var(--band);font-weight:600}

/* ---------- heritage ---------- */
.design-heritage{--paper:#fbf6ec;--ol:color-mix(in srgb,var(--a) 32%,transparent);--orn:repeating-linear-gradient(0deg,transparent 0 8mm,var(--ol) 8mm 8.25mm),repeating-linear-gradient(90deg,transparent 0 8mm,var(--ol) 8mm 8.25mm),repeating-linear-gradient(45deg,transparent 0 5.66mm,var(--ol) 5.66mm 5.85mm),repeating-linear-gradient(-45deg,transparent 0 5.66mm,var(--ol) 5.66mm 5.85mm);--diamond:polygon(50% 0,100% 50%,50% 100%,0 50%)}
.design-heritage .sheet{background:var(--paper)}
.design-heritage .sheet:not(.full)::before{content:"";position:absolute;inset:7mm;border:.35mm solid color-mix(in srgb,var(--a) 60%,transparent);outline:.2mm solid color-mix(in srgb,var(--a) 45%,transparent);outline-offset:-1.8mm;pointer-events:none}
.design-heritage .cover,.design-heritage .back{background:var(--orn),var(--p);color:#fff}
.design-heritage .cv{align-items:center;justify-content:center;text-align:center;padding:24mm 22mm}
.design-heritage .cv__top{justify-content:center}
.design-heritage .cv__media{position:static;z-index:auto;flex:none;width:{{ $portrait ? '74mm' : '58mm' }};height:{{ $portrait ? '74mm' : '58mm' }};border-radius:50%;border:1.2mm solid var(--a);outline:.3mm solid var(--a);outline-offset:2mm;margin:{{ $portrait ? '12mm' : '6mm' }} auto 0}
.design-heritage .cv__media::after,.design-heritage .cv__deco{display:none}
.design-heritage .cv__main{margin-top:{{ $portrait ? '12mm' : '7mm' }};background:var(--p);padding:{{ $portrait ? '9mm 12mm' : '6mm 12mm' }};border:.5mm solid var(--a);outline:.25mm solid var(--a);outline-offset:1.5mm}
.design-heritage .cv__edition{border:0;padding:0;color:var(--a)}
.design-heritage .cv__edition::before,.design-heritage .cv__edition::after{content:" ✦ "}
.design-heritage .cv__name{font-size:{{ $portrait ? '34pt' : '30pt' }}}
.design-heritage .cv__slogan{margin-inline:auto}
.design-heritage .cv__bottom{margin-top:{{ $portrait ? '12mm' : '7mm' }};text-align:center;color:var(--a);opacity:1}
.design-heritage .bk__logo,.design-heritage .cv__logo{border-radius:1mm}
.design-heritage .sh{text-align:center}
.design-heritage .sh__n{width:13mm;height:13mm;margin:0 auto 3mm;display:flex;align-items:center;justify-content:center;clip-path:var(--diamond);background:var(--a);color:#fff;font-size:11pt}
.design-heritage .sh h2{color:var(--p)}
.design-heritage .sh::after{content:"◆";width:64mm;height:auto;margin:3.5mm auto 0;border-radius:0;color:var(--a);font-size:8pt;line-height:1;background:linear-gradient(var(--a),var(--a)) left center/42% .3mm no-repeat,linear-gradient(var(--a),var(--a)) right center/42% .3mm no-repeat}
.design-heritage .card,.design-heritage .quote,.design-heritage .contact__qr,.design-heritage .contact__note{background:#fffdf8;border:.25mm solid color-mix(in srgb,var(--a) 45%,#fff);border-radius:1mm}
.design-heritage .card__icon,.design-heritage .ico{clip-path:var(--diamond);border-radius:0;width:13mm;height:13mm;background:var(--p)}
.design-heritage .card__icon svg{width:5.4mm;height:5.4mm}
.design-heritage .ico svg{width:4.8mm;height:4.8mm}
.design-heritage .stat{background:none;border-radius:0;border-block:.8mm double var(--a);text-align:center}
.design-heritage .vm__card{background:var(--orn),var(--p);border-radius:1mm}
.design-heritage .vm__card:nth-child(2){background:#fffdf8;border:.25mm solid var(--a)}
.design-heritage .chip{border-color:var(--a);background:#fffdf8}
.design-heritage .toc li{border-bottom:.25mm dotted var(--a)}
.design-heritage .toc__n{color:var(--p)}
.design-heritage .figure{border-radius:50% 50% 1.5mm 1.5mm / {{ $portrait ? '26mm 26mm' : '32mm 32mm' }} 1.5mm 1.5mm;border:.7mm solid var(--a);padding:1.2mm;background:var(--paper)}
.design-heritage .figure img{border-radius:50% 50% 1mm 1mm / {{ $portrait ? '25mm 25mm' : '31mm 31mm' }} 1mm 1mm}
.design-heritage .banner{border-radius:1mm;border:.6mm solid var(--a);padding:1mm;background:var(--paper)}
.design-heritage .member__photo{box-shadow:0 0 0 .6mm var(--a);border-color:var(--paper)}
.design-heritage .logo-box{background:#fffdf8;border-color:color-mix(in srgb,var(--a) 40%,#fff)}

/* ---------- bold ---------- */
.design-bold .cover{background:#fff;color:var(--ink)}
.design-bold .cv__media,.design-bold .cv__deco{position:absolute;z-index:-1;inset:0 0 {{ $portrait ? '44%' : '40%' }};width:auto;height:auto;border-radius:0;opacity:1;clip-path:polygon(0 0,100% 0,100% 76%,0 100%)}
.design-bold .cv__media::after,.design-bold .cv__deco::after{display:none}
.design-bold .cv__deco{background:var(--p)}
.design-bold .cv::after{content:"";position:absolute;bottom:0;inset-inline-start:0;width:48%;height:7mm;background:var(--a)}
.design-bold .cv__edition{background:var(--a);color:#fff;border:0;padding:1.5mm 4mm}
.design-bold .cv__name{font-size:{{ $portrait ? '46pt' : '40pt' }};font-weight:800;line-height:1.08;color:var(--p)}
.design-bold .cv__slogan{opacity:1;color:var(--ink);font-weight:600}
.design-bold .cv__bottom{color:var(--muted);opacity:1}
.design-bold .back{background:var(--p)}
.design-bold .back::after{content:"";position:absolute;bottom:0;inset-inline:0;height:7mm;background:var(--a)}
.design-bold .sh__n{font-size:{{ $portrait ? '64pt' : '54pt' }};line-height:.9;color:color-mix(in srgb,var(--p) 13%,#fff)}
.design-bold .sh h2{font-size:{{ $portrait ? '26pt' : '23pt' }};font-weight:800;position:relative}
.design-bold .sh__n + h2{margin-top:{{ $portrait ? '-9mm' : '-8mm' }}}
.design-bold .sh::after{width:28mm;height:2.2mm;border-radius:0}
.design-bold .lead{font-size:15pt;font-weight:600;color:var(--p);line-height:1.6}
.design-bold .card{background:var(--p);color:#fff;border-radius:0}
.design-bold .card:nth-child(3n+2){background:var(--a)}
.design-bold .card h3{color:#fff}
.design-bold .card p,.design-bold .card__meta{color:rgba(255,255,255,.84)}
.design-bold .card__index{color:#fff}
.design-bold .card__icon{background:#fff;color:var(--p);border-radius:0}
.design-bold .stat{background:var(--p);border-radius:0}
.design-bold .stat:nth-child(even){background:var(--a)}
.design-bold .stat__v{color:#fff;font-size:34pt;font-weight:800}
.design-bold .stat__l{color:rgba(255,255,255,.85)}
.design-bold .vm__card{border-radius:0}
.design-bold .vm__card:nth-child(2){background:var(--a);color:#fff}
.design-bold .vm__card:nth-child(2) .vm__label{color:#fff}
.design-bold .figure,.design-bold .banner{border-radius:0;box-shadow:4mm 4mm 0 var(--a);margin-bottom:4mm}
.design-bold .quote{border-radius:0;border-inline-start:2mm solid var(--a)}
.design-bold .chip{background:var(--p);color:#fff;border:0;border-radius:0}
.design-bold .ico{border-radius:0;background:var(--a)}
.design-bold .member__photo{border-radius:0;border:0;box-shadow:2mm 2mm 0 var(--a)}
.design-bold .toc__n{font-size:18pt;line-height:1.3;font-weight:800;color:var(--a);min-width:14mm}
.design-bold .toc li{border-bottom:.6mm solid var(--p)}
.design-bold .contact__qr,.design-bold .contact__note{border-radius:0}

/* ---------- luxury ---------- */
.design-luxury{--dk:color-mix(in srgb,var(--p) 18%,#111)}
/* Light-on-dark colours apply to the pages only, not the toolbar. */
.design-luxury .sheet{--ink:#ede7da;--muted:#a89f90;--line:color-mix(in srgb,var(--a) 24%,#2a2a2a);--tint:color-mix(in srgb,var(--p) 14%,#1c1c1c);--q-text:#ede7da;--q-surface:var(--dk);background:var(--dk);color:var(--ink)}
.design-luxury .sheet:not(.full)::before{content:"";position:absolute;inset:8mm;border:.25mm solid color-mix(in srgb,var(--a) 38%,transparent);pointer-events:none}
.design-luxury .cover,.design-luxury .back{background:var(--dk);color:var(--ink)}
.design-luxury .cover::before,.design-luxury .back::before{content:"";position:absolute;inset:9mm;border:.3mm solid color-mix(in srgb,var(--a) 75%,transparent);z-index:2;pointer-events:none}
.design-luxury .cv{align-items:center;text-align:center;padding:26mm 26mm 24mm}
.design-luxury .cv__top{justify-content:center}
.design-luxury .cv__media::after{background:linear-gradient(to top,var(--dk) 16%,color-mix(in srgb,var(--dk) 60%,transparent) 55%,color-mix(in srgb,var(--dk) 30%,transparent))}
.design-luxury .cv__deco{inset:auto;top:50%;left:50%;width:120mm;height:120mm;transform:translate(-50%,-62%);background:none;border:.3mm solid color-mix(in srgb,var(--a) 50%,transparent);opacity:1}
.design-luxury .cv__deco::after{inset:8mm;top:8mm;width:auto;height:auto;border:.3mm solid color-mix(in srgb,var(--a) 30%,transparent)}
.design-luxury .cv__edition{color:var(--a);border:0;padding:0}
.design-luxury .cv__edition::after{content:"";display:block;width:24mm;height:.3mm;margin:3mm auto 0;background:var(--a)}
.design-luxury .cv__name{color:var(--a);font-weight:600}
.design-luxury .cv__slogan{margin-inline:auto}
.design-luxury .cv__bottom{text-align:center;color:var(--a)}
.design-luxury .bk__name{color:var(--a)}
.design-luxury .sh__n{font-size:12pt;font-weight:500;color:var(--a)}
.design-luxury .sh h2{color:var(--a);font-weight:600}
.design-luxury .sh::after{height:.3mm;width:34mm}
.design-luxury .lead{color:var(--ink)}
.design-luxury .card,.design-luxury .stat,.design-luxury .quote,.design-luxury .contact__qr,.design-luxury .contact__note,.design-luxury .vm__card,.design-luxury .vm__card:nth-child(2){background:var(--tint);border:.25mm solid var(--line);border-radius:1mm;color:var(--ink)}
.design-luxury .card h3,.design-luxury .member h3,.design-luxury .news h3,.design-luxury .prose h2,.design-luxury .prose h3,.design-luxury .prose h4,.design-luxury .values__label,.design-luxury .quote__who strong,.design-luxury .stat__v{color:var(--a)}
.design-luxury .card p,.design-luxury .news p,.design-luxury .prose blockquote{color:#cfc7b8}
.design-luxury .card__icon,.design-luxury .ico{background:none;color:var(--a);border:.3mm solid var(--a);border-radius:50%}
.design-luxury .ico svg{fill:var(--a)}
.design-luxury .chip{border-color:color-mix(in srgb,var(--a) 50%,transparent)}
.design-luxury .member__photo{border-color:var(--dk);background:var(--tint);color:var(--a)}
.design-luxury .logo-box{background:#f4efe6}
.design-luxury .figure,.design-luxury .banner{border-radius:0;outline:.3mm solid color-mix(in srgb,var(--a) 60%,transparent);outline-offset:1.5mm}
.design-luxury .kv th{color:var(--muted)}

/* ---------- soft ---------- */
.design-soft{--pa:color-mix(in srgb,var(--a) 16%,#fff);--pp:color-mix(in srgb,var(--p) 9%,#fff);--blob:58% 42% 46% 54% / 47% 58% 42% 53%}
.design-soft .sheet:not(.full){background:radial-gradient(circle at 100% 0,var(--pa) 0 30mm,transparent 30.4mm),radial-gradient(circle at 0 100%,var(--pp) 0 42mm,transparent 42.4mm),#fff}
.design-soft .cover{background:color-mix(in srgb,var(--a) 9%,#fff);color:var(--ink)}
.design-soft .cv__deco{inset-inline-end:-34mm;top:-30mm;width:150mm;height:150mm;border-radius:var(--blob);background:color-mix(in srgb,var(--a) 38%,#fff);opacity:1}
.design-soft .cv__deco::after{inset-inline-end:70mm;top:150mm;width:80mm;height:80mm;border:0;border-radius:var(--blob);background:color-mix(in srgb,var(--p) 16%,#fff)}
.design-soft .cv__media{inset:auto;top:{{ $portrait ? '30mm' : '18mm' }};inset-inline-end:{{ $portrait ? '16mm' : '20mm' }};width:{{ $portrait ? '66%' : '48%' }};height:{{ $portrait ? '46%' : '62%' }};border-radius:var(--blob);z-index:0;box-shadow:0 0 0 3mm color-mix(in srgb,var(--a) 30%,#fff)}
.design-soft .cv__media::after{display:none}
.design-soft .cv__logo{box-shadow:0 2mm 6mm rgba(0,0,0,.08);border-radius:4mm}
.design-soft .cv__edition{color:var(--a);border:0;background:#fff;padding:1.5mm 5mm;border-radius:999px}
.design-soft .cv__name{color:var(--p)}
.design-soft .cv__slogan,.design-soft .cv__bottom{color:var(--muted);opacity:1}
.design-soft .back{background:color-mix(in srgb,var(--p) 8%,#fff);color:var(--ink)}
.design-soft .bk__name{color:var(--p)}
.design-soft .bk__url{background:#fff;border-radius:999px;padding:2mm 8mm}
.design-soft .sh__n{display:inline-block;font-size:12pt;padding:1mm 5mm;border-radius:999px;background:var(--pa);color:var(--a)}
.design-soft .sh h2{font-size:24pt}
.design-soft .sh::after{width:14mm;height:2mm;border-radius:0;background:radial-gradient(circle,var(--a) 0 .9mm,transparent 1mm) 0 0/4.7mm 2mm repeat-x}
.design-soft .card,.design-soft .quote,.design-soft .contact__qr,.design-soft .contact__note{background:#fff;border-radius:7mm;box-shadow:0 2mm 7mm rgba(0,0,0,.07)}
.design-soft .card__icon{border-radius:50%;background:var(--pa);color:var(--a)}
.design-soft .stat{background:var(--pa);border-radius:7mm;text-align:center}
.design-soft .vm__card{background:var(--pp);color:var(--ink);border-radius:7mm}
.design-soft .vm__card:nth-child(2){background:var(--pa)}
.design-soft .vm__label{color:var(--p)}
.design-soft .figure,.design-soft .banner{border-radius:10mm}
.design-soft .chip{background:var(--pa);border:0}
.design-soft .ico{background:var(--pa)}
.design-soft .ico svg{fill:var(--a)}
.design-soft .member__photo{border:0;box-shadow:0 0 0 1.6mm var(--pa)}
.design-soft .toc li{border:0;border-radius:999px;padding:2.4mm 5mm;margin-bottom:2mm;background:var(--pp)}
.design-soft .logo-box{border-radius:4mm}
.design-soft .news img{border-radius:5mm}

/* ---------- tech ---------- */
.design-tech{--mono:ui-monospace,"Cascadia Mono",Consolas,"SF Mono",monospace;--cut:polygon(4mm 0,100% 0,100% calc(100% - 4mm),calc(100% - 4mm) 100%,0 100%,0 4mm);--cut-s:polygon(2.5mm 0,100% 0,100% calc(100% - 2.5mm),calc(100% - 2.5mm) 100%,0 100%,0 2.5mm);--cut-l:polygon(10mm 0,100% 0,100% calc(100% - 10mm),calc(100% - 10mm) 100%,0 100%,0 10mm);--gl:color-mix(in srgb,var(--p) 7%,transparent)}
.design-tech .sheet:not(.full){background:linear-gradient(var(--gl) .2mm,transparent .2mm) 0 0/6mm 6mm,linear-gradient(90deg,var(--gl) .2mm,transparent .2mm) 0 0/6mm 6mm,#fff}
.design-tech .cover,.design-tech .back{background:linear-gradient(rgba(255,255,255,.07) .2mm,transparent .2mm) 0 0/8mm 8mm,linear-gradient(90deg,rgba(255,255,255,.07) .2mm,transparent .2mm) 0 0/8mm 8mm,var(--p)}
.design-tech .cv__media,.design-tech .cv__deco{position:absolute;z-index:0;inset:auto;top:{{ $portrait ? '40mm' : '30mm' }};inset-inline:20mm;width:auto;height:{{ $portrait ? '42%' : '36%' }};border-radius:0;clip-path:var(--cut-l);opacity:1}
.design-tech .cv__media::after,.design-tech .cv__deco::after{display:none}
.design-tech .cv__deco{background:linear-gradient(135deg,var(--a),color-mix(in srgb,var(--a) 40%,var(--p)))}
.design-tech .cv__edition,.design-tech .cv__bottom,.design-tech .bk__url,.design-tech .sh__n,.design-tech .stat__v,.design-tech .toc__n,.design-tech .card__index{font-family:var(--mono)}
.design-tech .cv__edition{border:0;padding:0}
.design-tech .cv__edition::before,.design-tech .sh__n::before{content:"// "}
.design-tech .cv__name{font-size:{{ $portrait ? '38pt' : '34pt' }}}
.design-tech .cv__bottom{align-self:flex-start;border:.3mm solid rgba(255,255,255,.4);padding:1.5mm 4mm;opacity:1}
.design-tech .sh__n{font-size:12pt;font-weight:600}
.design-tech .sh h2{color:var(--p)}
.design-tech .sh::after{width:100%;height:.35mm;border-radius:0;background:linear-gradient(90deg,var(--a) 0 22mm,color-mix(in srgb,var(--p) 14%,#fff) 22mm)}
[dir=rtl] .design-tech .sh::after{background:linear-gradient(-90deg,var(--a) 0 22mm,color-mix(in srgb,var(--p) 14%,#fff) 22mm)}
.design-tech .card,.design-tech .quote,.design-tech .contact__qr,.design-tech .contact__note,.design-tech .vm__card,.design-tech .stat{border-radius:0;clip-path:var(--cut)}
.design-tech .card{background:color-mix(in srgb,var(--p) 6%,#fff);border-top:.7mm solid var(--a)}
.design-tech .card__icon,.design-tech .ico{border-radius:0;clip-path:var(--cut-s)}
.design-tech .stat{background:var(--p)}
.design-tech .stat__v{color:var(--a)}
.design-tech .stat__l{color:rgba(255,255,255,.8)}
.design-tech .figure,.design-tech .banner{border-radius:0;clip-path:var(--cut-l)}
.design-tech .chip{border-radius:0;border-color:var(--p);font-family:var(--mono);font-size:9.5pt}
.design-tech .member__photo{border:0;box-shadow:none;border-radius:0;clip-path:polygon(25% 0,75% 0,100% 50%,75% 100%,25% 100%,0 50%)}
.design-tech .toc li{border-bottom-style:dashed}
.design-tech .toc__n{color:var(--a)}
.design-tech .logo-box{border-radius:0}
.design-tech .news img{border-radius:0;clip-path:var(--cut-s)}

/* ---------- flip book reader ---------- */
.bar__view{display:inline-flex;align-items:center;gap:7px;background:#fff;color:var(--ink);border:1px solid var(--line);border-radius:999px;padding:8px 14px;font:inherit;cursor:pointer;white-space:nowrap}
.bar__view[hidden]{display:none}
.bar__view svg{width:17px;height:17px;fill:currentColor}
.bar__view .i-pages{display:none}
.is-flip .bar__view .i-book{display:none}
.is-flip .bar__view .i-pages{display:block}
.is-flip{overflow:hidden}
.is-flip .book{display:none}
.flip{display:none}
.is-flip .flip{position:fixed;inset:0;background:radial-gradient(120% 95% at 50% 42%,color-mix(in srgb,var(--p) 8%,#f4f2ed) 0%,color-mix(in srgb,var(--p) 28%,#b9b5ad) 100%);display:flex;flex-direction:column;user-select:none;-webkit-user-select:none}
.flip__stage{flex:1;position:relative;display:flex;align-items:center;justify-content:center;min-height:0}
.flip__frame{position:relative;cursor:pointer;touch-action:pan-y}
.flip__scale{position:absolute;top:0;left:0;width:calc(var(--pw) * 2);height:var(--ph);transform-origin:0 0}
.flip__book{position:absolute;inset:0;transition:transform .7s cubic-bezier(.45,.05,.25,1)}
.leaf{position:absolute;top:0;width:var(--pw);height:var(--ph);transform-style:preserve-3d;transition:transform .9s cubic-bezier(.45,.05,.25,1)}
[dir=rtl] .leaf{left:0;transform-origin:100% 50%}
[dir=ltr] .leaf{left:var(--pw);transform-origin:0 50%}
.face{position:absolute;inset:0;overflow:hidden;background:#fff;backface-visibility:hidden;-webkit-backface-visibility:hidden;box-shadow:0 14px 34px rgba(0,0,0,.18)}
.face--back{transform:rotateY(180deg)}
.face::after{content:"";position:absolute;inset:0;pointer-events:none;z-index:5}
[dir=rtl] .face--front::after,[dir=ltr] .face--back::after{background:linear-gradient(to left,rgba(0,0,0,.16),rgba(0,0,0,.04) 3%,rgba(0,0,0,0) 9%)}
[dir=rtl] .face--back::after,[dir=ltr] .face--front::after{background:linear-gradient(to right,rgba(0,0,0,.16),rgba(0,0,0,.04) 3%,rgba(0,0,0,0) 9%)}
.face>.sheet{position:absolute;top:0;left:0;width:100%;min-height:100%;margin:0;box-shadow:none;transform-origin:0 0}
.sheet.blank{background:#fff}
/* The extra page a two-sided book may need is an end paper with the brand, not an empty sheet. */
.sheet.endpaper{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:5mm;text-align:center;background:radial-gradient(circle at 50% 50%,#fff 0 38%,transparent 38.2%),repeating-linear-gradient(45deg,color-mix(in srgb,var(--p) 6%,#fff) 0 .6mm,#fff .6mm 6mm);color:var(--muted)}
.endpaper img{height:22mm;width:auto;max-width:80mm;object-fit:contain;opacity:.9}
.endpaper strong{font-size:16pt;color:var(--p)}
.endpaper span{font-size:10.5pt;max-width:110mm}
.flip__nav{position:absolute;top:50%;z-index:2;width:46px;height:46px;margin-top:-23px;border:0;border-radius:50%;background:rgba(255,255,255,.92);color:var(--ink);box-shadow:0 4px 14px rgba(0,0,0,.15);cursor:pointer;display:flex;align-items:center;justify-content:center;transition:opacity .2s}
.flip__nav svg{width:22px;height:22px;fill:currentColor}
.flip__nav:disabled{opacity:0;pointer-events:none}
.flip__nav--l{left:14px}
.flip__nav--r{right:14px}
.flip__ctrl{display:flex;align-items:center;justify-content:center;padding:10px 16px 16px;font-size:13px;line-height:1.4}
.flip__pill{display:flex;align-items:center;gap:12px;background:rgba(255,255,255,.92);border-radius:999px;padding:7px 16px;box-shadow:0 4px 14px rgba(0,0,0,.12);width:min(560px,100%)}
/* The progress bar fills from the side the book opens on: right in Arabic, left in English. */
.flip__range{flex:1;min-width:0;height:6px;margin:0;-webkit-appearance:none;appearance:none;border-radius:999px;cursor:pointer;background:linear-gradient(to right,var(--p) var(--fill,0%),color-mix(in srgb,var(--p) 18%,#fff) var(--fill,0%))}
[dir=rtl] .flip__range{background:linear-gradient(to left,var(--p) var(--fill,0%),color-mix(in srgb,var(--p) 18%,#fff) var(--fill,0%))}
.flip__range::-webkit-slider-thumb{-webkit-appearance:none;appearance:none;width:18px;height:18px;border-radius:50%;background:var(--p);border:3px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.35)}
.flip__range::-moz-range-thumb{width:12px;height:12px;border-radius:50%;background:var(--p);border:3px solid #fff;box-shadow:0 1px 4px rgba(0,0,0,.35)}
.flip__range::-moz-range-track{background:transparent}
.flip__range:focus-visible{outline:2px solid var(--a);outline-offset:4px}
.flip__label{white-space:nowrap;color:var(--muted);font-variant-numeric:tabular-nums;min-width:64px;text-align:center;direction:ltr}
.flip__fs{border:0;background:none;padding:2px;cursor:pointer;color:var(--ink);display:flex}
.flip__fs svg{width:18px;height:18px;fill:currentColor}
@media (prefers-reduced-motion:reduce){.leaf,.flip__book{transition:none}}

/* ---------- phones ---------- */
/* A shrunken A4 page is unreadable on a phone, so on small screens the pages reflow to the screen width
   at full text size. Print, the saved PDF and the flip book (wider screens only) keep the paper layout. */
@media screen and (max-width:719px){
    .book,.book.spread{zoom:1;display:flex;padding:12px 0 32px;gap:12px}
    .sheet{width:calc(100% - 20px);min-height:0;padding:28px 20px 52px}
    .sheet.full{height:auto;min-height:0;aspect-ratio:1/1.3}
    .foot{bottom:14px;inset-inline:20px}
    .design-side .sheet:not(.full){padding-inline-start:36px}
    .design-side .sheet:not(.full)::before{width:14px}
    .design-side .sheet:not(.full)::after{inset-inline-start:14px;top:28px;width:4px;height:48px}
    .design-classic .sheet:not(.full)::before,.design-heritage .sheet:not(.full)::before,.design-luxury .sheet:not(.full)::before{inset:8px}
    .design-curves .sheet > .sec:first-child > .sh:first-child{margin:-28px -20px 24px;padding:24px 20px 18px;border-end-end-radius:40px}
    .design-curves .sheet > .sec:first-child > .sh:first-child h2{font-size:19pt}
    .design-curves .sheet.cover{aspect-ratio:auto}
    .design-curves .cv{position:relative;inset:auto}
    .design-curves .cv__top{top:36px;inset-inline-start:36px}
    .design-curves .cv__media,.design-curves .cv__deco{position:relative;inset:auto;margin:22px 22px 0;height:62vw;border-start-end-radius:84px;border-end-start-radius:84px}
    .design-curves .cv__main{position:relative;inset:auto;height:auto;margin-top:26px;padding:22px 22px 74px;border-start-end-radius:48px}
    .design-curves .cv__bottom{bottom:22px;max-width:calc(100% - 44px);overflow-wrap:anywhere}
    .sh{margin-bottom:22px}
    .sh__n{font-size:22pt}
    .sh h2{font-size:18pt}
    .lead{font-size:12pt}
    .cv{padding:26px 22px}
    .cv__logo{height:64px}
    .cv__logo.is-plate{height:84px;padding:10px 14px}
    .cv__deco{width:62vw;height:62vw;inset-inline-end:-18vw;top:-18vw}
    .cv__deco::after{inset-inline-end:28vw;top:68vw;width:34vw;height:34vw}
    .cv__name{font-size:26pt;margin:14px 0 8px}
    .cv__slogan{font-size:12.5pt}
    .cv__bottom{margin-top:20px}
    .bk{padding:28px 22px;gap:14px}
    .bk__logo{height:60px}.bk__logo.is-plate{height:80px}
    .bk__name{font-size:19pt}
    .toc--two{columns:1}
    .toc li{font-size:12.5pt;padding:12px 0}
    /* minmax(0,…) lets columns shrink below an image's natural width (Safari otherwise widens them). */
    .cols,.contact,.vm,.g2,.g3,.g3.has-img,.g4,.prose .qs-split{grid-template-columns:minmax(0,1fr)}
    .g-team{grid-template-columns:repeat(2,minmax(0,1fr))}
    .g-logos{grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
    .grid>*{min-width:0}
    /* A fixed height (not aspect-ratio) so Safari gives max-height:100% something to measure. */
    .logo-box{aspect-ratio:auto;height:76px;padding:10px}
    .logo-box img{width:auto;height:auto;max-width:100%;max-height:56px}
    .prose .qs-logos img{max-height:40px;max-width:100%}
    .g3.has-img .card p{-webkit-line-clamp:unset;display:block}
    .grid{gap:14px}
    .sec + .sec{margin-top:32px}
    .figure img{height:200px}
    .banner{height:170px;margin-bottom:20px}
    .prose .qs-hero-media img,.prose .qs-split-media img{max-height:220px}
    .prose .qs-filled{padding:18px 16px}
    .prose .qs-hero h1{font-size:17pt}
    .vm__text{font-size:12pt}
    .stat__v{font-size:24pt}
    .member__photo{width:84px;height:84px}
    .news li{grid-template-columns:84px 1fr;gap:14px}
    .kv th{width:38%}
    .kv th,.kv td{padding:10px 6px}
    .qr__code{width:110px;height:110px}
}

/* ---------- print ---------- */
@media print{
    body{background:#fff}
    .bar,.notice,.foot,.flip{display:none!important}
    .book,.book.spread{display:block!important;zoom:1!important;padding:0!important}
    .sheet{width:auto;min-height:0;margin:0;padding:0;box-shadow:none!important;overflow:visible;break-after:page}
    .sheet:last-child{break-after:auto}
    .sheet.full{page:full;width:var(--pw);height:calc(var(--ph) - .6mm);overflow:hidden}
    .design-classic .sheet:not(.full)::before{display:none}
    /* Anything reaching into the page margins makes Chrome shrink the whole PDF, so bands stay inside them. */
    .design-curves .sheet > .sec:first-child > .sh:first-child{margin:0 0 9mm;padding:8mm 9mm 7mm;border-radius:3mm;border-end-end-radius:14mm}
    .design-curves .lead{margin-inline-start:0;padding-inline-start:7mm;border-radius:3mm;border-end-end-radius:14mm}
    .design-side .sheet:not(.full){padding-inline-start:19mm;min-height:calc(var(--ph) - 35mm)}
    .design-side .sheet:not(.full)::before{width:9mm}
    .design-side .sheet:not(.full)::after{display:none}
    .design-heritage .sheet:not(.full)::before,.design-luxury .sheet:not(.full)::before{display:none}
    /* Paper colour for the margins too. */
    body.design-heritage{background:var(--paper)}
    body.design-luxury{background:var(--dk)}
    .design-soft .sheet:not(.full){background:#fff}
    @supports (-webkit-touch-callout:none){.design-curves,.design-side{--pat:none}.design-heritage{--orn:none}.design-tech .cover,.design-tech .back{background:var(--p)}.design-tech .sheet:not(.full){background:#fff}}
    a{text-decoration:none}
}
</style>
</head>
<body class="design-{{ $design }} {{ $orientation }}">
<div class="bar">
    <div class="bar__title">
        @if ($meta['logo'])<img src="{{ $meta['logo'] }}" alt="">@endif
        <strong>{{ $meta['name'] }}</strong>
    </div>
    <div class="bar__actions">
        <span class="bar__hint">{{ $t('book.pdf_hint') }}</span>
        <a class="bar__back" href="{{ $meta['url'] }}">← <span>{{ $t('book.back') }}</span></a>
        <button type="button" class="bar__view" data-view-toggle hidden>
            <svg class="i-book" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6.5C10.3 5.2 7.9 4.5 5 4.5c-1 0-2 .1-3 .3v14c1-.2 2-.3 3-.3 2.9 0 5.3.7 7 2 1.7-1.3 4.1-2 7-2 1 0 2 .1 3 .3v-14c-1-.2-2-.3-3-.3-2.9 0-5.3.7-7 2zm-1 11.6c-1.7-.8-3.7-1.1-6-1.1l-1 .1V6.6L5 6.5c2.3 0 4.4.5 6 1.5zm9-1.1-1-.1c-2.3 0-4.3.3-6 1.1V8c1.6-1 3.7-1.5 6-1.5l1 .1z"/></svg>
            <svg class="i-pages" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm0 2v16h10V4zm2 3h6v2H9zm0 4h6v2H9zm0 4h4v2H9z"/></svg>
            <span data-view-label></span>
        </button>
        <button type="button" class="bar__btn" data-pdf title="{{ $t('book.pdf_hint') }}" aria-label="{{ $t('book.pdf') }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 3h2v9.2l3.3-3.3 1.4 1.4L12 16l-5.7-5.7 1.4-1.4 3.3 3.3zM5 18h14v2H5z"/></svg>
            <span class="bar__btn-text">{{ $t('book.pdf') }}</span>
        </button>
    </div>
</div>
@if ($preview)<div class="notice">{{ $t('book.preview') }}</div>@endif

<main class="book" data-orientation="{{ $orientation }}" data-pw="{{ $pw }}" data-ph="{{ $ph }}" data-viewer="{{ $meta['viewer'] }}">
    {{-- Cover --}}
    <section class="sheet full cover solo" aria-label="{{ $meta['name'] }}">
        <div class="cv">
            <div class="cv__top">
                @if ($meta['cover_logo'])<img class="cv__logo{{ $meta['cover_logo']['plate'] ? ' is-plate' : '' }}" src="{{ $meta['cover_logo']['src'] }}" alt="{{ $meta['name'] }}">@endif
            </div>
            @if ($meta['cover'])
                <div class="cv__media" style="background-image:url(&quot;{{ $meta['cover'] }}&quot;)" role="img" aria-label=""></div>
            @else
                <div class="cv__deco" aria-hidden="true"></div>
            @endif
            <div class="cv__main">
                <span class="cv__edition">{{ $meta['edition'] }}</span>
                <h1 class="cv__name">{{ $meta['name'] }}</h1>
                @if ($meta['slogan'] !== '')<p class="cv__slogan">{{ $meta['slogan'] }}</p>@endif
            </div>
            <div class="cv__bottom">{{ $meta['host'] }}</div>
        </div>
    </section>

    @forelse ($pages as $pageSections)
        <section class="sheet section-{{ $pageSections[0]['type'] }}">
        @foreach ($pageSections as $section)
          <div class="sec sec-{{ $section['type'] }}{{ ! empty($section['keep']) ? ' is-keep' : '' }}">
            @if (! empty($section['image']) && $section['image_layout'] === 'banner')
                <img class="banner" src="{{ $section['image'] }}" alt="">
            @endif
            <header class="sh">
                @isset($section['number'])<span class="sh__n">{{ $section['number'] }}</span>@endisset
                <h2>{{ $section['title'] }}</h2>
            </header>

            @switch($section['type'])
                @case('toc')
                    <ol class="toc {{ ! $portrait && count($section['entries']) > 5 || count($section['entries']) > 12 ? 'toc--two' : '' }}">
                        @foreach ($section['entries'] as $entry)
                            <li><span class="toc__n">{{ $entry['number'] }}</span><span class="toc__t">{{ $entry['title'] }}</span></li>
                        @endforeach
                    </ol>
                    @break

                @case('about')
                @case('text')
                @case('page')
                    @php($side = ! empty($section['image']) && $section['image_layout'] === 'side')
                    <div class="{{ $side ? 'cols' : '' }}">
                        <div>
                            @if (($section['layout'] ?? 'text') === 'html')
                                <div class="prose">{!! $section['html'] !!}</div>
                            @else
                                @foreach ($section['paragraphs'] as $paragraph)
                                    <p class="{{ $loop->first ? 'lead' : '' }}">{!! nl2br(e($paragraph)) !!}</p>
                                @endforeach
                            @endif
                        </div>
                        @if ($side)
                            <figure class="figure"><img src="{{ $section['image'] }}" alt=""></figure>
                        @endif
                    </div>
                    @break

                @case('vision')
                    @if ($section['cards'] !== [])
                        <div class="vm" @if (count($section['cards']) === 1) style="grid-template-columns:1fr" @endif>
                            @foreach ($section['cards'] as $card)
                                <div class="vm__card"><div class="vm__label">{{ $card['label'] }}</div><p class="vm__text">{!! nl2br(e($card['text'])) !!}</p></div>
                            @endforeach
                        </div>
                    @endif
                    @if ($section['values'] !== [])
                        <div class="values__label">{{ $section['values_label'] }}</div>
                        <div class="chips">@foreach ($section['values'] as $value)<span class="chip">{{ $value }}</span>@endforeach</div>
                    @endif
                    @break

                @case('services')
                @case('portfolio')
                    @php($withImages = collect($section['items'])->contains(fn ($i) => ! empty($i['image']) || ! empty($i['cover'])))
                    <div class="grid g3 {{ $withImages ? 'has-img' : '' }}">
                        @foreach ($section['items'] as $item)
                            <article class="card">
                                @if (! empty($item['image']) || ! empty($item['cover']))
                                    <img class="card__img" src="{{ $item['image'] ?? $item['cover'] }}" alt="">
                                @endif
                                <div class="card__body">
                                    @if (empty($item['image']) && empty($item['cover']) && $section['type'] === 'services')
                                        @if (! empty($item['icon']))
                                            <div class="card__icon">{!! $item['icon'] !!}</div>
                                        @else
                                            <div class="card__index">{{ $profile->digits(str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT)) }}</div>
                                        @endif
                                    @endif
                                    @if (! empty($item['meta']))<div class="card__meta">{{ $item['meta'] }}</div>@endif
                                    {{-- Service pages are linked on screen; the PDF keeps plain titles. --}}
                                    @if ($section['type'] === 'services' && ! empty($item['url']) && ! $autoprint)
                                        <h3><a href="{{ $item['url'] }}" data-web-link>{{ $item['title'] }}</a></h3>
                                    @else
                                        <h3>{{ $item['title'] }}</h3>
                                    @endif
                                    @php($text = $item['text'] ?? $item['summary'] ?? '')
                                    @if ($text !== '')<p>{{ $text }}</p>@endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                    @break

                @case('stats')
                    @if ($section['intro'] !== '')<p class="lead">{{ $section['intro'] }}</p>@endif
                    <div class="grid g4">
                        @foreach ($section['items'] as $item)
                            <div class="stat"><bdi class="stat__v">{{ $profile->digits($item['value']) }}</bdi><span class="stat__l">{{ $item['label'] }}</span></div>
                        @endforeach
                    </div>
                    @break

                @case('testimonials')
                    <div class="grid g2">
                        @foreach ($section['items'] as $item)
                            <figure class="quote" style="margin:0">
                                <p>{{ $item['quote'] }}</p>
                                <figcaption class="quote__who">
                                    @if ($item['photo'])<img src="{{ $item['photo'] }}" alt="">@endif
                                    <span>
                                        <strong>{{ $item['name'] }}</strong>
                                        @if ($item['role'] !== ''){{ $item['role'] }}@endif
                                        @if ($item['rating'] > 0)<span class="stars" aria-label="{{ $item['rating'] }}/5">{{ str_repeat('★', min(5, $item['rating'])) }}{{ str_repeat('☆', max(0, 5 - $item['rating'])) }}</span>@endif
                                    </span>
                                </figcaption>
                            </figure>
                        @endforeach
                    </div>
                    @break

                @case('clients')
                    <div class="grid g-logos">
                        @foreach ($section['items'] as $item)
                            <div class="logo-box"><img src="{{ $item['image'] }}" alt="{{ $item['name'] }}"></div>
                        @endforeach
                    </div>
                    @break

                @case('team')
                    <div class="grid g-team">
                        @foreach ($section['items'] as $item)
                            <div class="member">
                                @if ($item['photo'])
                                    <img class="member__photo" src="{{ $item['photo'] }}" alt="{{ $item['name'] }}">
                                @else
                                    <div class="member__photo" aria-hidden="true">{{ $item['initials'] }}</div>
                                @endif
                                <h3>{{ $item['name'] }}</h3>
                                @if ($item['role'] !== '')<div class="member__role">{{ $item['role'] }}</div>@endif
                                @if ($item['bio'] !== '')<p>{{ $item['bio'] }}</p>@endif
                            </div>
                        @endforeach
                    </div>
                    @break

                @case('posts')
                    <ul class="news">
                        @foreach ($section['items'] as $item)
                            <li>
                                @if ($item['image'])<img src="{{ $item['image'] }}" alt="">@else<span></span>@endif
                                <div>
                                    @if ($item['date'])<time>{{ $item['date'] }}</time>@endif
                                    <h3>{{ $item['title'] }}</h3>
                                    @if ($item['text'] !== '')<p>{{ $item['text'] }}</p>@endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    @break

                @case('legal')
                    <table class="kv">
                        @foreach ($section['items'] as $item)
                            <tr><th>{{ $item['label'] }}</th><td>@if ($item['ltr'])<bdi dir="ltr">{{ $item['value'] }}</bdi>@else{{ $item['value'] }}@endif</td></tr>
                        @endforeach
                    </table>
                    @break

                @case('contact')
                    <div class="contact">
                        <ul class="contact__list">
                            @foreach ($section['items'] as $item)
                                <li>
                                    <span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$item['icon']] ?? '' !!}</svg></span>
                                    <span>
                                        <span class="contact__label">{{ $item['label'] }}</span>
                                        @if ($item['url'])
                                            <a class="contact__value" href="{{ $item['url'] }}">@if ($item['ltr'])<bdi dir="ltr">{{ $item['value'] }}</bdi>@else{{ $item['value'] }}@endif</a>
                                        @else
                                            <span class="contact__value">{{ $item['value'] }}</span>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                        @if ($section['qr'] !== '')
                            <div class="contact__qr"><div class="qr"><div class="qr__code">{!! $section['qr'] !!}</div>{{ $t('book.scan') }}</div></div>
                        @endif
                    </div>
                    @if ($section['note'] !== '')<div class="contact__note">{!! nl2br(e($section['note'])) !!}</div>@endif
                    @break
            @endswitch

          </div>
        @endforeach
            <div class="foot"><span>{{ $meta['name'] }}</span><span>{{ $pageSections[0]['number'] ?? '' }}</span></div>
        </section>
    @empty
        <section class="sheet"><p class="lead" style="margin-top:40mm;text-align:center;color:var(--muted)">{{ $t('book.empty') }}</p></section>
    @endforelse

    @if ($meta['back_cover'])
        <section class="sheet full back solo" aria-label="{{ $meta['name'] }}">
            <div class="bk">
                @if ($meta['back_logo'])<img class="bk__logo{{ $meta['back_logo']['plate'] ? ' is-plate' : '' }}" src="{{ $meta['back_logo']['src'] }}" alt="{{ $meta['name'] }}">@endif
                <h2 class="bk__name">{{ $meta['name'] }}</h2>
                @if ($meta['slogan'] !== '')<p class="bk__slogan">{{ $meta['slogan'] }}</p>@endif
                @if ($meta['qr'] !== '')
                    <div class="qr"><div class="qr__code">{!! $meta['qr'] !!}</div></div>
                @endif
                <div class="bk__url">{{ $meta['host'] }}</div>
            </div>
        </section>
    @endif
</main>
<template id="qcp-endpaper">
    @if ($meta['logo'])<img src="{{ $meta['logo'] }}" alt="">@endif
    <strong>{{ $meta['name'] }}</strong>
    @if ($meta['slogan'] !== '')<span>{{ $meta['slogan'] }}</span>@endif
</template>

@if ($pdfFrame)<script nonce="{{ \App\Core\Security\Csp::nonce() }}" src="{{ route('qalam-company-profile.capture') }}?v=4.7.0"></script>@endif
<script nonce="{{ \App\Core\Security\Csp::nonce() }}">
(function () {
    var book = document.querySelector('.book');
    var mm = 96 / 25.4;
    var page = parseFloat(book.dataset.pw) * mm;
    var portrait = book.dataset.orientation === 'portrait';

    function fit() {
        var avail = document.documentElement.clientWidth - 32;
        var spread = portrait && avail >= 1100;
        book.classList.toggle('spread', spread);
        var zoom = Math.min(1, avail / (spread ? page * 2 : page));
        document.documentElement.style.setProperty('--zoom', zoom.toFixed(4));
    }

    fit();
    window.addEventListener('resize', fit);
    window.addEventListener('afterprint', fit);

    // ---------- flip book reader ----------
    var L10N = @json($reader);
    var rtl = document.documentElement.dir === 'rtl';
    var pageW = page, pageH = parseFloat(book.dataset.ph) * mm;
    var toggle = document.querySelector('[data-view-toggle]');
    var toggleLabel = toggle.querySelector('[data-view-label]');
    var flip = null, frame, scaler, spine, range, label, btnL, btnR, sheets = [], pages = [], leaves = [];
    var cur = 0, total = 0, last = 0, count = 0, seq = 0, mode = 'pages';
    var wanted = book.dataset.viewer === 'book' && {{ $autoprint || $pdfFrame ? 'false' : 'true' }};
    // Page numbers follow the site's numerals setting, like the printed page numbers.
    var arabicDigits = {{ $meta['numerals'] === 'arabic' ? 'true' : 'false' }};
    var num = function (n) { return arabicDigits ? String(n).replace(/\d/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.charAt(+d); }) : String(n); };
    var chevron = function (d) { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + (d === 'l' ? 'M15.4 7.4 14 6l-6 6 6 6 1.4-1.4L10.8 12z' : 'M8.6 16.6 10 18l6-6-6-6-1.4 1.4 4.6 4.6z') + '"/></svg>'; };

    function canFlip() { return window.innerWidth >= 720 && (window.innerWidth - 128) / (pageW * 2) >= 0.34; }

    function build() {
        sheets = Array.prototype.slice.call(book.children).filter(function (el) { return el.classList.contains('sheet'); });
        pages = sheets.slice();
        var atEnd = false;
        if (pages.length % 2) {
            // Every leaf has two sides; an end paper keeps the back cover on the outside.
            var blank = document.createElement('section');
            blank.className = 'sheet blank endpaper';
            blank.setAttribute('aria-hidden', 'true');
            var paper = document.getElementById('qcp-endpaper');
            if (paper) blank.appendChild(paper.content.cloneNode(true));
            atEnd = !pages[pages.length - 1].classList.contains('back');
            pages.splice(atEnd ? pages.length : pages.length - 1, 0, blank);
        }
        total = pages.length / 2;
        count = sheets.length;
        // Without a back cover the book stops at its last spread rather than turning to an empty page.
        last = atEnd ? total - 1 : total;

        flip = document.createElement('div');
        flip.className = 'flip';
        flip.innerHTML = '<div class="flip__stage"><button type="button" class="flip__nav flip__nav--l">' + chevron('l') + '</button>'
            + '<div class="flip__frame"><div class="flip__scale"><div class="flip__book"></div></div></div>'
            + '<button type="button" class="flip__nav flip__nav--r">' + chevron('r') + '</button></div>'
            + '<div class="flip__ctrl"><div class="flip__pill"><input type="range" class="flip__range" min="0" step="1" aria-label="' + L10N.page + '">'
            + '<span class="flip__label" aria-live="polite"></span>'
            + (document.fullscreenEnabled ? '<button type="button" class="flip__fs" title="' + L10N.fullscreen + '" aria-label="' + L10N.fullscreen + '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h6v2H6v4H4zm10 0h6v6h-2V6h-4zM4 14h2v4h4v2H4zm14 0h2v6h-6v-2h4z"/></svg></button>' : '')
            + '</div></div>';
        frame = flip.querySelector('.flip__frame');
        scaler = flip.querySelector('.flip__scale');
        spine = flip.querySelector('.flip__book');
        range = flip.querySelector('.flip__range');
        label = flip.querySelector('.flip__label');
        btnL = flip.querySelector('.flip__nav--l');
        btnR = flip.querySelector('.flip__nav--r');
        // Right-to-left books turn their pages towards the right.
        btnL.setAttribute('aria-label', rtl ? L10N.next : L10N.prev);
        btnR.setAttribute('aria-label', rtl ? L10N.prev : L10N.next);
        // The slider itself is always left-to-right; for an Arabic book its value is mirrored so it
        // starts on the right, moves left as pages turn, and its arrow keys match the page arrows.
        range.dir = 'ltr';
        range.max = last;

        for (var i = 0; i < total; i++) {
            var leaf = document.createElement('div');
            leaf.className = 'leaf';
            leaf.innerHTML = '<div class="face face--front"></div><div class="face face--back"></div>';
            spine.appendChild(leaf);
            var entry = { el: leaf, front: leaf.firstChild, back: leaf.lastChild, sides: [pages[2 * i], pages[2 * i + 1]], turned: false, moving: false };
            leaves.push(entry);
            leaf.addEventListener('transitionend', (function (l) { return function (e) { if (e.target === l.el) { l.moving = false; stack(); } }; })(entry));
        }

        btnL.addEventListener('click', function (e) { e.stopPropagation(); step(rtl ? 1 : -1); });
        btnR.addEventListener('click', function (e) { e.stopPropagation(); step(rtl ? -1 : 1); });
        range.addEventListener('input', function () { var n = rtl ? last - range.value : +range.value; go(n, Math.abs(n - cur) === 1); });
        frame.addEventListener('click', function (e) {
            if (e.target.closest('a,button,input')) return;
            if (cur === 0) return step(1);
            if (cur === last) return step(-1);
            var r = frame.getBoundingClientRect();
            var left = e.clientX < r.left + r.width / 2;
            step(left === rtl ? 1 : -1);
        });
        var x0 = null;
        frame.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
        frame.addEventListener('touchend', function (e) {
            if (x0 === null) return;
            var dx = e.changedTouches[0].clientX - x0;
            x0 = null;
            if (Math.abs(dx) > 40) step((dx > 0) === rtl ? 1 : -1);
        });
        var fs = flip.querySelector('.flip__fs');
        if (fs) fs.addEventListener('click', function () { document.fullscreenElement ? document.exitFullscreen() : flip.requestFullscreen(); });
        document.addEventListener('fullscreenchange', function () { if (mode === 'flip') size(); });
        document.addEventListener('keydown', function (e) {
            if (mode !== 'flip' || (e.target.closest && e.target.closest('input,textarea'))) return;
            var k = e.key;
            if (k === 'ArrowLeft') step(rtl ? 1 : -1);
            else if (k === 'ArrowRight') step(rtl ? -1 : 1);
            else if (k === 'PageDown' || k === ' ') step(1);
            else if (k === 'PageUp') step(-1);
            else if (k === 'Home') go(0, false);
            else if (k === 'End') go(last, false);
            else return;
            e.preventDefault();
        });
        document.body.appendChild(flip);

        cur = fromHash();
        window.addEventListener('hashchange', function () { if (mode === 'flip') go(fromHash(), true); });
    }

    function fromHash() {
        var m = /p=(\d+)/.exec(location.hash);
        return m ? Math.max(0, Math.min(last, Math.ceil((parseInt(m[1], 10) - 1) / 2))) : cur;
    }

    // Shrinks a page whose content is taller than the sheet so the whole page shows.
    function fitSheet(s) {
        s.style.width = s.style.minHeight = s.style.transform = '';
        var k = 1;
        for (var i = 0; i < 8; i++) {
            var h = s.offsetHeight;
            if (h * k <= pageH + 1) break;
            k = 0.98 * pageH / h;
            s.style.width = (pageW / k) + 'px';
            s.style.minHeight = (pageH / k) + 'px';
        }
        if (k < 1) s.style.transform = 'scale(' + k + ')';
    }

    function size() {
        var notice = document.querySelector('.notice');
        var top = document.fullscreenElement ? 0 : document.querySelector('.bar').offsetHeight + (notice ? notice.offsetHeight : 0);
        flip.style.top = top + 'px';
        var availW = window.innerWidth - 128;
        var availH = window.innerHeight - top - flip.querySelector('.flip__ctrl').offsetHeight - 28;
        var s = Math.max(0.2, Math.min(availW / (pageW * 2), availH / pageH, 1.6));
        frame.style.width = (pageW * 2 * s) + 'px';
        frame.style.height = (pageH * s) + 'px';
        scaler.style.transform = 'scale(' + s + ')';
    }

    function stack() {
        leaves.forEach(function (l, i) { if (!l.moving) l.el.style.zIndex = l.turned ? i + 1 : total - i; });
    }

    function go(n, animate) {
        n = Math.max(0, Math.min(last, n));
        leaves.forEach(function (l, i) {
            var turned = i < n;
            l.el.style.transition = animate ? '' : 'none';
            if (animate && turned !== l.turned) { l.moving = true; l.el.style.zIndex = 1000 + (++seq); }
            if (!animate) l.moving = false;
            l.turned = turned;
            l.el.style.transform = 'perspective(3000px) rotateY(' + (turned ? (rtl ? 180 : -180) : 0) + 'deg)';
        });
        cur = n;
        stack();
        // A closed book shows only its cover (or back cover), so centre that single page.
        var side = cur === 0 ? 1 : cur === total ? -1 : 0;
        spine.style.transition = animate ? '' : 'none';
        spine.style.transform = 'translateX(' + (side * (rtl ? 1 : -1) * pageW / 2) + 'px)';
        range.value = rtl ? last - cur : cur;
        range.style.setProperty('--fill', (last ? cur / last * 100 : 0) + '%');
        range.setAttribute('aria-valuetext', num(cur === 0 ? 1 : Math.min(cur * 2, count)) + ' / ' + num(count));
        var first = cur === 0 ? 1 : cur * 2, second = cur > 0 && cur < total ? cur * 2 + 1 : 0;
        if (second > count) second = 0;
        if (first > count) first = count;
        label.textContent = (second ? (rtl ? num(second) + '–' + num(first) : num(first) + '–' + num(second)) : num(first)) + ' / ' + num(count);
        btnL.disabled = rtl ? cur === last : cur === 0;
        btnR.disabled = rtl ? cur === 0 : cur === last;
        if (history.replaceState) history.replaceState(null, '', '#p=' + first);
    }

    function step(d) { go(cur + d, true); }

    function enterFlip() {
        if (!flip) build();
        leaves.forEach(function (l) { l.front.appendChild(l.sides[0]); l.back.appendChild(l.sides[1]); });
        document.body.classList.add('is-flip');
        mode = 'flip';
        size();
        pages.forEach(fitSheet);
        go(cur, false);
        syncToggle();
    }

    function enterPages() {
        sheets.forEach(function (s) { s.style.width = s.style.minHeight = s.style.transform = ''; book.appendChild(s); });
        document.body.classList.remove('is-flip');
        mode = 'pages';
        fit();
        syncToggle();
    }

    function syncToggle() {
        toggle.hidden = !canFlip();
        toggleLabel.textContent = mode === 'flip' ? L10N.pages : L10N.book;
    }

    toggle.addEventListener('click', function () {
        wanted = mode !== 'flip';
        if (wanted) { enterFlip(); } else { enterPages(); if (history.replaceState) history.replaceState(null, '', location.pathname + location.search); }
    });
    window.addEventListener('resize', function () {
        if (wanted && canFlip() !== (mode === 'flip')) { if (canFlip()) enterFlip(); else enterPages(); }
        else if (mode === 'flip') size();
        syncToggle();
    });
    // Card titles link to the service pages on screen only; a printed or saved PDF gets plain titles.
    window.addEventListener('beforeprint', function () {
        document.querySelectorAll('a[data-web-link][href]').forEach(function (a) { a.setAttribute('data-href', a.getAttribute('href')); a.removeAttribute('href'); });
    });
    window.addEventListener('afterprint', function () {
        document.querySelectorAll('a[data-web-link][data-href]').forEach(function (a) { a.setAttribute('href', a.getAttribute('data-href')); a.removeAttribute('data-href'); });
    });
    window.addEventListener('beforeprint', function () {
        if (mode === 'flip') { enterPages(); mode = 'print'; }
        book.classList.remove('spread');
        document.documentElement.style.setProperty('--zoom', '1');
    });
    window.addEventListener('afterprint', function () { if (mode === 'print') enterFlip(); });
    window.addEventListener('load', function () { if (mode === 'flip') pages.forEach(fitSheet); });
    if (document.fonts) document.fonts.ready.then(function () { if (mode === 'flip') pages.forEach(fitSheet); });

    if (wanted && canFlip()) enterFlip(); else syncToggle();

    @if ($pdfFrame)
    var cut = function (sheet, h) {
        if (h <= pageH + 2) return [[0, Math.min(h, pageH)]];
        var base = sheet.getBoundingClientRect().top, top = 20 * mm, bottom = 24 * mm;
        var box = function (el) {
            var r = el.getBoundingClientRect(), cs = getComputedStyle(el), out = cs.outlineStyle !== 'none' ? (parseFloat(cs.outlineWidth) || 0) + Math.max(0, parseFloat(cs.outlineOffset) || 0) + 2 : 0;
            return [r.top - base - out, r.bottom - base + out];
        };
        var whole = Array.prototype.map.call(sheet.querySelectorAll('.card,.quote,.member,.stat,.vm__card,.logo-box,.contact__qr,.contact__note,figure,img,li,tr,.grid>*'), box);
        var marks = Array.prototype.map.call(sheet.querySelectorAll('.sec,.sh,p,li,tr,h2,h3,h4,figure,.card,.quote,.member,.stat,.grid>*,.prose>*'), function (el) { return box(el)[0]; }).filter(function (m) {
            return !whole.some(function (b) { return m > b[0] + 1 && m < b[1] - 1; });
        });
        var parts = [], y = 0, room = pageH;
        while (h - y > room) {
            var limit = y + room - bottom, at = 0;
            marks.forEach(function (m) { if (m > y + 40 && m <= limit && m > at) at = m; });
            if (!at) at = limit;
            parts.push([y, at]);
            y = at;
            room = pageH - top;
        }
        parts.push([y, h]);
        return parts;
    };
    var jpeg = function (canvas) {
        return new Promise(function (resolve, reject) {
            canvas.toBlob(function (blob) {
                if (!blob) return reject(new Error('jpeg'));
                blob.arrayBuffer().then(function (buf) { resolve({ bytes: new Uint8Array(buf), w: canvas.width, h: canvas.height }); canvas.width = canvas.height = 0; }, reject);
            }, 'image/jpeg', 0.9);
        });
    };
    var shoot = function (sheet) {
        var h = sheet.offsetHeight, s = Math.min(2, Math.sqrt(16e6 / (pageW * h)));
        return window.modernScreenshot.domToCanvas(sheet, { scale: s }).then(function (src) {
            var W = src.width, H = Math.round(pageH * s), bg = getComputedStyle(sheet).backgroundColor;
            if (!bg || /^(transparent|rgba\(0, 0, 0, 0\))$/.test(bg)) bg = '#ffffff';
            var parts = cut(sheet, h), out = [];
            var next = function (i) {
                if (i >= parts.length) { src.width = src.height = 0; return out; }
                var c = document.createElement('canvas'), x;
                c.width = W; c.height = H;
                x = c.getContext('2d');
                x.fillStyle = '#ffffff';
                x.fillStyle = bg;
                x.fillRect(0, 0, W, H);
                var off = i ? Math.round(20 * mm * s) : 0, sy = Math.round(parts[i][0] * s), sh = Math.min(Math.round((parts[i][1] - parts[i][0]) * s), H - off, src.height - sy);
                if (sh > 0) x.drawImage(src, 0, sy, W, sh, 0, off, W, sh);
                return jpeg(c).then(function (p) { out.push(p); return next(i + 1); });
            };
            return next(0);
        });
    };
    var pdf = function (pages) {
        var enc = new TextEncoder(), chunks = [], len = 0, offs = [];
        var put = function (x) { var b = typeof x === 'string' ? enc.encode(x) : x; chunks.push(b); len += b.length; };
        var obj = function (n, body) { offs[n] = len; put(n + ' 0 obj\n'); body(); put('\nendobj\n'); };
        var W = (parseFloat(book.dataset.pw) * 72 / 25.4).toFixed(2), H = (parseFloat(book.dataset.ph) * 72 / 25.4).toFixed(2);
        var title = 'FEFF', name = @json($meta['name']);
        for (var k = 0; k < name.length; k++) title += ('000' + name.charCodeAt(k).toString(16)).slice(-4);
        put('%PDF-1.4\n');
        put(new Uint8Array([37, 226, 227, 207, 211, 10]));
        var kids = pages.map(function (p, i) { return (4 + i * 3) + ' 0 R'; });
        obj(1, function () { put('<</Type/Catalog/Pages 2 0 R>>'); });
        obj(2, function () { put('<</Type/Pages/Count ' + pages.length + '/Kids[' + kids.join(' ') + ']>>'); });
        obj(3, function () { put('<</Title<' + title.toUpperCase() + '>/Producer(Qalam)>>'); });
        pages.forEach(function (p, i) {
            var o = 4 + i * 3, draw = 'q ' + W + ' 0 0 ' + H + ' 0 0 cm /I0 Do Q';
            obj(o, function () { put('<</Type/Page/Parent 2 0 R/MediaBox[0 0 ' + W + ' ' + H + ']/Resources<</XObject<</I0 ' + (o + 1) + ' 0 R>>>>/Contents ' + (o + 2) + ' 0 R>>'); });
            obj(o + 1, function () { put('<</Type/XObject/Subtype/Image/Width ' + p.w + '/Height ' + p.h + '/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/DCTDecode/Length ' + p.bytes.length + '>>\nstream\n'); put(p.bytes); put('\nendstream'); });
            obj(o + 2, function () { put('<</Length ' + draw.length + '>>\nstream\n' + draw + '\nendstream'); });
        });
        var xref = len, size = 4 + pages.length * 3;
        put('xref\n0 ' + size + '\n0000000000 65535 f \n');
        for (var n = 1; n < size; n++) put(('000000000' + offs[n]).slice(-10) + ' 00000 n \n');
        put('trailer\n<</Size ' + size + '/Root 1 0 R/Info 3 0 R>>\nstartxref\n' + xref + '\n%%EOF\n');
        return new Blob(chunks, { type: 'application/pdf' });
    };
    window.qcpPdf = function (progress) {
        document.querySelectorAll('img[loading]').forEach(function (img) { img.loading = 'eager'; });
        var images = Array.prototype.map.call(document.images, function (img) { return img.complete ? null : new Promise(function (done) { img.addEventListener('load', done); img.addEventListener('error', done); }); });
        var list = Array.prototype.filter.call(book.children, function (el) { return el.classList.contains('sheet'); }), pages = [];
        return Promise.all(images).then(function () { return document.fonts ? document.fonts.ready : null; }).then(function () {
            var step = function (i) {
                if (i >= list.length) return pdf(pages);
                progress(i + 1, list.length);
                return shoot(list[i]).then(function (shots) { pages.push.apply(pages, shots); return step(i + 1); });
            };
            return step(0);
        });
    };
    @else
    var pdfBtn = document.querySelector('[data-pdf]'), pdfText = pdfBtn.querySelector('.bar__btn-text'), pdfBusy = false;
    var savePdf = function () {
        if (pdfBusy) return;
        pdfBusy = true;
        var label = pdfText.textContent, frame = document.createElement('iframe'), url = new URL(location.href);
        var finish = function () { if (frame.parentNode) frame.parentNode.removeChild(frame); pdfBusy = false; pdfBtn.removeAttribute('aria-busy'); pdfText.textContent = label; };
        pdfBtn.setAttribute('aria-busy', 'true');
        pdfText.textContent = L10N.making;
        url.hash = '';
        url.searchParams.delete('print');
        url.searchParams.set('pdf', '1');
        frame.className = 'pdf-frame';
        frame.setAttribute('aria-hidden', 'true');
        frame.tabIndex = -1;
        frame.style.width = Math.ceil(pageW + 64) + 'px';
        frame.style.height = Math.ceil(pageH) + 'px';
        frame.addEventListener('load', function () {
            var w = frame.contentWindow;
            if (!w || !w.qcpPdf) { finish(); window.print(); return; }
            w.qcpPdf(function (i, n) { pdfText.textContent = L10N.making + ' ' + num(i) + '/' + num(n); }).then(function (blob) {
                var a = document.createElement('a'), href = URL.createObjectURL(blob);
                a.href = href;
                a.download = @json($pdfName);
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                setTimeout(function () { URL.revokeObjectURL(href); }, 60000);
                finish();
            }, function () { finish(); window.print(); });
        });
        frame.src = url.toString();
        document.body.appendChild(frame);
    };
    pdfBtn.addEventListener('click', savePdf);
    @if ($autoprint)
    window.addEventListener('load', savePdf);
    @endif
    @endif
})();
</script>
</body>
</html>
