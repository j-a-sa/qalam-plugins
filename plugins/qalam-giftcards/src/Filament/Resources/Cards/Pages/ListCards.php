<?php

namespace QalamGiftcards\Filament\Resources\Cards\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\DB;
use QalamGiftcards\Filament\Resources\Cards\CardResource;
use QalamGiftcards\Plugin;
use QalamStore\Models\Product;

class ListCards extends ListRecords
{
    protected static string $resource = CardResource::class;

    public function getSubheading(): ?string
    {
        return __('qalam-giftcards::messages.list_help');
    }

    protected function getHeaderActions(): array
    {
        $t = fn (string $key) => __('qalam-giftcards::messages.'.$key);

        return [
            Action::make('products')->label($t('gift_products'))->icon('heroicon-o-shopping-bag')->color('gray')
                ->fillForm(fn () => ['products' => Plugin::giftProducts()])
                ->schema([Select::make('products')->label($t('gift_products'))->helperText($t('gift_products_help'))->multiple()->searchable()
                    ->options(fn () => Product::query()->orderBy('name')->pluck('name', 'id')->all())])
                ->action(function (array $data) use ($t) {
                    abort_unless(auth()->user()?->can('sales.manage'), 403);
                    $ids = Product::query()->whereKey(array_map('intval', (array) ($data['products'] ?? [])))->pluck('id')->all();
                    DB::transaction(function () use ($ids) {
                        DB::table('qalam_giftcards_products')->delete();
                        DB::table('qalam_giftcards_products')->insert(array_map(fn ($id) => ['product_id' => $id], $ids));
                    });
                    Notification::make()->success()->title($t('saved'))->send();
                }),
            CardResource::issueAction(),
        ];
    }
}
