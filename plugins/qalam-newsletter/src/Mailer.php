<?php

namespace QalamNewsletter;

use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use QalamNewsletter\Models\AutomationStep;
use QalamNewsletter\Models\Campaign;
use QalamNewsletter\Models\Subscriber;
use Throwable;

class Mailer
{
    public function __construct(private Plugin $plugin) {}

    public function siteTitle(): string
    {
        $title = qalam_setting('general.site_title', config('app.name'));

        return is_array($title) ? (string) ($title[app()->getLocale()] ?? reset($title)) : (string) $title;
    }

    public function confirm(Subscriber $subscriber): void
    {
        $locale = $subscriber->locale ?: app()->getLocale();
        $subject = __('qalam-newsletter::messages.confirm_subject', ['site' => $this->siteTitle()], $locale);
        $html = $this->layout($locale, $subject, view('qalam-newsletter::confirm', [
            'url' => $subscriber->confirmUrl(),
            'site' => $this->siteTitle(),
            'locale' => $locale,
        ])->render(), null);

        $this->send($subscriber->email, $subject, $html, null);
    }

    public function campaign(Campaign $campaign, Subscriber $subscriber): void
    {
        $this->send($subscriber->email, $campaign->subject, $this->campaignHtml($campaign, $subscriber), $subscriber);
    }

    public function campaignHtml(Campaign $campaign, Subscriber $subscriber): string
    {
        return $this->compose($subscriber, $campaign->subject, $campaign->preheader, (string) $campaign->body, $campaign->locale, $campaign->template, Tracking::CAMPAIGN, $campaign->id);
    }

    public function step(AutomationStep $step, Subscriber $subscriber): void
    {
        $this->send($subscriber->email, $step->subject, $this->stepHtml($step, $subscriber), $subscriber);
    }

    public function stepHtml(AutomationStep $step, Subscriber $subscriber): string
    {
        return $this->compose($subscriber, $step->subject, $step->preheader, (string) $step->body, $step->automation?->locale, $step->template, Tracking::STEP, $step->id);
    }

    public function compose(Subscriber $subscriber, string $subject, ?string $preheader, string $body, ?string $locale, ?string $template, ?string $kind = null, ?int $ref = null): string
    {
        $locale = $locale ?: $subscriber->locale ?: app()->getLocale();
        $body = strtr(self::html($body), [
            '{name}' => e($subscriber->name ?: __('qalam-newsletter::messages.reader', [], $locale)),
            '{email}' => e($subscriber->email),
        ]);

        if ($kind !== null && $ref !== null && $subscriber->exists && Tracking::enabled($this->plugin)) {
            $body = Tracking::rewrite($body, $kind, $ref, (int) $subscriber->id);
        }

        return $this->layout($locale, $subject, $body, $subscriber, $preheader, $template);
    }

    public static function html(string $body): string
    {
        try {
            $html = RichContentRenderer::make($body)->fileAttachmentsDisk('uploads')->toHtml();
        } catch (Throwable $e) {
            report($e);
            $html = $body;
        }

        $base = rtrim(url('/'), '/');

        return (string) preg_replace('~(\s(?:src|href))="/(?!/)~i', '$1="'.$base.'/', $html);
    }

    public function layout(string $locale, string $subject, string $body, ?Subscriber $subscriber, ?string $preheader = null, ?string $template = null): string
    {
        return (new Templates($this->plugin))->render(Templates::normalize($template), $locale, $subject, $body, $subscriber?->unsubscribeUrl(), $preheader);
    }

    private function send(string $to, string $subject, string $html, ?Subscriber $subscriber): void
    {
        $fromEmail = trim((string) $this->plugin->setting('from_email'));
        $fromName = trim((string) $this->plugin->setting('from_name')) ?: $this->siteTitle();

        Mail::html($html, function (Message $message) use ($to, $subject, $fromEmail, $fromName, $subscriber) {
            $message->to($to)->subject($subject);
            $message->from(filter_var($fromEmail, FILTER_VALIDATE_EMAIL) ? $fromEmail : (string) config('mail.from.address'), $fromName);

            if ($subscriber) {
                $headers = $message->getSymfonyMessage()->getHeaders();
                $headers->addTextHeader('List-Unsubscribe', '<'.$subscriber->unsubscribeUrl().'>');
                $headers->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            }
        });
    }
}
