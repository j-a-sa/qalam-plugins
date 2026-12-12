<?php

namespace QalamSections\Faq;

use QalamSections\Plugin;

class Renderer
{
    public const PLACEHOLDER = '/<div[^>]*data-qalam-faq="([^"]*)"[^>]*><\/div>/u';

    public function __construct(private readonly Plugin $plugin) {}

    public function expand(string $html): string
    {
        if (! str_contains($html, 'data-qalam-faq=')) {
            return $html;
        }

        return (string) preg_replace_callback(self::PLACEHOLDER, fn (array $m) => $this->render(html_entity_decode($m[1])), $html);
    }

    public function render(string $group): string
    {
        $all = Faq::query()
            ->where('is_active', true)
            ->where('group', $group ?: 'general')
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        // Show the questions written in the page language; a group with none in that
        // language (e.g. a single-language site) falls back to all of its questions.
        $locale = app()->getLocale();
        $items = $all->where('locale', $locale)->values();
        $items = $items->isEmpty() ? $all : $items;

        if ($items->isEmpty()) {
            return '';
        }

        $id = 'qalam-faq-'.substr(md5($group), 0, 8);
        $open = (bool) $this->plugin->setting('first_open', false);
        $html = '<div class="qalam-faq" id="'.$id.'"><style>.qalam-faq{margin:1.5rem 0;display:grid;gap:.6rem}.qalam-faq details{border:1px solid rgba(0,0,0,.12);border-radius:.75rem;padding:.2rem 1rem;background:rgba(0,0,0,.015)}.qalam-faq summary{cursor:pointer;font-weight:600;padding:.75rem 0;list-style:none;display:flex;justify-content:space-between;gap:1rem}.qalam-faq summary::-webkit-details-marker{display:none}.qalam-faq summary::after{content:"+";font-size:1.2rem;line-height:1;opacity:.6}.qalam-faq details[open] summary::after{content:"−"}.qalam-faq .qalam-faq-a{padding:0 0 1rem;line-height:1.8}</style>';

        foreach ($items as $i => $item) {
            $html .= '<details'.($open && $i === 0 ? ' open' : '').'><summary>'.e($item->question).'</summary><div class="qalam-faq-a">'.nl2br(e($item->answer)).'</div></details>';
        }

        if ($this->plugin->setting('schema', true)) {
            $schema = [
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => $items->map(fn (Faq $item) => [
                    '@type' => 'Question',
                    'name' => $item->question,
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item->answer],
                ])->values()->all(),
            ];
            $html .= '<script type="application/ld+json">'.json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP).'</script>';
        }

        return $html.'</div>';
    }
}
