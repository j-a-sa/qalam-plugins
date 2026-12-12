<?php

namespace QalamTestimonials;

use QalamTestimonials\Models\Logo;
use QalamTestimonials\Models\Testimonial;

class Renderer
{
    public const PLACEHOLDER = '/<div[^>]*data-qalam-testimonials="(reviews|logos)"([^>]*)><\/div>/u';

    /** Request attribute listing the blocks shown on this page ("reviews", "logos"). */
    private const USED = 'qalam-testimonials.used';

    /**
     * Styles per block. They go into <head> through the head.tags filter (never into the content),
     * once per page and only for the blocks the page actually shows.
     */
    public const CSS = [
        'reviews' => '.qalam-reviews{display:grid;grid-template-columns:repeat(var(--qr-cols),minmax(0,1fr));gap:1rem;margin:1.5rem 0}@media(max-width:800px){.qalam-reviews{grid-template-columns:1fr}}.qalam-review{border:1px solid var(--q-border,rgba(0,0,0,.1));border-radius:1rem;padding:1.25rem;background:var(--q-surface,#fff);display:flex;flex-direction:column;gap:.9rem;margin:0}.qalam-review blockquote{margin:0;line-height:1.8;flex:1}.qalam-review .qr-stars{color:#e3a23b;letter-spacing:2px}.qalam-review figcaption{display:flex;gap:.75rem;align-items:center}.qalam-review img,.qalam-review .qr-initial{width:44px;height:44px;border-radius:50%;object-fit:cover;background:#eef3f3;color:#1b2b2b;display:grid;place-items:center;font-weight:700}.qalam-review small{display:block;opacity:.65}',
        'logos' => '.qalam-logos{display:flex;flex-wrap:wrap;gap:1.5rem 2.5rem;align-items:center;justify-content:center;margin:1.5rem 0}.qalam-logos .ql-item{display:flex;align-items:center;justify-content:center;width:168px;height:72px}.qalam-logos .ql-item picture{display:contents}.qalam-logos .ql-item img{width:100%;height:100%;max-width:none;margin:0;border-radius:0;box-shadow:none;object-fit:contain;transition:filter .2s,opacity .2s}.qalam-logos-gray .ql-item img{filter:grayscale(1);opacity:.7}.qalam-logos-gray .ql-item:hover img{filter:none;opacity:1}@media(max-width:600px){.qalam-logos{gap:1rem 1.5rem}.qalam-logos .ql-item{width:128px;height:56px}}@media(prefers-reduced-motion:reduce){.qalam-logos .ql-item img{transition:none}}',
    ];

    public function expand(string $html): string
    {
        if (! str_contains($html, 'data-qalam-testimonials=')) {
            return $html;
        }

        return (string) preg_replace_callback(self::PLACEHOLDER, function (array $m) {
            preg_match_all('/data-([a-z]+)="([^"]*)"/', $m[2], $attrs, PREG_SET_ORDER);
            $options = collect($attrs)->mapWithKeys(fn ($a) => [$a[1] => html_entity_decode($a[2])])->all();

            return $m[1] === 'logos' ? $this->logos($options) : $this->reviews($options);
        }, $html);
    }

    public function reviews(array $options): string
    {
        $limit = max(1, min(24, (int) ($options['limit'] ?? 6)));
        $columns = max(1, min(4, (int) ($options['columns'] ?? 3)));
        $items = Testimonial::query()->where('is_active', true)->where('locale', app()->getLocale())->orderBy('sort')->orderByDesc('id')->limit($limit)->get();

        if ($items->isEmpty()) {
            $items = Testimonial::query()->where('is_active', true)->orderBy('sort')->orderByDesc('id')->limit($limit)->get();
        }

        if ($items->isEmpty()) {
            return '';
        }

        self::track('reviews');
        $html = '<div class="qalam-reviews" style="--qr-cols:'.$columns.'">';

        foreach ($items as $item) {
            $stars = $item->rating ? '<div class="qr-stars" aria-label="'.e(__('qalam-testimonials::messages.rating', ['n' => $item->rating])).'">'.str_repeat('★', $item->rating).str_repeat('☆', 5 - $item->rating).'</div>' : '';
            $avatar = $item->photoUrl() ? '<img src="'.e($item->photoUrl()).'" alt="" loading="lazy">' : '<span class="qr-initial">'.e(mb_substr($item->name, 0, 1)).'</span>';
            $html .= '<figure class="qalam-review">'.$stars.'<blockquote>'.nl2br(e($item->quote)).'</blockquote><figcaption>'.$avatar.'<span><strong>'.e($item->name).'</strong>'.($item->role ? '<small>'.e($item->role).'</small>' : '').'</span></figcaption></figure>';
        }

        return $html.'</div>';
    }

    public function logos(array $options): string
    {
        $grayscale = ($options['grayscale'] ?? '1') === '1';
        $items = Logo::query()->where('is_active', true)->orderBy('sort')->orderBy('id')->get();

        if ($items->isEmpty()) {
            return '';
        }

        self::track('logos');
        $html = '<div class="qalam-logos'.($grayscale ? ' qalam-logos-gray' : '').'">';

        foreach ($items as $logo) {
            // The client name in the visitor's language is the logo's accessible name (and the link's).
            $img = '<img src="'.e($logo->imageUrl()).'" alt="'.e($logo->displayName()).'" loading="lazy">';
            $html .= self::safeUrl((string) $logo->url) ? '<a class="ql-item" href="'.e($logo->url).'" target="_blank" rel="noopener nofollow">'.$img.'</a>' : '<span class="ql-item">'.$img.'</span>';
        }

        return $html.'</div>';
    }

    /** Only absolute http(s) links: FILTER_VALIDATE_URL alone accepts javascript://x%0aalert(1). */
    public static function safeUrl(string $url): bool
    {
        $url = trim($url);

        return $url !== '' && preg_match('~^https?://~i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    /** @return list<string> */
    public static function used(): array
    {
        return (array) request()->attributes->get(self::USED, []);
    }

    /**
     * head.tags filter: one stylesheet for the blocks on this page. The controller renders the
     * post content (and so expand()) before the theme renders the head, as with qalam-sections.
     */
    public static function headTags(string $tags): string
    {
        $css = implode('', array_intersect_key(self::CSS, array_flip(self::used())));

        if ($css === '' || str_contains($tags, 'id="qalam-testimonials-css"')) {
            return $tags;
        }

        return $tags.'<style id="qalam-testimonials-css">'.$css."</style>\n";
    }

    private static function track(string $block): void
    {
        request()->attributes->set(self::USED, array_values(array_unique([...self::used(), $block])));
    }
}
