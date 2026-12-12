<?php

namespace QalamListings;

use App\Core\Arabic\ArabicText;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamListings\Blocks\ListingsBlock;
use QalamListings\Filament\Resources\Listings\ListingResource;
use QalamListings\Models\Listing;

class Plugin extends BasePlugin
{
    public const PLACEHOLDER = '/<div[^>]*data-qalam-listings="(\d+)"[^>]*data-kind="([^"]*)"[^>]*data-offer="([^"]*)"[^>]*><\/div>/u';

    public const STYLE = '.qls-grid{display:grid;gap:1.25rem;grid-template-columns:repeat(var(--qls-cols,3),minmax(0,1fr));margin:1.5rem 0}'
        .'@media(max-width:900px){.qls-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}'
        .'@media(max-width:580px){.qls-grid{grid-template-columns:1fr}}'
        .'.qls-card{position:relative;display:flex;flex-direction:column;text-decoration:none;color:inherit;border-radius:1rem;overflow:hidden;background:var(--q-surface,#fff);border:1px solid var(--q-border,rgba(0,0,0,.1));transition:transform .2s,box-shadow .2s}'
        .'.qls-card:hover{transform:translateY(-3px);box-shadow:0 12px 30px rgba(0,0,0,.1)}'
        .'.qls-card:focus-visible{outline:3px solid var(--q-accent,#1fbf9f);outline-offset:2px}'
        .'.qls-card--closed .qls-card__media{filter:grayscale(1);opacity:.7}'
        .'.qls-card__media{position:relative;aspect-ratio:4/3;background:var(--q-border,#e5e7eb)}'
        .'.qls-card__media img{width:100%;height:100%;object-fit:cover;display:block}'
        .'.qls-card__tags{position:absolute;inset-block-start:.7rem;inset-inline-start:.7rem;display:flex;gap:.35rem;flex-wrap:wrap}'
        .'.qls-tag{background:var(--q-primary,#0f3d3e);color:#fff;border-radius:999px;padding:.2rem .7rem;font-size:.75rem;font-weight:700;line-height:1.5}'
        .'.qls-tag--star{background:var(--q-accent,#c9a227);color:#111}'
        .'.qls-tag--status{background:#111;color:#fff}'
        .'.qls-card__body{display:flex;flex-direction:column;gap:.35rem;padding:1rem 1.1rem 1.15rem;flex:1}'
        .'.qls-card__price{font-family:var(--q-font-heading,inherit);font-size:1.2rem;font-weight:800;color:var(--q-primary,#0f3d3e)}'
        .'.qls-card__price small{font-size:.78rem;font-weight:500;color:var(--q-muted,#64748b)}'
        .'.qls-card__title{font-size:1.02rem;font-weight:700;line-height:1.5;margin:0;color:var(--q-text,inherit)}'
        .'.qls-card__place{font-size:.85rem;color:var(--q-muted,#64748b)}'
        .'.qls-card__facts{display:flex;gap:.4rem .9rem;flex-wrap:wrap;margin:.5rem 0 0;padding:.65rem 0 0;list-style:none;border-top:1px solid var(--q-border,rgba(0,0,0,.1));font-size:.82rem;color:var(--q-muted,#64748b)}'
        .'.qls-card__facts b{color:var(--q-text,inherit);font-weight:700}'
        .'html[data-mode=dark] .qls-card__price{color:var(--q-accent,#1fbf9f)}';

    public function register(): void
    {
        Hooks::filter('sitemap.urls', function (array $urls) {
            $base = $this->base();
            $urls[] = ['loc' => url('/'.$base), 'lastmod' => null];

            foreach (Listing::query()->visible()->get(['slug', 'updated_at']) as $listing) {
                $urls[] = ['loc' => url('/'.$base.'/'.$listing->slug), 'lastmod' => $listing->updated_at?->toAtomString()];
            }

            return $urls;
        });

        Hooks::filter('content.blocks', function (string $html) {
            if (! str_contains($html, 'data-qalam-listings=')) {
                return $html;
            }

            return (string) preg_replace_callback(
                self::PLACEHOLDER,
                fn (array $m) => $this->cards((int) $m[1], html_entity_decode($m[2]), html_entity_decode($m[3])),
                $html,
            );
        });

        Hooks::filter('theme.listings', function (string $html, array $context = []) {
            return $html.$this->cards(
                (int) ($context['limit'] ?? 6),
                (string) ($context['kind'] ?? ''),
                (string) ($context['offer'] ?? ''),
                (int) ($context['columns'] ?? 3),
            );
        });
    }

