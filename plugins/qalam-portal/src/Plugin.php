<?php

namespace QalamPortal;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Support\Facades\Storage;
use QalamPortal\Filament\Resources\Files\PortalFileResource;
use QalamPortal\Models\PortalFile;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('qalam-memberships.account_links', function (array $links) {
            $links[] = [
                'label' => (string) $this->setting('title_'.app()->getLocale()) ?: __('qalam-portal::messages.title'),
                'description' => __('qalam-portal::messages.account_link'),
                'url' => Portal::url(app()->getLocale()),
            ];

            return $links;
        });
    }

    public function adminResources(): array
    {
        return [PortalFileResource::class];
    }

    public function uninstall(): void
    {
        Storage::disk(PortalFile::DISK)->deleteDirectory(PortalFile::DIRECTORY);
    }
}
