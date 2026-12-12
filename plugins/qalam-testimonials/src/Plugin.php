<?php

namespace QalamTestimonials;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamTestimonials\Blocks\LogosBlock;
use QalamTestimonials\Blocks\ReviewsBlock;
use QalamTestimonials\Filament\Resources\Logos\LogoResource;
use QalamTestimonials\Filament\Resources\Testimonials\TestimonialResource;
use QalamTestimonials\Models\Testimonial;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('content.blocks', fn (string $html) => (new Renderer)->expand($html));
        // Block styles go into <head>, once per page and only for the blocks shown (never inside the content).
        Hooks::filter('head.tags', fn (string $tags, array $seo = []) => Renderer::headTags($tags), 50);
    }

    public function adminResources(): array
    {
        return [TestimonialResource::class, LogoResource::class];
    }

    public function editorBlocks(): array
    {
        return [ReviewsBlock::class, LogosBlock::class];
    }

    public function sampleContent(array $items): array
    {
        if ($items === [] || Testimonial::query()->exists()) {
            return [];
        }

        $count = 0;

        foreach ($items as $i => $item) {
            if (is_array($item) && filled($item['name'] ?? null) && filled($item['quote'] ?? null)) {
                Testimonial::query()->create(['name' => $item['name'], 'role' => $item['role'] ?? null, 'quote' => $item['quote'], 'rating' => $item['rating'] ?? null, 'locale' => $item['locale'] ?? 'ar', 'sort' => $i, 'is_active' => true]);
                $count++;
            }
        }

        return ['count' => $count];
    }
}
