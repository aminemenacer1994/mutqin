@php
    $gaId = trim((string) config('services.google_analytics.measurement_id'));
    $gaEnabled = (bool) config('services.google_analytics.enabled')
        && $gaId !== ''
        && (bool) preg_match('/^G-[A-Z0-9]+$/', $gaId)
        && ! request()->boolean('mutqin_embed');
@endphp
@if ($gaEnabled)
    <!-- Google tag (gtag.js) -->
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        (function () {
            var started = false;
            function permitted() {
                return window.mutqinMarketingConsent === true
                    && !(typeof navigator !== 'undefined' && navigator.globalPrivacyControl === true);
            }
            function load() {
                if (!permitted() || started) return;
                started = true;
                var script = document.createElement('script');
                script.async = true;
                script.src = 'https://www.googletagmanager.com/gtag/js?id={{ $gaId }}';
                document.head.appendChild(script);
                gtag('js', new Date());
                gtag('config', @json($gaId));
            }
            window.addEventListener('mutqin:marketing-consent', load);
            load();
        })();
    </script>
@endif
