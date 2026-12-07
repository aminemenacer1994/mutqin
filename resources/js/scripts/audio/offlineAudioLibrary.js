import { HAFS_AYAH_COUNTS_PER_SURAH } from '../mutashabihat/hafsAyahCounts.js'

export const OFFLINE_AUDIO_CACHE = 'mutqin-offline-audio-v1'
const DB_NAME = 'mutqin-offline-audio'
const DB_VERSION = 1

/** Reciters the audio proxy is allowed to fetch. Keep aligned with memorisationRuntime. */
export const LICENSED_RECITERS = Object.freeze([
  'ar.alafasy',
  'ar.abdulbasitmurattal',
  'ar.abdurrahmaansudais',
  'ar.hanirifai',
  'ar.husary',
  'ar.minshawi',
  'ar.saoodshuraym',
  'ar.shaatree',
  'ar.mahermuaiqly',
  'ar.hudhaify',
  'ar.abdullahbasfar',
  'ar.muhammadayyoub',
  'ar.muhammadjibreel',
  'ar.ahmedajamy',
  'ar.husarymujawwad',
  'ar.minshawimujawwad',
  'ar.abdulsamad',
  'ar.ibrahimakhbar',
  'ar.parhizgar',
  'ar.aymanswoaid',
])

const jobs = new Map()

export function isLicensedReciter(reciter) {
  return LICENSED_RECITERS.includes(String(reciter || '').trim())
}

export function surahAyahCount(surah) {
  const index = Number(surah) - 1
  return Number(HAFS_AYAH_COUNTS_PER_SURAH[index] || 0)
}

export function globalAyahNumber(surah, ayah) {
  const s = Number(surah)
  const a = Number(ayah)
  const max = surahAyahCount(s)
  if (!Number.isInteger(s) || !Number.isInteger(a) || s < 1 || s > 114 || a < 1 || a > max) return 0
  let offset = 0
  for (let i = 1; i < s; i += 1) offset += surahAyahCount(i)
  return offset + a
}

export function packId(reciter, surah) {
  return `${String(reciter || '').trim()}:${Number(surah)}`
}

export function formatBytes(bytes) {
  const size = Math.max(0, Number(bytes) || 0)
  if (size < 1024) return `${size} B`
  if (size < 1024 * 1024) return `${(size / 1024).toFixed(size < 10 * 1024 ? 1 : 0)} KB`
  return `${(size / (1024 * 1024)).toFixed(1)} MB`
}

export function playbackFromSnapshot(snapshot, now = Date.now()) {
  const features = snapshot?.features || {}
  const graceDays = Number(snapshot?.offline_audio_grace_days ?? 7)
  if (features.offline_audio === true) {
    return { download: true, playback: true, graceUntil: null, graceDays }
  }
  const until = snapshot?.offline_audio_grace_until || null
  const graceMs = until ? Date.parse(until) : NaN
  const inGrace = Number.isFinite(graceMs) && graceMs > now
  return {
    download: false,
    playback: inGrace,
    graceUntil: inGrace ? until : null,
    graceDays,
  }
}

function openDb() {
  return new Promise((resolve, reject) => {
    if (typeof indexedDB === 'undefined') {
      reject(new Error('storage_unavailable'))
      return
    }
    const request = indexedDB.open(DB_NAME, DB_VERSION)
    request.onupgradeneeded = () => {
      const db = request.result
      if (!db.objectStoreNames.contains('packs')) db.createObjectStore('packs', { keyPath: 'id' })
      if (!db.objectStoreNames.contains('ayahs')) db.createObjectStore('ayahs', { keyPath: 'id' })
      if (!db.objectStoreNames.contains('meta')) db.createObjectStore('meta', { keyPath: 'id' })
    }
    request.onsuccess = () => resolve(request.result)
    request.onerror = () => reject(request.error || new Error('storage_unavailable'))
  })
}

function requestToPromise(request) {
  return new Promise((resolve, reject) => {
    request.onsuccess = () => resolve(request.result)
    request.onerror = () => reject(request.error || new Error('storage_unavailable'))
  })
}

