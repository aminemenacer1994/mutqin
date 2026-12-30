@if (request()->boolean('mutqin_embed') || request()->headers->get('Sec-Fetch-Dest') === 'iframe')
{{-- Skip the marketing consent banner in embedded previews. --}}
@else
<script>
(function () {
    var KEY = 'mutqin_marketing_consent';
    function readStored() {
        try {
            var value = window.localStorage.getItem(KEY);
            if (value === 'granted') return true;
            if (value === 'denied') return false;
        } catch (e) {}
        return null;
    }
    function apply(granted) {
        window.mutqinMarketingConsent = granted === true;
        try {
            window.localStorage.setItem(KEY, granted === true ? 'granted' : 'denied');
        } catch (e) {}
        window.dispatchEvent(new CustomEvent('mutqin:marketing-consent', {
            detail: { granted: granted === true }
        }));
        var banner = document.getElementById('mutqin-marketing-consent');
        if (banner) banner.hidden = true;
    }
    window.mutqinSetMarketingConsent = apply;
    var stored = readStored();
    window.mutqinMarketingConsent = stored;
    function mountBanner() {
        if (stored !== null) return;
        if (typeof navigator !== 'undefined' && navigator.globalPrivacyControl === true) {
            apply(false);
            return;
        }
        var banner = document.getElementById('mutqin-marketing-consent');
        if (!banner) return;
        banner.hidden = false;
        var accept = document.getElementById('mutqin-marketing-consent-accept');
        var decline = document.getElementById('mutqin-marketing-consent-decline');
        if (accept) accept.addEventListener('click', function () { apply(true); });
        if (decline) decline.addEventListener('click', function () { apply(false); });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mountBanner);
    } else {
        mountBanner();
    }
})();
</script>
@endif
