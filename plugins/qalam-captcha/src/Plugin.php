<?php

namespace QalamCaptcha;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use QalamCaptcha\Filament\SpamLog;

class Plugin extends BasePlugin
{
    private ?Captcha $captcha = null;

    private ?Spam $spam = null;

    public function register(): void
    {
        Hooks::filter('captcha.widget', fn (mixed $html, mixed $context = Captcha::OTHER) => is_string($html) && $html !== ''
            ? $html
            : $this->captcha()->widget(is_string($context) ? $context : Captcha::OTHER));

        Hooks::filter('captcha.verify', function (mixed $result, mixed $request = null, mixed $context = Captcha::OTHER) {
            if ($result !== null) {
                return $result;
            }

            return $this->captcha()->verify($request instanceof Request ? $request : request(), is_string($context) ? $context : Captcha::OTHER);
        });

        Hooks::filter('spam.check', function (mixed $result, mixed $submission = []) {
            if ($result !== null || ! is_array($submission) || ! $this->spam()->enabled()) {
                return $result;
            }

            return $this->spam()->check($submission)->toArray();
        });
    }

    public function adminPages(): array
    {
        return [SpamLog::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->call(fn () => $this->spam()->prune())->daily()->name('qalam-captcha:spam-prune');
    }

    public function captcha(): Captcha
    {
        return $this->captcha ??= new Captcha($this);
    }

    public function spam(): Spam
    {
        return $this->spam ??= new Spam($this);
    }
}