async function withStore(name, mode, fn) {
  const db = await openDb()
  try {
    const tx = db.transaction(name, mode)
    const result = await fn(tx.objectStore(name))
    await new Promise((resolve, reject) => {
      tx.oncomplete = () => resolve()
      tx.onerror = () => reject(tx.error || new Error('storage_unavailable'))
      tx.onabort = () => reject(tx.error || new Error('storage_unavailable'))
    })
    return result
  } finally {
    db.close()
  }
}

async function putRecord(store, record) {
  return withStore(store, 'readwrite', (objectStore) => requestToPromise(objectStore.put(record)))
}

async function getRecord(store, id) {
  return withStore(store, 'readonly', (objectStore) => requestToPromise(objectStore.get(id)))
}

async function allRecords(store) {
  return withStore(store, 'readonly', (objectStore) => requestToPromise(objectStore.getAll()))
}

async function deleteRecord(store, id) {
  return withStore(store, 'readwrite', (objectStore) => requestToPromise(objectStore.delete(id)))
}

function cacheUrl(reciter, globalAyah) {
  return new URL(`/offline-audio/${encodeURIComponent(reciter)}/${globalAyah}.mp3`, window.location.origin).href
}

async function openAudioCache() {
  if (typeof caches === 'undefined') throw Object.assign(new Error('storage_unavailable'), { code: 'storage_unavailable' })
  return caches.open(OFFLINE_AUDIO_CACHE)
}

async function sha256(blob) {
  if (!globalThis.crypto?.subtle) return ''
  const digest = await crypto.subtle.digest('SHA-256', await blob.arrayBuffer())
  return [...new Uint8Array(digest)].map((byte) => byte.toString(16).padStart(2, '0')).join('')
}

function storageError(error) {
  const name = String(error?.name || '')
  if (name === 'QuotaExceededError' || /quota/i.test(String(error?.message || ''))) {
    return Object.assign(new Error('storage_full'), { code: 'storage_full' })
  }
  if (error?.name === 'AbortError') return Object.assign(new Error('paused'), { code: 'paused' })
  return error
}

export async function refreshDecision() {
  const online = typeof navigator === 'undefined' || navigator.onLine !== false
  if (!online) return readStoredDecision()
  try {
    const response = await fetch('/api/entitlements', {
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    })
    if (!response.ok) throw new Error('entitlement')
    const payload = await response.json()
    const snapshot = payload?.entitlements || payload
    if (typeof window !== 'undefined') window.mutqinEntitlements = snapshot
    const decision = playbackFromSnapshot(snapshot)
    await putRecord('meta', { id: 'entitlement', ...decision, checkedAt: new Date().toISOString() })
    return decision
  } catch (_) {
    return readStoredDecision()
  }
}

export async function readStoredDecision() {
  try {
    const stored = await getRecord('meta', 'entitlement')
    if (stored?.checkedAt) {
      return playbackFromSnapshot({
        features: { offline_audio: stored.download === true },
        offline_audio_grace_until: stored.graceUntil,
        offline_audio_grace_days: stored.graceDays,
        offline_audio_playback: stored.playback === true,
      })
    }
  } catch (_) { /* storage can be unavailable in private mode */ }
  if (typeof window !== 'undefined' && window.mutqinEntitlements) {
    return playbackFromSnapshot(window.mutqinEntitlements)
  }
  return { download: false, playback: false, graceUntil: null, graceDays: 7 }
}

async function writePack(pack) {
  await putRecord('packs', pack)
  return pack
}

export async function listPacks() {
  let packs = []
  try {
    packs = await allRecords('packs')
  } catch (_) {
    return []
  }
  const cache = typeof caches === 'undefined' ? null : await caches.open(OFFLINE_AUDIO_CACHE).catch(() => null)
  const next = []
  for (const pack of packs) {
    if (!pack || pack.status !== 'downloaded') {
      next.push(pack)
      continue
    }
    const sample = cache ? await cache.match(cacheUrl(pack.reciter, globalAyahNumber(pack.surah, 1))) : null
    next.push(sample ? pack : { ...pack, status: 'evicted', error: 'evicted' })
  }
  return next.sort((a, b) => String(b.updatedAt || '').localeCompare(String(a.updatedAt || '')))
}

