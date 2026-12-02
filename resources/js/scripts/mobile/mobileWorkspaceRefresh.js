import { attachMobilePullRefresh, nativeDocumentRefreshReliable, readCoarseMobileShell } from './mobilePullRefresh.js'
import { isMobileRefreshBlocked } from './mobileRefreshGuards.js'
import {
  captureMobileScrollSnapshot,
  consumeStashedMobileScroll,
  restoreMobileScrollSnapshot,
  stashMobileScrollForNativeReload,
} from './mobileScrollSnapshot.js'
import { startMemorisationRefreshGuards } from './memorisationRefreshGuards.js'

/**
 * @param {{
 *   enabled?: () => boolean,
 *   isBlocked?: () => boolean,
 *   refresh: () => void | Promise<void>,
 *   onNativeReloadRestore?: () => void,
 * }} options
 */
export function installMobileWorkspaceRefresh(options) {
  if (typeof window === 'undefined') return () => {}

  const enabled = options.enabled || (() => readCoarseMobileShell())
  const isBlocked = options.isBlocked || (() => isMobileRefreshBlocked())
  const refresh = options.refresh

  const stashed = consumeStashedMobileScroll()
  if (stashed) {
    restoreMobileScrollSnapshot(stashed)
    options.onNativeReloadRestore?.()
  }

  const stopMemGuards = startMemorisationRefreshGuards()

  const stopPtr = attachMobilePullRefresh({
    enabled,
    isBlocked,
    async onRefresh() {
      const snapshot = captureMobileScrollSnapshot()
      await refresh()
      restoreMobileScrollSnapshot(snapshot)
    },
  })

  const onPageShow = (event) => {
    if (!enabled()) return
    if (event.persisted) {
      void (async () => {
        if (isBlocked()) return
        const snapshot = captureMobileScrollSnapshot()
        await refresh()
        restoreMobileScrollSnapshot(snapshot)
      })()
    }
  }

  const onBeforeUnload = () => {
    if (!nativeDocumentRefreshReliable() || isBlocked()) return
    stashMobileScrollForNativeReload()
  }

  window.addEventListener('pageshow', onPageShow)
  window.addEventListener('beforeunload', onBeforeUnload)

  return () => {
    stopPtr()
    stopMemGuards()
    window.removeEventListener('pageshow', onPageShow)
    window.removeEventListener('beforeunload', onBeforeUnload)
  }
}