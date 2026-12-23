import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'

const memorisationSource = readFileSync(
  new URL('../../resources/js/views/Memorisation.js', import.meta.url),
  'utf8'
)
const swSource = readFileSync(
  new URL('../../public/sw.js', import.meta.url),
  'utf8'
)

function extractNormalizeAudioUrl() {
  const match = memorisationSource.match(
    /normalizeAudioUrl\(url\) \{\n(?<body>[\s\S]*?)\n    \},/
  )
  assert.ok(match?.groups?.body, 'normalizeAudioUrl body should exist')
  // eslint-disable-next-line no-new-func
  return new Function('url', `${match.groups.body}\n`)
}

describe('audio playback guards', () => {
  const sessionAudioSource = readFileSync(
    new URL('../../resources/js/scripts/audio/sessionAudioPlayer.js', import.meta.url),
    'utf8'
  )

  it('ignores MEDIA_ERR_ABORTED in wait/error handlers', () => {
    assert.match(memorisationSource, /isAudioLoadAbortError\(audio = null\) \{/)
    assert.match(
      memorisationSource,
      /waitForAudioElementReady\(audio, timeoutMs = 15000\) \{[\s\S]*isAudioLoadAbortError\(audio\)/
    )
    assert.match(
      memorisationSource,
      /this\.audioError = \(e, detail = null\) => \{[\s\S]*isAudioLoadAbortError\(audio\)/
    )
    assert.match(
      sessionAudioSource,
      /code === MEDIA_ERR_SRC_NOT_SUPPORTED && !src/,
      'empty-src MEDIA_ERR_SRC_NOT_SUPPORTED must be treated as benign'
    )
    assert.match(
      memorisationSource,
      /describeAudioMediaError\(audio = null\) \{/,
      'real audio failures should log structured MediaError details'
    )
    assert.doesNotMatch(
      memorisationSource,
      /nudge = setTimeout\(\(\) => \{[\s\S]*try \{ audio\.load\(\) \} catch/
    )
  })

  it('normalizes islamic.network relative audio paths', () => {
    const normalizeAudioUrl = extractNormalizeAudioUrl()
    assert.equal(
      normalizeAudioUrl('https://cdn.islamic.network/quran/audio/128/ar.minshawi/6234.mp3'),
      'https://cdn.islamic.network/quran/audio/128/ar.minshawi/6234.mp3'
    )
    assert.equal(
      normalizeAudioUrl('/quran/audio/128/ar.minshawi/6234.mp3'),
      'https://cdn.islamic.network/quran/audio/128/ar.minshawi/6234.mp3'
    )
    assert.equal(
      normalizeAudioUrl('/wbw/foo.mp3'),
      'https://verses.quran.com/wbw/foo.mp3'
    )
    assert.equal(
      normalizeAudioUrl('/audio/ayah/ar.alafasy/1.mp3'),
      '/audio/ayah/ar.alafasy/1.mp3'
    )
    assert.equal(
      normalizeAudioUrl('relative-without-host.mp3'),
      'relative-without-host.mp3'
    )
  })

  it('serves offline audio cache-first then network without stale API interception', () => {
    assert.match(
      swSource,
      /OFFLINE_AUDIO_CACHE/,
      'dedicated offline-audio cache bucket exists'
    )
    assert.match(
      swSource,
      /if \(isAudio \|\| url\.host === 'cdn\.islamic\.network' \|\| url\.pathname\.startsWith\('\/offline-audio\/'\)\)/,
      'CDN and learner offline packs bypass runtime HTML/JS caching'
    )
    assert.match(
      swSource,
      /const cached = await cache\.match\(request\)[\s\S]*return fetch\(request\)/,
      'cache hit returns stored audio; miss falls through to network'
    )
    assert.doesNotMatch(swSource, /cacheFirst\(request, AUDIO_CACHE\)/)
  })

  it('does not network-first intercept arbitrary same-origin API traffic', () => {
    assert.doesNotMatch(swSource, /isSameOrigin \|\| isQuranApi/)
    assert.match(swSource, /url\.pathname === '\/css\/vue-styles\.css'/)
  })

  it('networkFirst returns a response instead of rejecting the fetch event', () => {
    assert.match(swSource, /async function networkFirst/)
    assert.match(swSource, /catch \(error\) \{[\s\S]*if \(cached\) return cached/)
    assert.match(swSource, /status:\s*504,\s*statusText:\s*'Offline'/)
    assert.doesNotMatch(swSource, /async function networkFirst[\s\S]*?throw error/)
  })

  it('unlocks advanceLocked when cancelling the gap timer (prevents frozen transport)', () => {
    assert.match(
      memorisationSource,
      /clearPlaybackAdvanceTimer\(options = \{\}\) \{[\s\S]*options\.unlock[\s\S]*advanceLocked = false/
    )
    assert.match(
      memorisationSource,
      /async playVerse\([\s\S]*clearPlaybackAdvanceTimer\(\{\s*unlock:\s*true\s*\}\)/
    )
  })

  it('cancels stale playVerse work with a generation token', () => {
    assert.match(memorisationSource, /playGeneration:\s*0/)
    assert.match(memorisationSource, /beginPlaybackGeneration\(\)/)
    assert.match(
      memorisationSource,
      /async playVerse\([\s\S]*playGeneration = this\.beginPlaybackGeneration\(\)[\s\S]*playGeneration !== this\.playGeneration/
    )
  })

  it('attaches fallback ayah audio when Play is pressed without a source', () => {
    assert.match(memorisationSource, /ensureVerseAudioUrl\(verse/)
    assert.match(memorisationSource, /pickAyahAudioDownloadUrl\(/)
    assert.match(memorisationSource, /buildAyahAudioDownloadAttempts\(/)
    assert.match(memorisationSource, /async fetchAyahAudioBlob\(sourceUrl\)/)
    assert.match(memorisationSource, /async downloadVerseAudio\(verse\)[\s\S]*startOfflineAudioDownload/)
    assert.match(memorisationSource, /ensureLiveSessionAudioAttached\(\)/)
    assert.match(memorisationSource, /toPlayableAudioUrl\(/)
    assert.match(memorisationSource, /listAyahAudioCandidates\(/)
    assert.match(memorisationSource, /attachMainAudioSource\(/)
    assert.match(
      memorisationSource,
      /togglePlay\(\) \{[\s\S]*isMainAudioReady[\s\S]*playQueueEntry\(entry, \{ force: true/,
    )
    assert.match(
      memorisationSource,
      /async playVerse\([\s\S]*listAyahAudioCandidates\(verse\)/,
    )
  })

  it('plays same-origin ayah audio first and keeps local paths local', () => {
    const normalizeAudioUrl = extractNormalizeAudioUrl()
    assert.equal(
      normalizeAudioUrl('/audio/ayah/ar.alafasy/1.mp3'),
      '/audio/ayah/ar.alafasy/1.mp3',
    )
    assert.equal(
      normalizeAudioUrl('/memorisation/audio-download?url=https://cdn.islamic.network/quran/audio/128/ar.alafasy/1.mp3'),
      '/memorisation/audio-download?url=https://cdn.islamic.network/quran/audio/128/ar.alafasy/1.mp3',
    )
    assert.match(memorisationSource, /bundledAyahAudioUrl\(/)
    assert.match(memorisationSource, /\/audio\/ayah\/\$\{encodeURIComponent\(id\)\}\/\$\{n\}\.mp3/)
    assert.match(
      memorisationSource,
      /audioLoadedMetadata = \(\) => \{[\s\S]*syncAudioUiState/,
    )
    assert.match(
      memorisationSource,
      /async playVerse\([\s\S]*await player\.play\(/,
    )
    assert.doesNotMatch(
      memorisationSource,
      /toPlayableAudioUrl\(url\) \{[\s\S]*mode=play/,
    )
  })

  it('recovers main-audio waiting/stalled freezes', () => {
    assert.match(memorisationSource, /onWaiting:\s*\(\) => this\.audioWaiting/)
    assert.match(memorisationSource, /onStalled:\s*\(\) => this\.audioStalled/)
    assert.match(memorisationSource, /recoverStalledMainAudio\(\)/)
    assert.match(
      memorisationSource,
      /togglePlay\(\) \{[\s\S]*rewindIfEnded:\s*true/
    )
  })
})