export function pauseDownload(id) {
  const job = jobs.get(id)
  if (!job) return false
  job.controller.abort()
  return true
}

export async function deletePack(id) {
  pauseDownload(id)
  const pack = await getRecord('packs', id).catch(() => null)
  if (pack && typeof caches !== 'undefined') {
    const cache = await caches.open(OFFLINE_AUDIO_CACHE)
    const total = surahAyahCount(pack.surah)
    for (let ayah = 1; ayah <= total; ayah += 1) {
      const global = globalAyahNumber(pack.surah, ayah)
      await cache.delete(cacheUrl(pack.reciter, global))
      await deleteRecord('ayahs', `${pack.reciter}:${global}`).catch(() => {})
    }
  }
  await deleteRecord('packs', id).catch(() => {})
}

async function storeAyah(reciter, surah, ayah, blob) {
  const global = globalAyahNumber(surah, ayah)
  const hash = await sha256(blob)
  const cache = await openAudioCache()
  const url = cacheUrl(reciter, global)
  await cache.put(url, new Response(blob, {
    headers: {
      'Content-Type': 'audio/mpeg',
      'Content-Length': String(blob.size),
      'X-Content-Sha256': hash,
    },
  }))
  const stored = await cache.match(url)
  const storedBlob = stored ? await stored.blob() : null
  const storedHash = storedBlob ? await sha256(storedBlob) : ''
  if (!storedBlob || storedBlob.size !== blob.size || (hash && storedHash !== hash)) {
    await cache.delete(url)
    throw Object.assign(new Error('integrity'), { code: 'integrity' })
  }
  await putRecord('ayahs', {
    id: `${reciter}:${global}`,
    packId: packId(reciter, surah),
    surah: Number(surah),
    ayah: Number(ayah),
    bytes: blob.size,
    sha256: hash,
  })
  return { bytes: blob.size, sha256: hash }
}

