<?php

namespace QalamSocialLogin;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use App\Plugins\PluginManager;
use App\Support\Locales;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;

class Plugin extends BasePlugin
{
    public const ERROR = 'qalam_social_error';

    private const LOGOS = [
        'google' => '<svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>',
        'microsoft' => '<svg width="18" height="18" viewBox="0 0 23 23" aria-hidden="true" focusable="false"><path fill="#f25022" d="M1 1h10v10H1z"/><path fill="#7fba00" d="M12 1h10v10H12z"/><path fill="#00a4ef" d="M1 12h10v10H1z"/><path fill="#ffb900" d="M12 12h10v10H12z"/></svg>',
        'apple' => '<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="#000" d="M16.37 12.6c-.02-2.3 1.88-3.4 1.96-3.46-1.07-1.56-2.73-1.77-3.32-1.8-1.41-.14-2.76.83-3.48.83-.72 0-1.82-.81-3-.79-1.54.02-2.96.9-3.76 2.28-1.6 2.78-.41 6.9 1.15 9.16.76 1.1 1.67 2.34 2.86 2.3 1.15-.05 1.58-.74 2.97-.74 1.39 0 1.78.74 2.99.72 1.24-.02 2.02-1.12 2.77-2.23.87-1.28 1.23-2.52 1.25-2.58-.03-.01-2.39-.92-2.41-3.64zM14.1 5.86c.63-.77 1.06-1.83.94-2.9-.91.04-2.02.61-2.67 1.37-.58.67-1.1 1.76-.96 2.8 1.02.08 2.06-.52 2.69-1.27z"/></svg>',
    ];

    /** Settings keys of each provider's client ID and secret. Google keeps the keys of Qalam Google Sign-in. */
    private const KEYS = [
        'google' => ['client_id', 'client_secret'],
        'microsoft' => ['microsoft_client_id', 'microsoft_client_secret'],
        'apple' => ['apple_client_id', 'apple_private_key'],
    ];

    public static function instance(): self
    {
        $plugin = app(PluginManager::class)->instance('qalam-social-login');
        abort_unless($plugin instanceof self, 404);

        return $plugin;
    }

    public function register(): void
    {
        Hooks::filter('members.login_buttons', function (mixed $html, mixed $page = 'login', mixed $return = '') {
            $query = array_filter(['return' => is_string($return) ? $return : '', 'locale' => (string) Locales::fromRequest(request())], fn (string $value) => $value !== '');

            return (string) $html.$this->buttons('member', $query, '');
        });
    }

    public function boot(): void
    {
        FilamentView::registerRenderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, function (): string {
            $error = request()->hasSession() ? (string) request()->session()->get(self::ERROR, '') : '';

            return $this->buttons('admin', [], $error);
        });
    }

    /** Providers with a client ID and secret. */
    public function providers(): array
    {
        return array_values(array_filter(array_keys(self::KEYS), function (string $provider) {
            [$id, $secret] = self::KEYS[$provider];

            if ($provider === 'apple' && (trim((string) $this->setting('apple_team_id', '')) === '' || trim((string) $this->setting('apple_key_id', '')) === '')) {
                return false;
            }

            return trim((string) $this->setting($id, '')) !== '' && filled($this->secret($secret));
        }));
    }

    public function enabledFor(string $audience, ?string $provider = null): bool
    {
        $providers = $this->providers();

        if ($providers === [] || ($provider !== null && ! in_array($provider, $providers, true))) {
            return false;
        }

        return match ($audience) {
            'member' => (bool) $this->setting('members', true) && class_exists(\QalamMemberships\Accounts::class) && app(PluginManager::class)->instance('qalam-memberships') !== null,
            'admin' => (bool) $this->setting('admins', false) && ! config('qalam.demo.enabled'),
            default => false,
        };
    }

    public function client(string $provider): Oidc
    {
        [$id, $secret] = self::KEYS[$provider];
        $clientId = trim((string) $this->setting($id, ''));
        $clientSecret = (string) $this->secret($secret);

        if ($provider === 'apple') {
            $clientSecret = (string) Oidc::appleSecret(trim((string) $this->setting('apple_team_id', '')), trim((string) $this->setting('apple_key_id', '')), $clientId, $clientSecret);
        }

        return new Oidc($provider, $clientId, $clientSecret);
    }

    private function buttons(string $audience, array $query, string $error): string
    {
        if (! $this->enabledFor($audience)) {
            return '';
        }

        $alert = $error !== '' ? '<p role="alert" style="margin:0 0 .75rem;color:#b91c1c;font-size:.9rem">'.e($error).'</p>' : '';
        $links = '';

        foreach ($this->providers() as $provider) {
            $url = route('qalam-social-login.redirect', ['provider' => $provider, 'audience' => $audience] + $query);
            $links .= '<a href="'.e($url).'" style="display:flex;align-items:center;justify-content:center;gap:.6rem;width:100%;box-sizing:border-box;padding:.65rem 1rem;margin-bottom:.5rem;border:1px solid #dadce0;border-radius:.5rem;background:#fff;color:#1f1f1f;font-weight:600;text-decoration:none">'
                .self::LOGOS[$provider].'<span>'.e(__('qalam-social-login::messages.button_'.$provider)).'</span></a>';
        }

        return '<div class="qalam-social-login" style="margin-top:1rem">'.$alert
            .'<p style="display:flex;align-items:center;gap:.75rem;margin:0 0 .75rem;opacity:.7;font-size:.9rem"><span style="flex:1;height:1px;background:currentColor;opacity:.3"></span>'.e(__('qalam-social-login::messages.or')).'<span style="flex:1;height:1px;background:currentColor;opacity:.3"></span></p>'
            .$links.'</div>';
    }
}
