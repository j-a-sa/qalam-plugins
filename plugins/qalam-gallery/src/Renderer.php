<?php

namespace QalamGallery;

use QalamGallery\Models\Gallery;

class Renderer
{
    public const PLACEHOLDER = '/<div[^>]*data-qalam-gallery="(grid|slider)"[^>]*data-id="(\d+)"[^>]*data-columns="(\d)"[^>]*><\/div>/';

    public function expand(string $html): string
    {
        if (str_contains($html, 'data-qalam-gallery=')) {
            $html = $this->galleries($html);
        }

        return $html.(str_contains($html, 'class="qalam-before-after"') ? self::beforeAfter() : '').(str_contains($html, 'class="qalam-yt"') ? self::youtube() : '');
    }

    private function galleries(string $html): string
    {
        $html = (string) preg_replace_callback(self::PLACEHOLDER, function (array $m) {
            $gallery = Gallery::query()->find((int) $m[2]);

            if (! $gallery || $gallery->items() === []) {
                return '';
            }

            return $m[1] === 'slider' ? $this->slider($gallery) : $this->grid($gallery, (int) $m[3]);
        }, $html);

        return $html.(str_contains($html, 'qalam-gallery-grid') ? self::responsive().self::lightbox() : '');
    }

    /** Fewer columns on small screens: at most 3 on tablets and 2 on phones. */
    public static function responsive(): string
    {
        return '<style>.qalam-gallery-grid img{transition:transform .3s}.qalam-gallery-grid a:hover img,.qalam-gallery-grid a:focus-visible img{transform:scale(1.05)}'
            .'@media (max-width:768px){.qalam-gallery-grid.qg-c4,.qalam-gallery-grid.qg-c5,.qalam-gallery-grid.qg-c6{grid-template-columns:repeat(3,minmax(0,1fr))!important}}'
            .'@media (max-width:480px){.qalam-gallery-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}}</style>';
    }

    public function grid(Gallery $gallery, int $columns): string
    {
        $columns = max(2, min(6, $columns));
        $out = '<div class="qalam-gallery-grid qg-c'.$columns.'" style="display:grid;grid-template-columns:repeat('.$columns.',minmax(0,1fr));gap:.5rem;margin:1.5rem 0">';

        foreach ($gallery->items() as $item) {
            $out .= '<a href="'.e($item['url']).'" data-qalam-lightbox="g'.$gallery->id.'" data-caption="'.e($item['caption']).'" style="display:block;aspect-ratio:1;overflow:hidden;border-radius:.6rem"><img src="'.e($item['url']).'" alt="'.e($item['caption']).'" loading="lazy" style="width:100%;height:100%;object-fit:cover"></a>';
        }

        return $out.'</div>';
    }

    public function slider(Gallery $gallery): string
    {
        $id = 'qs'.$gallery->id.substr(md5(uniqid('', true)), 0, 5);
        $out = '<div class="qalam-slider" id="'.$id.'" style="position:relative;margin:1.5rem 0"><div class="qs-track" style="display:flex;overflow-x:auto;scroll-snap-type:x mandatory;scroll-behavior:smooth;border-radius:.8rem;scrollbar-width:none">';

        foreach ($gallery->items() as $item) {
            $out .= '<figure style="flex:0 0 100%;scroll-snap-align:center;margin:0;position:relative"><img src="'.e($item['url']).'" alt="'.e($item['caption']).'" loading="lazy" style="width:100%;aspect-ratio:16/9;object-fit:cover;display:block">'.($item['caption'] !== '' ? '<figcaption style="position:absolute;inset-inline:0;bottom:0;padding:.75rem 1rem;background:linear-gradient(transparent,rgba(0,0,0,.6));color:#fff">'.e($item['caption']).'</figcaption>' : '').'</figure>';
        }

        $button = 'position:absolute;top:50%;transform:translateY(-50%);width:42px;height:42px;border-radius:50%;border:0;background:rgba(255,255,255,.9);cursor:pointer;font-size:1.3rem;box-shadow:0 2px 8px rgba(0,0,0,.2)';

        return $out.'</div><button type="button" data-dir="-1" aria-label="‹" style="'.$button.';inset-inline-start:10px">‹</button><button type="button" data-dir="1" aria-label="›" style="'.$button.';inset-inline-end:10px">›</button>'
            .'<script nonce="'.e(\App\Core\Security\Csp::nonce()).'">(function(){var r=document.getElementById("'.$id.'"),t=r.querySelector(".qs-track"),rtl=getComputedStyle(r).direction==="rtl";r.querySelectorAll("button").forEach(function(b){b.addEventListener("click",function(){var d=+b.dataset.dir*(rtl?-1:1);t.scrollBy({left:d*t.clientWidth,behavior:"smooth"})})});})();</script></div>';
    }