export async function downloadPack({
  reciter,
  surah,
  surahName = '',
  reciterName = '',
  ayahs = null,
  onProgress = null,
} = {}) {
  const edition = String(reciter || '').trim()
  const chapter = Number(surah)
  if (!isLicensedReciter(edition) || surahAyahCount(chapter) < 1) {
    throw Object.assign(new Error('unlicensed'), { code: 'unlicensed' })
  }
  const decision = await refreshDecision()
  if (!decision.download) throw Object.assign(new Error('plan_required'), { code: 'plan_required' })

  const id = packId(edition, chapter)
  const existing = await getRecord('packs', id).catch(() => null)
  const wanted = (Array.isArray(ayahs) && ayahs.length ? ayahs : range(1, surahAyahCount(chapter)))
    .map((ayah) => Number(ayah))
    .filter((ayah) => ayah >= 1 && ayah <= surahAyahCount(chapter))
  if (existing?.status === 'downloaded' && !ayahs) {
    onProgress?.(existing)
    return existing
  }

  const controller = new AbortController()
  jobs.set(id, { controller })
  let bytes = Number(existing?.bytes || 0)
  let completed = 0
  const total = wanted.length
  let pack = await writePack({
    id,
    reciter: edition,
    reciterName,
    surah: chapter,
    surahName: surahName || `Surah ${chapter}`,
    status: 'downloading',
    completed: 0,
    total,
    bytes,
    updatedAt: new Date().toISOString(),
    error: '',
  })
  onProgress?.(pack)

  try {
    for (const ayah of wanted) {
      const global = globalAyahNumber(chapter, ayah)
      const saved = await getRecord('ayahs', `${edition}:${global}`).catch(() => null)
      const cache = await openAudioCache()
      const cached = await cache.match(cacheUrl(edition, global))
      if (saved?.sha256 && cached) {
        completed += 1
        continue
      }
      const remote = `https://cdn.islamic.network/quran/audio/128/${edition}/${global}.mp3`
      const filename = `surah-${chapter}-ayah-${ayah}.mp3`
      const response = await fetch(`/memorisation/audio-download?url=${encodeURIComponent(remote)}&filename=${encodeURIComponent(filename)}`, {
        credentials: 'same-origin',
        signal: controller.signal,
        headers: { Accept: 'audio/mpeg,*/*' },
      })
      if (response.status === 401 || response.status === 403) {
        throw Object.assign(new Error('plan_required'), { code: 'plan_required' })
      }
      if (!response.ok) throw Object.assign(new Error('download_failed'), { code: 'download_failed' })
      const blob = await response.blob()
      if (!blob || blob.size < 128) throw Object.assign(new Error('download_failed'), { code: 'download_failed' })
      const type = String(blob.type || response.headers.get('content-type') || '')
      if (type && !/audio|octet-stream/i.test(type)) {
        throw Object.assign(new Error('download_failed'), { code: 'download_failed' })
      }
      const stored = await storeAyah(edition, chapter, ayah, blob)
      bytes += stored.bytes
      completed += 1
      pack = await writePack({
        ...pack,
        status: 'downloading',
        completed,
        total,
        bytes,
        updatedAt: new Date().toISOString(),
      })
      onProgress?.(pack)
    }
    const fullSurah = !ayahs && completed >= surahAyahCount(chapter)
    pack = await writePack({
      ...pack,
      status: fullSurah || completed >= total ? 'downloaded' : 'partial',
      completed,
      total,
      bytes,
      updatedAt: new Date().toISOString(),
      error: '',
    })
    onProgress?.(pack)
    return pack
  } catch (error) {
    const wrapped = storageError(error)
    const paused = wrapped?.code === 'paused' || controller.signal.aborted
    pack = await writePack({
      ...pack,
      status: paused ? 'paused' : 'failed',
      completed,
      bytes,
      updatedAt: new Date().toISOString(),
      error: paused ? '' : (wrapped?.code || 'download_failed'),
    }).catch(() => pack)
    onProgress?.(pack)
    if (paused) return pack
    throw wrapped
  } finally {
    jobs.delete(id)
  }
}

function range(from, to) {
  const list = []
  for (let ayah = from; ayah <= to; ayah += 1) list.push(ayah)
  return list
}

export async function currentDecision() {
  const online = typeof navigator === 'undefined' || navigator.onLine !== false
  let stored = null
  try { stored = await getRecord('meta', 'entitlement') } catch (_) { stored = null }
  const age = stored?.checkedAt ? Date.now() - Date.parse(stored.checkedAt) : Number.POSITIVE_INFINITY
  if (online && (!stored || !Number.isFinite(age) || age > 15 * 60 * 1000)) {
    return refreshDecision()
  }
  return readStoredDecision()
}

async function cachedAyahBlob(reciter, surah, ayah) {
  if (typeof caches === 'undefined') return null
  const global = globalAyahNumber(surah, ayah)
  if (!global) return null
  const cache = await caches.open(OFFLINE_AUDIO_CACHE)
  const hit = await cache.match(cacheUrl(reciter, global))
  if (!hit) return null
  const blob = await hit.blob()
  const meta = await getRecord('ayahs', `${reciter}:${global}`).catch(() => null)
  if (meta?.bytes && blob.size !== Number(meta.bytes)) return null
  if (meta?.sha256) {
    const hash = await sha256(blob)
    if (hash && hash !== meta.sha256) return null
  }
  return blob
}

export async function localAyahUrl(reciter, surah, ayah) {
  const decision = await currentDecision()
  if (!decision.playback) return ''
  const blob = await cachedAyahBlob(reciter, surah, ayah)
  return blob ? URL.createObjectURL(blob) : ''
}

export async function savedAyahStatus(reciter, surah, ayah) {
  const decision = await currentDecision()
  const blob = await cachedAyahBlob(reciter, surah, ayah)
  return {
    saved: !!blob,
    playback: decision.playback === true,
    url: decision.playback && blob ? URL.createObjectURL(blob) : '',
  }
}
