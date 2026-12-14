<?php

namespace QalamStore\Giftcards;

use App\Core\Security\AntiBot;
use App\Http\Controllers\FrontendController;
use App\Plugins\Hooks;
use App\Support\Locales;
use App\Themes\ThemeRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use QalamStore\Support\Money;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public gift card balance check. Every code that cannot pay (unknown, used up, disabled or expired)
 * gets the same answer and counts as a failed attempt in the same limit as the cart's code box, the code
 * is never echoed, kept in the session or logged, and the page is never indexed or cached.
 */
class BalanceController
{
    public function page(Request $request): Response
    {
        abort_unless(Feature::enabled(), 404);
        $locale = FrontendController::bootLocale();
        $request->attributes->set('qalam.no_cache', true);
        $result = $request->isMethod('post') ? $this->check($request, $locale) : null;

        $response = app(ThemeRenderer::class)->render(['@qalam-store/gift-card-balance'], [
            'giftcard_balance' => [
                'title' => __('qalam-store::giftcards.balance_title'),
                'html' => view('qalam-store::giftcards.balance', [
                    'action' => Locales::url('/gift-cards/balance', $locale),
                    'token' => AntiBot::token(),
                    'captcha' => (string) Hooks::applyFilters('captcha.widget', '', 'forms'),
                    'result' => $result,
                ])->render(),
            ],
            'seo' => ['title' => __('qalam-store::giftcards.balance_title'), 'noindex' => true],
        ]);

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function check(Request $request, string $locale): array
    {
        $key = Feature::limiterKey();

        if (! AntiBot::passes($request, 2)) {
            return ['error' => __('qalam-store::giftcards.balance_retry')];
        }

        if (is_string(Hooks::applyFilters('captcha.verify', null, $request, 'forms'))) {
            return ['error' => __('qalam-store::giftcards.balance_retry')];
        }

        if (RateLimiter::tooManyAttempts($key, Feature::ATTEMPTS)) {
            return ['error' => __('qalam-store::giftcards.too_many')];
        }

        $code = trim(mb_substr((string) $request->input('code'), 0, 40));
        $card = $code !== '' ? Card::lookup($code) : null;

        if (! $card || $card->problem() !== null) {
            RateLimiter::hit($key, Feature::DECAY);

            return ['error' => __('qalam-store::giftcards.balance_unknown')];
        }

        return [
            'masked' => $card->masked(),
            'balance' => Money::format($card->balance, $locale),
            'expires' => $card->expires_at ? qalam_date($card->expires_at) : null,
        ];
    }
}
