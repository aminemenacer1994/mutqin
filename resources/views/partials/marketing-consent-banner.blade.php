@if (request()->boolean('mutqin_embed') || request()->headers->get('Sec-Fetch-Dest') === 'iframe')
@else
<div id="mutqin-marketing-consent" class="mutqin-marketing-consent" hidden role="dialog" aria-labelledby="mutqin-marketing-consent-title" aria-describedby="mutqin-marketing-consent-body">
    <div class="mutqin-marketing-consent__copy">
        <p id="mutqin-marketing-consent-title" class="mutqin-marketing-consent__title">{{ __('ui.marketing_consent_title') }}</p>
        <p id="mutqin-marketing-consent-body" class="mutqin-marketing-consent__body">{{ __('ui.marketing_consent_body') }}</p>
        <a href="{{ route('privacy') }}">{{ __('ui.marketing_consent_privacy') }}</a>
    </div>
    <div class="mutqin-marketing-consent__actions">
        <button type="button" id="mutqin-marketing-consent-decline" class="mutqin-marketing-consent__btn mutqin-marketing-consent__btn--quiet">{{ __('ui.marketing_consent_decline') }}</button>
        <button type="button" id="mutqin-marketing-consent-accept" class="mutqin-marketing-consent__btn">{{ __('ui.marketing_consent_accept') }}</button>
    </div>
</div>
<style>
.mutqin-marketing-consent {
    position: fixed;
    z-index: 12000;
    left: 16px;
    right: 16px;
    bottom: 16px;
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    align-items: center;
    justify-content: space-between;
    max-width: 720px;
    margin: 0 auto;
    padding: 16px 18px;
    border: 1px solid #d9d4c8;
    border-radius: 16px;
    background: #fff;
    color: #252c28;
    box-shadow: 0 12px 32px rgb(32 49 39 / 16%);
}
.mutqin-marketing-consent[hidden] { display: none !important; }
.mutqin-marketing-consent__title { margin: 0 0 4px; font-weight: 700; }
.mutqin-marketing-consent__body { margin: 0 0 6px; font-size: .9rem; }
.mutqin-marketing-consent__actions { display: flex; gap: 8px; }
.mutqin-marketing-consent__btn {
    min-height: 44px;
    padding: 0 14px;
    border: 0;
    border-radius: 10px;
    background: #234d3c;
    color: #fff;
    font-weight: 650;
}
.mutqin-marketing-consent__btn--quiet {
    background: #edf5ef;
    color: #234d3c;
}
[data-theme="dark"] .mutqin-marketing-consent {
    background: #1c2420;
    color: #f4f1ea;
    border-color: #3a4740;
}
</style>
@endif
