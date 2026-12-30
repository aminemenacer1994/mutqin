@if (request()->boolean('mutqin_embed') || request()->headers->get('Sec-Fetch-Dest') === 'iframe')
@else
{{-- Cookies/analytics banner intentionally not rendered. --}}
@endif
