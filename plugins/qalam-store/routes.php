<?php

use App\Plugins\PluginManager;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use App\Http\Middleware\LanguagePrefix;
use App\Http\Middleware\StartSessionWhenPresent;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use QalamStore\Http\StoreController;
use QalamStore\Loyalty\LoyaltyController;

$base = app(PluginManager::class)->instance('qalam-store')?->base() ?? 'store';

$pages = function () use ($base) {
    Route::withoutMiddleware('web')->middleware('frontend')->prefix($base)->group(function () {
        Route::get('/', [StoreController::class, 'index'])->name('index');
        Route::get('/cart', [StoreController::class, 'cart'])->name('cart');
        Route::get('/wishlist', [StoreController::class, 'wishlist'])->name('wishlist');
        Route::get('/order/{number}', [StoreController::class, 'order'])->where('number', 'QS-\d{4}-\d+')->name('order');
        Route::get('/order/{number}/download/{item}', [\QalamStore\Http\CustomerController::class, 'download'])->where('number', 'QS-\d{4}-\d+')->whereNumber('item')->name('download');
        Route::get('/subscription/{id}', [\QalamStore\Http\CustomerController::class, 'subscription'])->whereNumber('id')->name('subscription');
        Route::get('/{slug}', [StoreController::class, 'product'])->where('slug', '[^/]+')->name('product');
    });

    Route::withoutMiddleware(['web', ValidateCsrfToken::class])->prefix($base)->group(function () {
        Route::post('/quote', [StoreController::class, 'quote'])->middleware([StartSessionWhenPresent::class, 'throttle:60,1,qalam-store-quote'])->name('quote');
        Route::post('/wishlist/items', [StoreController::class, 'wishlistItems'])->middleware('throttle:60,1,qalam-store-wishlist')->name('wishlist-items');
        Route::post('/checkout', [StoreController::class, 'checkout'])->middleware(StartSessionWhenPresent::class)->name('checkout');
    });
};

Route::name('qalam-store.')->group($pages);
Route::prefix('{locale}')->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('qalam-store.localized.')->group($pages);

Route::withoutMiddleware(['web', ValidateCsrfToken::class])->prefix($base)->group(function () {
    Route::post('/review', [\QalamStore\Http\CustomerController::class, 'review'])->middleware('throttle:10,1,qalam-store-review')->name('qalam-store.review');
    Route::post('/subscription/cancel', [\QalamStore\Http\CustomerController::class, 'cancelSubscription'])->middleware('throttle:10,1,qalam-store-subscription')->name('qalam-store.subscription-cancel');
    Route::post('/subscription/card', [\QalamStore\Http\CustomerController::class, 'removeCard'])->middleware('throttle:10,1,qalam-store-subscription')->name('qalam-store.subscription-card');
    Route::post('/subscription/pay', [\QalamStore\Http\CustomerController::class, 'payRenewal'])->middleware('throttle:10,1,qalam-store-subscription')->name('qalam-store.subscription-pay');
});

Route::get('/qalam-store/shipments/{order}/label', \QalamStore\Shipping\LabelController::class)->whereNumber('order')->middleware('throttle:30,1,qalam-store-label')->name('qalam-store.shipment-label');

Route::withoutMiddleware('web')->middleware('frontend')->get('/loyalty/r/{code}', [LoyaltyController::class, 'invite'])->where('code', '[A-Za-z0-9]{8}')->middleware('throttle:30,1')->name('qalam-store.loyalty-invite');

$loyalty = function () {
    Route::withoutMiddleware('web')->middleware('frontend')->get('/loyalty', [LoyaltyController::class, 'page'])->name('loyalty');
    Route::withoutMiddleware('web')->middleware('frontend')->get('/gift-cards/balance', [\QalamStore\Giftcards\BalanceController::class, 'page'])->name('gift-card-balance');
    Route::withoutMiddleware(['web', ValidateCsrfToken::class])->middleware(['frontend', 'throttle:10,10,qalam-store-gift-card-balance'])->post('/gift-cards/balance', [\QalamStore\Giftcards\BalanceController::class, 'page'])->name('gift-card-balance.check');
};

Route::name('qalam-store.')->group($loyalty);
Route::prefix('{locale}')->where(['locale' => Locales::routePattern()])->middleware(LanguagePrefix::class)->name('qalam-store.localized.')->group($loyalty);
