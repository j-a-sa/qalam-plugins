<?php

namespace QalamSections;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamSections\Blocks\ButtonsBlock;
use QalamSections\Blocks\CountdownBlock;
use QalamSections\Blocks\CtaBlock;
use QalamSections\Blocks\FeaturesBlock;
use QalamSections\Blocks\HeroBlock;
use QalamSections\Blocks\IconListBlock;
use QalamSections\Blocks\ImageCardsBlock;
use QalamSections\Blocks\LogosBlock;
use QalamSections\Blocks\MapBlock;
use QalamSections\Blocks\PricingBlock;
use QalamSections\Blocks\SavedSectionBlock;
use QalamSections\Blocks\SpacerBlock;
use QalamSections\Blocks\SplitBlock;
use QalamSections\Blocks\StatsBlock;
use QalamSections\Blocks\StepsBlock;
use QalamSections\Blocks\TabsBlock;
use QalamSections\Blocks\VideoBlock;
use QalamSections\DisplayRules\Blocks\RuleBlock;
use QalamSections\DisplayRules\Merge;
use QalamSections\Patterns\Patterns;
use QalamSections\Patterns\Resources\PatternResource;

class Plugin extends BasePlugin
{
    public const LIBRARY = 'content-library';

    public const BLOCKS = [
        HeroBlock::class,
        FeaturesBlock::class,
        ImageCardsBlock::class,
        SplitBlock::class,
        StatsBlock::class,
        StepsBlock::class,
        PricingBlock::class,
        LogosBlock::class,
        VideoBlock::class,
        CtaBlock::class,
        ButtonsBlock::class,
        TabsBlock::class,
        CountdownBlock::class,
        IconListBlock::class,
        MapBlock::class,
        \QalamSections\Blocks\HeadingBlock::class,
        \QalamSections\Blocks\AccordionBlock::class,
        \QalamSections\Blocks\TeamBlock::class,
        \QalamSections\Blocks\TestimonialsBlock::class,
        \QalamSections\Blocks\ProgressBlock::class,
        \QalamSections\Blocks\TimelineBlock::class,
        \QalamSections\Blocks\PriceListBlock::class,
        \QalamSections\Blocks\ComparisonBlock::class,
        \QalamSections\Blocks\LatestPostsBlock::class,
        \QalamSections\Blocks\BeforeAfterBlock::class,
        \QalamSections\Blocks\NoticeBlock::class,
        \QalamSections\Blocks\SocialBlock::class,
        SpacerBlock::class,
        \QalamSections\Blocks\SiteMenuBlock::class,
        \QalamSections\Blocks\FaqBlock::class,
        SavedSectionBlock::class,
    ];

    public function register(): void
    {
        Hooks::filter('post.content', fn (string $html) => Patterns::expand($html), 4);
        // Child-page cards are built when the page is viewed, in the visitor's language.
        Hooks::filter('content.blocks', fn (string $html) => ImageCardsBlock::expand($html), 15);
        Hooks::filter('content.blocks', fn (string $html) => CountdownBlock::expand($html), 15);
        Hooks::filter('content.blocks', fn (string $html) => \QalamSections\Blocks\LatestPostsBlock::expand($html), 15);
        Hooks::filter('content.blocks', fn (string $html) => \QalamSections\Blocks\SiteMenuBlock::expand($html), 15);
        Hooks::filter('post.content', fn (string $html) => Section::localize($html), 16);
        // The stylesheet goes into <head>, never into the content.
        Hooks::filter('post.content', fn (string $html) => Section::track($html), 95);
        Hooks::filter('head.tags', fn (string $tags) => Section::headTags($tags), 50);
        Hooks::filter('theme.body_end', fn (string $html) => Section::bodyScripts($html), 60);
        Hooks::filter('theme.region.header', fn (string $html) => \QalamSections\SiteParts\SiteParts::replace('header', $html));
        Hooks::filter('theme.region.footer', fn (string $html) => \QalamSections\SiteParts\SiteParts::replace('footer', $html));
        Hooks::filter('admin.post_form.side', fn (array $fields, string $type) => \QalamSections\Patterns\Templates::fields($fields, $type));
        Hooks::filter('admin.hubs', fn (array $hubs) => $hubs + [self::LIBRARY => self::library()]);
        Merge::register();
        \QalamSections\Visual\Links::register();
        Hooks::filter('content.blocks', fn (string $html) => (new \QalamSections\Faq\Renderer($this))->expand($html));
    }

    /**
     * One "Content library" entry in the menu for the reusable content pages are built from, each page a
     * tab with its own address and permission. Testimonials and client logos join it when that plugin is active.
     */
    public static function library(): array
    {
        return [
            'label' => __('qalam-sections::library.title'),
            'icon' => 'heroicon-o-rectangle-stack',
            'group' => __('admin.nav.content'),
            'sort' => 31,
            'items' => [
                ['page' => \QalamSections\Faq\Resources\FaqResource::class],
                ['page' => PatternResource::class],
                ['page' => \QalamSections\Templates\Gallery::class],
                ...(app(\App\Plugins\PluginManager::class)->isBooted('qalam-testimonials') ? [
                    ['page' => 'QalamTestimonials\Filament\Resources\Testimonials\TestimonialResource'],
                    ['page' => 'QalamTestimonials\Filament\Resources\Logos\LogoResource'],
                ] : []),
            ],
        ];
    }

    public function adminPages(): array
    {
        return [\QalamSections\SiteParts\SitePartsPage::class, \QalamSections\Visual\VisualEditor::class, \QalamSections\Templates\Gallery::class];
    }

    public function adminResources(): array
    {
        return [\QalamSections\Faq\Resources\FaqResource::class, PatternResource::class];
    }

    /** Site kits: FAQ entries ({question, answer, group, locale}). */
    public function sampleContent(array $items): array
    {
        if ($items === [] || \QalamSections\Faq\Faq::query()->exists()) {
            return [];
        }

        $count = 0;

        foreach ($items as $i => $item) {
            if (is_array($item) && filled($item['question'] ?? null) && filled($item['answer'] ?? null)) {
                \QalamSections\Faq\Faq::query()->create(['group' => $item['group'] ?? 'general', 'locale' => $item['locale'] ?? 'ar', 'question' => $item['question'], 'answer' => $item['answer'], 'sort' => $i, 'is_active' => true]);
                $count++;
            }
        }

        return ['count' => $count];
    }

    public function editorBlocks(): array
    {
        return [...self::BLOCKS, RuleBlock::class];
    }
}
