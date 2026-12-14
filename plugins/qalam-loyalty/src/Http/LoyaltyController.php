<?php

namespace QalamLoyalty\Http;

use App\Http\Controllers\FrontendController;
use App\Plugins\PluginManager;
use App\Support\Locales;
use App\Themes\ThemeRenderer;
use Illuminate\Http\RedirectResponse;
use QalamLoyalty\Models\Account;
use QalamLoyalty\Models\Entry;
use QalamLoyalty\Plugin;
use QalamStore\Support\Money;
use Symfony\Component\HttpFoundation\Response;

class LoyaltyController
{
    public function page(): Response
    {
        $locale = FrontendController::bootLocale();
        request()->attributes->set('qalam.no_cache', true);
        $member = Plugin::member();

        if (! $member) {
            return redirect()->to(\QalamMemberships\Plugin::url('/login').'?return='.rawurlencode('/'.ltrim((string) parse_url(Locales::url('/loyalty', $locale), PHP_URL_PATH), '/')));
        }

        $plugin = app(PluginManager::class)->instance(Plugin::SOURCE);
        $account = Account::for($member->id);
        $t = fn (string $key, array $r = []) => __('qalam-loyalty::messages.'.$key, $r);

        return app(ThemeRenderer::class)->render(['@qalam-loyalty/page'], [
            'loyalty' => [
                'title' => $t('page_title'),
                'html' => view('qalam-loyalty::page', [
                    'name' => $member->name,
                    'points' => $account->points,
                    'worth' => Money::format($plugin->worth(max(0, $account->points))),
                    'earn' => $t('how_earn', ['count' => $plugin->number('earn_rate', 1)]),
                    'spend' => $t('how_spend', ['min' => number_format($plugin->number('min_points', 100)), 'value' => Money::format($plugin->perHundred()), 'percent' => min(100, $plugin->number('max_percent', 50))]),
                    'invite' => route('qalam-loyalty.invite', ['code' => $account->referral_code]),
                    'invite_text' => $t('invite_text', ['mine' => $plugin->number('referrer_points', 200), 'theirs' => $plugin->number('referee_points', 100)]),
                    'entries' => Entry::query()->where('member_id', $member->id)->latest('id')->limit(50)->get()->map(fn (Entry $e) => [
                        'date' => qalam_date($e->created_at),
                        'type' => $t('type_'.$e->type),
                        'points' => ($e->points > 0 ? '+' : '−').number_format(abs($e->points)),
                        'positive' => $e->points > 0,
                        'note' => (string) $e->note,
                    ])->all(),
                    'store' => url('/'.app(PluginManager::class)->instance('qalam-store')?->base()),
                ])->render(),
            ],
            'seo' => ['title' => $t('page_title'), 'noindex' => true],
        ]);
    }

    public function invite(string $code): RedirectResponse
    {
        request()->attributes->set('qalam.no_cache', true);
        $known = Account::query()->where('referral_code', strtoupper($code))->exists();
        $response = redirect()->to($known && ! Plugin::member() ? \QalamMemberships\Plugin::url('/join') : url('/'));

        return $known ? $response->withCookie(cookie(Plugin::COOKIE, strtoupper($code), 60 * 24 * 30, '/', null, null, true, false, 'lax')) : $response;
    }
}
