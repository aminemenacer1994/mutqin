@if (request()->boolean('mutqin_embed') || request()->headers->get('Sec-Fetch-Dest') === 'iframe')
{{-- Skip marketing consent in embedded previews. --}}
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
    }
    window.mutqinSetMarketingConsent = apply;
    var stored = readStored();
    if (stored === null) {
        // Banner removed: default to essential-only (denied) without prompting.
        apply(false);
        return;
    }
    window.mutqinMarketingConsent = stored;
    window.dispatchEvent(new CustomEvent('mutqin:marketing-consent', {
        detail: { granted: stored === true }
    }));
})();
</script>
@endif
