<?php

namespace QalamCaptcha;

use Illuminate\Http\Request;
use QalamCaptcha\Providers\HCaptcha;
use QalamCaptcha\Providers\ImageCode;
use QalamCaptcha\Providers\MathQuestion;
use QalamCaptcha\Providers\ProofOfWork;
use QalamCaptcha\Providers\Provider;
use QalamCaptcha\Providers\RecaptchaV2;
use QalamCaptcha\Providers\RecaptchaV3;
use QalamCaptcha\Providers\Turnstile;
use Throwable;

class Captcha
{
    public const OTHER = 'other';

    public const CONTEXTS = [
        'forms' => 'protect_forms',
        'comments' => 'protect_comments',
        'newsletter' => 'protect_newsletter',
        'members.login' => 'protect_members_login',
        'members.join' => 'protect_members_join',
        'members.forgot' => 'protect_members_forgot',
        'bookings' => 'protect_bookings',
        'store.checkout' => 'protect_store_checkout',
    ];

    public const PROVIDERS = [
        'pow' => ProofOfWork::class,
        'image' => ImageCode::class,
        'math' => MathQuestion::class,
        'turnstile' => Turnstile::class,
        'recaptcha_v2' => RecaptchaV2::class,
        'recaptcha_v3' => RecaptchaV3::class,
        'hcaptcha' => HCaptcha::class,
    ];

    public function __construct(private readonly Plugin $plugin) {}

    public function plugin(): Plugin
    {
        return $this->plugin;
    }

    public function providerKey(): string
    {
        $key = (string) $this->plugin->setting('provider', 'pow');

        return array_key_exists($key, self::PROVIDERS) ? $key : 'pow';
    }

    public function provider(): Provider
    {
        $class = self::PROVIDERS[$this->providerKey()];

        return new $class($this);
    }

    public function protects(string $context): bool
    {
        $toggle = self::CONTEXTS[$context] ?? 'protect_other';

        return (bool) $this->plugin->setting($toggle, true) && $this->provider()->configured();
    }

    public function widget(string $context): string
    {
        try {
            if (! $this->protects($context)) {
                return '';
            }

            $config = $this->provider()->widgetConfig($context) + [
                'provider' => $this->providerKey(),
                'context' => $context,
                'action' => self::action($context),
                'theme' => in_array($this->plugin->setting('theme'), ['light', 'dark'], true) ? $this->plugin->setting('theme') : 'auto',
                'lang' => app()->getLocale(),
                'messages' => $this->messages(),
            ];

            $script = route('qalam-captcha.script', [], false).'?v='.rawurlencode($this->version());

            return '<div class="qalam-captcha" data-qalam-captcha="'.e(json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)).'"></div>'
                .'<noscript><p class="qalam-captcha-noscript">'.e(__('qalam-captcha::messages.noscript')).'</p></noscript>'
                .'<script nonce="'.e(\App\Core\Security\Csp::nonce()).'" src="'.e($script).'" defer></script>';
        } catch (Throwable $e) {
            report($e);

            return '';
        }
    }

    /** true when the request passes, a message for the visitor when it does not, null when this context is not protected. */
    public function verify(Request $request, string $context): true|string|null
    {
        try {
            if (! $this->protects($context)) {
                return null;
            }

            return match ($this->provider()->verify($request, $context)) {
                Provider::PASSED => true,
                Provider::UNAVAILABLE => (bool) $this->plugin->setting('fail_open', false) ? true : __('qalam-captcha::messages.unavailable'),
                Provider::MISSING => __('qalam-captcha::messages.missing'),
                default => __('qalam-captcha::messages.failed'),
            };
        } catch (Throwable $e) {
            report($e);

            return __('qalam-captcha::messages.unavailable');
        }
    }

    public function secret(string $key): ?string
    {
        return $this->plugin->secret($key);
    }

    public function messages(): array
    {
        $messages = collect(['complete', 'answer', 'refresh', 'image_alt', 'verifying', 'verified', 'error', 'retry', 'label'])
            ->mapWithKeys(fn (string $key) => [$key => __('qalam-captcha::messages.'.$key)])
            ->all();

        if ($this->providerKey() === 'math') {
            $messages['answer'] = __('qalam-captcha::messages.answer_math');
        }

        return $messages;
    }

    public function version(): string
    {
        $hash = @md5_file($this->plugin->path('resources/captcha.js'));

        return is_string($hash) ? substr($hash, 0, 10) : '1';
    }

    /** Provider "action" names allow letters, digits, - and _ only. */
    public static function action(string $context): string
    {
        return mb_substr('qalam_'.preg_replace('/[^A-Za-z0-9_-]+/', '_', $context), 0, 32);
    }
}
