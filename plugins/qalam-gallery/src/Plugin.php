<?php

namespace QalamGallery;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamGallery\Blocks\BeforeAfterBlock;
use QalamGallery\Blocks\GalleryBlock;
use QalamGallery\Blocks\VideoBlock;
use QalamGallery\Filament\Resources\Galleries\GalleryResource;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('content.blocks', fn (string $html) => (new Renderer)->expand($html));
    }

    public function adminResources(): array
    {
        return [GalleryResource::class];
    }

    public function editorBlocks(): array
    {
        return [GalleryBlock::class, BeforeAfterBlock::class, VideoBlock::class];
    }
}
