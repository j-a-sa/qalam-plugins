<div class="qc">
    @include('qalam-courses::styles')
    <div class="qc-cert">
        <p style="margin:0;letter-spacing:.05em;opacity:.7">{{ $signature }}</p>
        <h1>{{ __('qalam-courses::messages.certificate') }}</h1>
        <p style="margin:0">{{ __('qalam-courses::messages.certify') }}</p>
        <p class="qc-name">{{ $name }}</p>
        <p style="margin:0">{{ __('qalam-courses::messages.completed_course') }}</p>
        <p class="qc-course">{{ __('qalam-courses::messages.course_quoted', ['course' => $course]) }}</p>
        <p style="margin:0">{{ $date }}</p>
        <small>{{ __('qalam-courses::messages.verify', ['code' => $code]) }}<br><span dir="ltr">{{ $url }}</span></small>
    </div>
    <p class="qc-print" style="text-align:center;margin-top:1rem"><button type="button" class="qc-btn" data-qc-print>{{ __('qalam-courses::messages.print') }}</button></p>
    <script nonce="{{ \App\Core\Security\Csp::nonce() }}">document.querySelector('[data-qc-print]').addEventListener('click', function () { window.print(); });</script>
</div>
