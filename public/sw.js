// Keep in sync with config('mutqin.brand_icons.version') / App\Support\BrandIcons.
const BRAND_ICONS_VERSION = '20261124b';
const SHELL_CACHE = 'mutqin-shell-v102';
const RUNTIME_CACHE = 'mutqin-runtime-v100';
const OFFLINE_AUDIO_CACHE = 'mutqin-offline-audio-v1';

// Precache icons/manifest only — never HTML shells (stale HTML → deleted Mix chunks).
const icon = (path) => `${path}?v=${BRAND_ICONS_VERSION}`;
const SHELL_URLS = [
  icon('/manifest.webmanifest'),
  icon('/favicon.ico'),
  icon('/favicon.svg'),
  icon('/favicon-512.png'),
  icon('/icons/icon-128.png'),
  icon('/icons/icon-144.png'),
  icon('/icons/icon-152.png'),
  icon('/icons/icon-167.png'),
  icon('/icons/apple-touch-icon.png'),
  icon('/icons/icon-192.png'),
  icon('/icons/icon-256.png'),
  icon('/icons/icon-384.png'),
  icon('/icons/icon-512.png'),
  icon('/icons/icon-512-maskable.png')
];

self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(SHELL_CACHE).then(cache => cache.addAll(SHELL_URLS)).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys().then(keys => Promise.all(
      keys
        .filter(key => ![SHELL_CACHE, RUNTIME_CACHE, OFFLINE_AUDIO_CACHE].includes(key))
        .map(key => caches.delete(key))
    )).then(() => self.clients.claim())
  );
});

self.addEventListener('message', event => {
  const data = event.data || {};
  if (data === 'SKIP_WAITING' || data.type === 'SKIP_WAITING') {
    self.skipWaiting();
    return;
  }
  if (data === 'CLEAR_CACHES' || data.type === 'CLEAR_CACHES') {
    event.waitUntil(
      caches.keys().then(keys => Promise.all(keys.map(key => caches.delete(key))))
    );
  }
});

async function networkFirst(request, cacheName) {
  const cache = await caches.open(cacheName);
  try {
    const response = await fetch(request);
    if (response && response.ok) await cache.put(request, response.clone());
    return response;
  } catch (error) {
    const cached = await cache.match(request);
    if (cached) return cached;
    // Do not reject the SW fetch event — that surfaces as uncaught Failed to fetch.
    try {
      return await fetch(request);
    } catch {
      return cached || new Response('', { status: 504, statusText: 'Offline' });
    }
  }
}

async function cacheFirstHashedAsset(request) {
  const cache = await caches.open(RUNTIME_CACHE);
  const cached = await cache.match(request);
  if (cached) return cached;
  const response = await fetch(request);
  if (response && response.ok) await cache.put(request, response.clone());
  return response;
}

self.addEventListener('fetch', event => {
  const { request } = event;
  if (request.method !== 'GET') return;

  const url = new URL(request.url);
  const isDocument = request.mode === 'navigate' || request.destination === 'document';
  const isSameOrigin = url.origin === self.location.origin;
  const isHashedBuildAsset = isSameOrigin && (
    /\.[a-f0-9]{8}\.js$/i.test(url.pathname)
    || /\.[a-f0-9]{8}\.css$/i.test(url.pathname)
  );
  const isUnhashedMixJs = isSameOrigin
    && /^\/js\/[a-z0-9_-]+\.js$/i.test(url.pathname)
    && !/\.[a-f0-9]{8}\.js$/i.test(url.pathname);
  const isUnhashedMixCss = isSameOrigin
    && /^\/css\/[a-z0-9_-]+\.css$/i.test(url.pathname)
    && !/\.[a-f0-9]{8}\.css$/i.test(url.pathname);
  const isEntryBuildAsset = isSameOrigin && (
    url.pathname === '/js/app.js'
    || url.pathname === '/js/memorisation.js'
    || url.pathname === '/css/app.css'
    || url.pathname === '/css/vue-styles.css'
    || url.pathname === '/css/teacher-dashboard.css'
    || url.pathname === '/mix-manifest.json'
    || url.pathname === '/sw.js'
    || isUnhashedMixJs
    || isUnhashedMixCss
  );
  const isAudio = request.destination === 'audio' || /audio|mp3|opus|webm/i.test(url.pathname);
  const isManifestOrIcon = isSameOrigin && (
    url.pathname === '/manifest.webmanifest'
    || url.pathname === '/favicon.ico'
    || url.pathname === '/favicon.svg'
    || url.pathname.startsWith('/favicon-')
    || url.pathname.startsWith('/icons/')
  );

  // HTML must always hit the network so Mix entry ?id= hashes stay current.
  if (isDocument) {
    event.respondWith(fetch(request, { cache: 'no-store' }));
    return;
  }

  // Entry bundles + manifest rewrite in place — never long-cache via SW.
  if (isEntryBuildAsset) {
    event.respondWith(fetch(request, { cache: 'no-store' }));
    return;
  }

  // Contenthashed chunks are immutable — cache-first is safe.
  if (isHashedBuildAsset) {
    event.respondWith(cacheFirstHashedAsset(request));
    return;
  }

  if (isManifestOrIcon) {
    event.respondWith(networkFirst(request, SHELL_CACHE));
    return;
  }

  if (isAudio || url.host === 'cdn.islamic.network' || url.pathname.startsWith('/offline-audio/')) {
    event.respondWith((async () => {
      try {
        const cache = await caches.open(OFFLINE_AUDIO_CACHE);
        const cached = await cache.match(request);
        if (cached) return cached;
      } catch (_) { /* playback falls through to the network */ }
      return fetch(request);
    })());
    return;
  }

  // Do not intercept API, auth, or other dynamic same-origin traffic — SW caching
  // caused Failed to fetch / boot failures on https://mutqin.ai.
});
