<?php

namespace QalamCrm\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use QalamCrm\Crm;
use QalamCrm\Filament\Resources\Contacts\ContactResource;
use QalamCrm\Filament\Resources\Deals\DealResource;
use QalamCrm\Models\Deal;
use UnitEnum;

class Pipeline extends Page
{
    protected static ?string $slug = 'qalam-crm-pipeline';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-funnel';

    protected static ?int $navigationSort = 3;

    protected string $view = 'qalam-crm::pipeline';

    public ?int $owner = null;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return ContactResource::group();
    }

    public static function getNavigationLabel(): string
    {
        return __('qalam-crm::messages.pipeline');
    }

    public function getTitle(): string
    {
        return __('qalam-crm::messages.pipeline');
    }

    public static function canAccess(): bool
    {
        return ContactResource::canViewAny();
    }

    public function columns(): array
    {
        $deals = Deal::query()->with(['contact:id,name', 'owner:id,name'])
            ->when($this->owner, fn ($q) => $q->where('owner_id', $this->owner))
            ->where(fn ($q) => $q->whereIn('stage', Deal::OPEN)->orWhere('closed_at', '>=', now()->subDays(30)))
            ->orderBy('expected_close')->orderByDesc('id')->limit(600)->get()->groupBy('stage');
        $columns = [];

        foreach (Deal::STAGES as $stage) {
            $list = $deals->get($stage, collect());
            $columns[] = ['stage' => $stage, 'label' => __('qalam-crm::messages.deal_'.$stage), 'deals' => $list, 'total' => Crm::money($list->sum('value'))];
        }

        return $columns;
    }

    public function team(): array
    {
        return Crm::team();
    }

    public function filterOwner(?int $owner = null): void
    {
        $this->owner = $owner && array_key_exists($owner, Crm::team()) ? $owner : null;
    }

    public function move(int $id, string $stage): void
    {
        if (! in_array($stage, Deal::STAGES, true)) {
            return;
        }

        $deal = Deal::query()->find($id);

        if ($deal && $deal->stage !== $stage) {
            $deal->update(['stage' => $stage]);
            Notification::make()->title(__('qalam-crm::messages.moved', ['deal' => $deal->title, 'stage' => __('qalam-crm::messages.deal_'.$stage)]))->success()->send();
        }
    }

    public function editUrl(Deal $deal): string
    {
        return DealResource::getUrl('edit', ['record' => $deal]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('new')->label(__('qalam-crm::messages.add_deal'))->icon('heroicon-o-plus')->url(fn () => DealResource::getUrl('create')),
        ];
    }
}
