<?php

namespace QalamForms;

use App\Plugins\Hooks;
use QalamForms\Models\Form;
use QalamForms\Payments\Payments;

class FormRenderer
{
    public const PLACEHOLDER = '/<div[^>]*data-qalam-form="([^"]+)"[^>]*><\/div>/u';

    public function __construct(private readonly Plugin $plugin) {}

    public function expand(string $html): string
    {
        if (! str_contains($html, 'data-qalam-form=')) {
            return $html;
        }

        return (string) preg_replace_callback(self::PLACEHOLDER, function (array $m) {
            $form = Form::query()->where('slug', html_entity_decode($m[1]))->where('is_active', true)->first();

            return $form ? $this->render($form) : '';
        }, $html);
    }

    public function render(Form $form): string
    {
        $sent = request()->query('form-sent') === $form->slug;
        $paying = $form->takesPayment();
        $fields = array_values(array_filter($form->localizedFields(), fn (array $field) => $paying || ! in_array($field['type'], Form::PAYMENT_TYPES, true)));
        $payment = (array) $form->payment;

        return view('qalam-forms::form', [
            'form' => $form,
            'sent' => $sent,
            'fields' => $fields,
            'submit' => $paying ? (Form::pick((array) ($form->submit_labels ?? []), app()->getLocale()) ?? (string) __('qalam-forms::messages.pay_submit')) : $form->submitLabel(),
            'pay' => $paying ? [
                'field' => ($payment['source'] ?? 'fixed') === 'field' ? (string) ($payment['field'] ?? '') : '',
                'fixed' => ($payment['source'] ?? 'fixed') === 'field' ? '' : Payments::format((int) Payments::minor($payment['amount'] ?? null)),
                'symbol' => \App\Core\Business\Currency::symbol(),
            ] : null,
            'success' => $form->successMessage(),
            'locale' => app()->getLocale(),
            'action' => route('qalam-forms.submit', $form->slug),
            'token' => \App\Core\Security\AntiBot::token(),
            'captcha' => (string) Hooks::applyFilters('captcha.widget', '', 'forms'),
            'dir' => qalam_dir(),
        ])->render();
    }
}