    public function base(): string
    {
        return ArabicText::slug((string) $this->setting('base', 'listings')) ?: 'listings';
    }

    public function adminResources(): array
    {
        return [ListingResource::class];
    }

    public function editorBlocks(): array
    {
        return [ListingsBlock::class];
    }

    public function card(array $card): string
    {
        $tags = '';

        if ($card['featured']) {
            $tags .= '<span class="qls-tag qls-tag--star">'.e(__('qalam-listings::messages.featured')).'</span>';
        }

        if ($card['offer'] !== '') {
            $tags .= '<span class="qls-tag">'.e($card['offer']).'</span>';
        }

        if ($card['status_label'] !== '') {
            $tags .= '<span class="qls-tag qls-tag--status">'.e($card['status_label']).'</span>';
        }

        $facts = '';

        if ($card['area'] !== '') {
            $facts .= '<li><b>'.e($this->digits($card['area'])).'</b></li>';
        }

        foreach ($card['facts'] as $fact) {
            $facts .= '<li>'.e($fact['label']).' <b>'.e($this->digits($fact['value'])).'</b></li>';
        }

        $image = $card['cover'] ? '<img src="'.e($card['cover']).'" alt="" loading="lazy" width="800" height="600">' : '';
        $period = $card['period'] !== '' ? ' <small>'.e($card['period']).'</small>' : '';
        $place = $card['place'] !== '' ? '<span class="qls-card__place">'.e($card['place']).'</span>' : '';
        $kind = $card['kind'] !== '' ? '<span class="qls-card__place">'.e($card['kind']).'</span>' : '';

        return '<a class="qls-card'.($card['status'] === 'closed' ? ' qls-card--closed' : '').'" href="'.e($card['url']).'">'
            .'<span class="qls-card__media">'.$image.($tags !== '' ? '<span class="qls-card__tags">'.$tags.'</span>' : '').'</span>'
            .'<span class="qls-card__body">'
            .'<span class="qls-card__price">'.e($this->digits($card['price'])).$period.'</span>'
            .'<strong class="qls-card__title">'.e($card['title']).'</strong>'
            .$kind.$place
            .($facts !== '' ? '<ul class="qls-card__facts">'.$facts.'</ul>' : '')
            .'</span></a>';
    }

    public function grid(iterable $listings, int $columns = 3): string
    {
        $base = $this->base();
        $html = '';

        foreach ($listings as $listing) {
            $html .= $this->card($listing->toCard($base));
        }

        return $html === '' ? '' : '<style>'.self::STYLE.'</style><div class="qls-grid" style="--qls-cols:'.max(2, min(4, $columns)).'">'.$html.'</div>';
    }

    public function cards(int $limit, string $kind = '', string $offer = '', int $columns = 3): string
    {
        $listings = Listing::query()->visible()->forLocale()
            ->where('status', '!=', 'closed')
            ->when($kind !== '', fn ($q) => $q->where('kind', $kind))
            ->when(in_array($offer, Listing::OFFERS, true), fn ($q) => $q->where('offer', $offer))
            ->ordered()
            ->limit(max(1, min(12, $limit)))
            ->get();

        $grid = $this->grid($listings, $columns);

        return $grid === '' ? '' : $grid.'<p class="qls-more"><a href="'.e(url('/'.$this->base())).'">'.e(__('qalam-listings::messages.view_all')).'</a></p>';
    }

    public function digits(string $value): string
    {
        return app(\App\Core\Dates\QalamDate::class)->settings()->numerals === 'arabic'
            ? ArabicText::toArabicDigits($value)
            : $value;
    }
}
