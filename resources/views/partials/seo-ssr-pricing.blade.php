@php
    $catalogue = app(\App\Support\Billing\Catalogue::class)->uiPayload();
    $free = $catalogue['plans']['free'];
    $premium = $catalogue['plans']['premium'];
    $plus = $catalogue['plans']['premium_plus'];
    $symbol = $catalogue['currency_symbol'];
@endphp
<article class="seo-ssr">
    <h1>Choose your plan</h1>
    <p>Mutqin Free is {{ $symbol }}0 forever. Premium is {{ $premium['prices']['year']['formatted'] }} billed yearly, or {{ $premium['prices']['month']['formatted'] }} a month. Premium Plus is {{ $plus['prices']['year']['formatted'] }} billed yearly, or {{ $plus['prices']['month']['formatted'] }} a month. Yearly billing is {{ $catalogue['annual_savings_percent'] }}% less than twelve monthly payments. A 7-day Premium Plus trial is offered only to eligible signed-in accounts.</p>
    <h2>Free — {{ $symbol }}0 forever</h2>
    <ul>
        <li>AI recitation checks — {{ $free['allowances']['ai_checks_per_day']['limit'] }}/day</li>
        <li>Memorisation tools — Essential</li>
        <li>Saved sessions — {{ $free['allowances']['saved_sessions']['limit'] }}</li>
        <li>Find an Ayah — {{ $free['allowances']['ayah_searches_per_day']['limit'] }}/day</li>
        <li>Translation — Included</li>
        <li>Transliteration — Included</li>
        <li>Analytics — Basic</li>
    </ul>
    <h2>Premium — {{ $premium['prices']['year']['formatted'] }} billed yearly</h2>
    <ul>
        <li>Everything in Free</li>
        <li>AI recitation checks — {{ $premium['allowances']['ai_checks_per_day']['limit'] }}/day</li>
        <li>Memorisation tools — Advanced</li>
        <li>Saved sessions — {{ $premium['allowances']['saved_sessions']['limit'] }}</li>
        <li>Find an Ayah — {{ $premium['allowances']['ayah_searches_per_day']['limit'] }}/day</li>
        <li>Analytics — Advanced</li>
        <li>Identify weak ayahs — Included</li>
    </ul>
    <h2>Premium Plus — {{ $plus['prices']['year']['formatted'] }} billed yearly</h2>
    <ul>
        <li>Everything in Premium</li>
        <li>AI recitation checks — Unlimited</li>
        <li>Saved sessions — Unlimited</li>
        <li>Find an Ayah — Unlimited</li>
        <li>Offline audio downloads — Included</li>
    </ul>
</article>