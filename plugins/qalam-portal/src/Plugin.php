<?php

namespace QalamPortal;

use App\Core\Privacy\PersonalData;
use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Support\Facades\Storage;
use QalamPortal\Filament\Resources\Files\PortalFileResource;
use QalamPortal\Models\PortalFile;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('privacy.personal_data', fn (array $sources) => $sources + [
            'qalam-portal' => [
                'label' => fn () => __('qalam-portal::messages.privacy_label'),
                'model' => PortalFile::class,
                'email' => 'email',
                'export' => ['email', 'title', 'note', 'original_name', 'created_at'],
                'erase' => PersonalData::DELETE,
            ],
        ]);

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
