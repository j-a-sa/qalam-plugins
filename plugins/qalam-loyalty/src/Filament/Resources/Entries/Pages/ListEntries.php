<?php

namespace QalamLoyalty\Filament\Resources\Entries\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use QalamLoyalty\Filament\Resources\Entries\EntryResource;
use QalamLoyalty\Models\Account;
use QalamMemberships\Models\Member;
use RuntimeException;

class ListEntries extends ListRecords
{
    protected static string $resource = EntryResource::class;

    public function getSubheading(): ?string
    {
        return __('qalam-loyalty::messages.ledger_help');
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key, array $r = []) => __('qalam-loyalty::messages.'.$key, $r);

        return [
            Action::make('adjust')->label($t('adjust'))->icon('heroicon-o-adjustments-horizontal')
                ->schema([
                    Select::make('member')->label($t('member'))->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search) => Member::query()->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'))
                            ->limit(20)->get()->mapWithKeys(fn (Member $m) => [$m->id => $m->name.' — '.$m->email.' ('.number_format((int) Account::query()->where('member_id', $m->id)->value('points')).')'])->all())
                        ->getOptionLabelUsing(fn ($value) => Member::query()->whereKey($value)->value('email')),
                    TextInput::make('points')->label($t('adjust_points'))->integer()->required()->minValue(-1000000)->maxValue(1000000)->helperText($t('adjust_help')),
                    TextInput::make('note')->label($t('reason'))->required()->maxLength(300),
                ])
                ->action(function (array $data) use ($t) {
                    abort_unless(auth()->user()?->can('sales.manage'), 403);
                    $member = Member::query()->findOrFail((int) $data['member']);

                    try {
                        Account::move($member->id, (int) $data['points'], 'adjust', null, $data['note'], auth()->id());
                    } catch (RuntimeException) {
                        Notification::make()->danger()->title($t('below_zero'))->send();

                        return;
                    }

                    Notification::make()->success()->title($t('adjusted', ['name' => $member->name, 'count' => number_format(Account::for($member->id)->points)]))->send();
                }),
        ];
    }
}
