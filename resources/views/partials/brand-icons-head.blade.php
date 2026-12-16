@php
    use App\Support\BrandIcons;

    $faviconTheme = $appTheme ?? 'light';
    $favicon32 = $faviconTheme === 'dark'
        ? BrandIcons::url('favicon-32x32-dark.png')
        : BrandIcons::url('favicon-32x32.png');
@endphp
<script>
    window.mutqinFaviconLight = @json(BrandIcons::url('favicon-32x32.png'));
    window.mutqinFaviconDark = @json(BrandIcons::url('favicon-32x32-dark.png'));
</script>
<link rel="manifest" href="{{ BrandIcons::url('manifest.webmanifest') }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ BrandIcons::url('icons/apple-touch-icon.png') }}">
<link rel="apple-touch-icon" sizes="167x167" href="{{ BrandIcons::url('icons/icon-167.png') }}">
<link rel="apple-touch-icon" sizes="152x152" href="{{ BrandIcons::url('icons/icon-152.png') }}">
<link rel="apple-touch-icon" sizes="144x144" href="{{ BrandIcons::url('icons/icon-144.png') }}">
<link id="appThemeFavicon" rel="icon" type="image/png" sizes="32x32" href="{{ $favicon32 }}">
<link rel="icon" type="image/png" sizes="512x512" href="{{ BrandIcons::url('favicon-512.png') }}">
<link rel="icon" type="image/png" sizes="192x192" href="{{ BrandIcons::url('favicon-192.png') }}">
<link rel="icon" type="image/png" sizes="96x96" href="{{ BrandIcons::url('favicon-96x96.png') }}">
<link rel="icon" type="image/png" sizes="48x48" href="{{ BrandIcons::url('favicon-48x48.png') }}">
<link rel="icon" type="image/png" sizes="32x32" href="{{ BrandIcons::url('favicon-32x32.png') }}">
<link rel="icon" type="image/png" sizes="16x16" href="{{ BrandIcons::url('favicon-16x16.png') }}">
<link rel="icon" type="image/png" sizes="128x128" href="{{ BrandIcons::url('icons/icon-128.png') }}">
<link rel="icon" type="image/png" sizes="144x144" href="{{ BrandIcons::url('icons/icon-144.png') }}">
<link rel="icon" type="image/png" sizes="192x192" href="{{ BrandIcons::url('icons/icon-192.png') }}">
<link rel="icon" type="image/png" sizes="256x256" href="{{ BrandIcons::url('icons/icon-256.png') }}">
<link rel="icon" type="image/png" sizes="384x384" href="{{ BrandIcons::url('icons/icon-384.png') }}">
<link rel="icon" type="image/png" sizes="512x512" href="{{ BrandIcons::url('icons/icon-512.png') }}">
<link rel="icon" type="image/svg+xml" href="{{ BrandIcons::url('icons/icon.svg') }}">
<link id="appThemeFaviconIco" rel="shortcut icon" href="{{ BrandIcons::url('favicon.ico') }}">
<link rel="icon" href="{{ BrandIcons::url('favicon.ico') }}" sizes="any">