    /** Drags the before/after divider: one script for every slider on the page, with this request's nonce. */
    public static function beforeAfter(): string
    {
        return '<script nonce="'.e(\App\Core\Security\Csp::nonce()).'">(function(){if(window.qalamBeforeAfter)return;window.qalamBeforeAfter=1;function init(){document.querySelectorAll(".qalam-before-after").forEach(function(r){if(r.dataset.ready)return;r.dataset.ready=1;var b=r.querySelector(".qba-before"),bi=b&&b.querySelector("img"),i=r.querySelector("input");if(!bi||!i)return;function fit(){bi.style.width=r.clientWidth+"px";}fit();window.addEventListener("resize",fit);i.addEventListener("input",function(){b.style.width=i.value+"%";});});}if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",init);else init();})();</script>';
    }

    /** Loads a YouTube player in place of its preview on click, Enter or Space. One delegated script, with this request's nonce. */
    public static function youtube(): string
    {
        return '<script nonce="'.e(\App\Core\Security\Csp::nonce()).'">(function(){if(window.qalamYouTube)return;window.qalamYouTube=1;function play(v){if(v.dataset.playing||!/^[A-Za-z0-9_-]{11}$/.test(v.dataset.yt||""))return;v.dataset.playing=1;var f=document.createElement("iframe");f.src="https://www.youtube-nocookie.com/embed/"+v.dataset.yt+"?autoplay=1";f.title=v.dataset.title||"";f.allow="autoplay; encrypted-media; picture-in-picture";f.allowFullscreen=true;f.style.cssText="position:absolute;inset:0;width:100%;height:100%;border:0";v.replaceChildren(f);v.removeAttribute("role");v.removeAttribute("tabindex");v.removeAttribute("aria-label");v.style.cursor="";f.focus();}document.addEventListener("click",function(e){var v=e.target.closest&&e.target.closest(".qalam-yt");if(v)play(v);});document.addEventListener("keydown",function(e){if(e.key!=="Enter"&&e.key!==" ")return;var v=e.target.closest&&e.target.closest(".qalam-yt");if(v&&e.target===v){e.preventDefault();play(v);}});})();</script>';
    }

    public static function lightbox(): string
    {
        return '<script nonce="'.e(\App\Core\Security\Csp::nonce()).'">(function(){if(window.qalamLightbox)return;window.qalamLightbox=1;var box,img,cap,list=[],i=0;function show(){img.src=list[i].href;cap.textContent=list[i].dataset.caption||"";}function close(){box.style.display="none";}document.addEventListener("click",function(e){var a=e.target.closest("[data-qalam-lightbox]");if(!a)return;e.preventDefault();if(!box){box=document.createElement("div");box.style.cssText="position:fixed;inset:0;background:rgba(0,0,0,.92);display:flex;flex-direction:column;align-items:center;justify-content:center;z-index:9999;padding:2rem";box.innerHTML=\'<img style="max-width:100%;max-height:82vh;border-radius:8px"><p style="color:#fff;margin-top:1rem"></p><button type="button" aria-label="×" style="position:absolute;top:16px;inset-inline-end:20px;background:none;border:0;color:#fff;font-size:2rem;cursor:pointer">×</button>\';document.body.appendChild(box);img=box.querySelector("img");cap=box.querySelector("p");box.addEventListener("click",function(ev){if(ev.target===box||ev.target.tagName==="BUTTON")close();else if(ev.target===img){i=(i+1)%list.length;show();}});document.addEventListener("keydown",function(ev){if(box.style.display==="none")return;if(ev.key==="Escape")close();if(ev.key==="ArrowLeft"||ev.key==="ArrowRight"){i=(i+(ev.key==="ArrowRight"?1:-1)+list.length)%list.length;show();}});}list=[].slice.call(document.querySelectorAll(\'[data-qalam-lightbox="\'+a.dataset.qalamLightbox+\'"]\'));i=list.indexOf(a);show();box.style.display="flex";});})();</script>';
    }
}
