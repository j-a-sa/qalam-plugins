<x-filament-panels::page>
    @php($t = fn (string $key, array $replace = []) => __('qalam-captcha::messages.'.$key, $replace))
    <x-filament::section>
        <p style="margin:0">{{ $t('spam_log_total', ['count' => $total]) }}</p>
        @if ($settings)
            <p style="margin:.5rem 0 0"><a href="{{ $settings }}" style="text-decoration:underline">{{ $t('spam_log_settings') }}</a></p>
        @endif
    </x-filament::section>
    @if ($contexts !== [])
        <div style="display:grid;gap:1.5rem;grid-template-columns:repeat(auto-fit,minmax(18rem,1fr))">
            <x-filament::section :heading="$t('spam_log_by_context')">
                <table style="width:100%;border-collapse:collapse">
                    @foreach ($contexts as $context => $count)
                        <tr><td style="padding:.35rem 0" dir="ltr">{{ $context }}</td><td style="padding:.35rem 0;text-align:end;font-weight:600">{{ $count }}</td></tr>
                    @endforeach
                </table>
            </x-filament::section>
            <x-filament::section :heading="$t('spam_log_by_reason')">
                <table style="width:100%;border-collapse:collapse">
                    @foreach ($reasons as $label => $count)
                        <tr><td style="padding:.35rem 0">{{ $label }}</td><td style="padding:.35rem 0;text-align:end;font-weight:600">{{ $count }}</td></tr>
                    @endforeach
                </table>
            </x-filament::section>
        </div>
    @endif
</x-filament-panels::page>
