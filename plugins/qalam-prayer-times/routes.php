<?php

use App\Http\Controllers\FrontendController;
use App\Plugins\PluginManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/qalam-prayer-times/today', function (Request $request) {
    FrontendController::bootLocale();

    if (in_array($request->query('lang'), array_keys(config('qalam.locales')), true)) {
        app()->setLocale($request->query('lang'));
    }

    $plugin = app(PluginManager::class)->instance('qalam-prayer-times');
    $city = $plugin->city(is_string($request->query('city')) ? $request->query('city') : null);

    return response()->json($plugin->today($city), 200, ['Cache-Control' => 'public, max-age=600'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
})->withoutMiddleware('web')->middleware('throttle:60,1')->name('qalam-prayer-times.today');
