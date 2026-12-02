import { http } from './learning'

export async function fetchProfileAvatarState(managedUserId = null) {
  const params = {}
  if (managedUserId) params.managed_user_id = managedUserId
  const { data } = await http.get('/profile/avatar', { params })
  return data
}

export async function uploadProfileAvatar(file, crop, managedUserId = null) {
  const form = new FormData()
  form.append('avatar', file)
  if (crop?.x != null) form.append('crop_x', String(crop.x))
  if (crop?.y != null) form.append('crop_y', String(crop.y))
  if (crop?.size != null) form.append('crop_size', String(crop.size))
  if (managedUserId) form.append('managed_user_id', String(managedUserId))
  const { data } = await http.post('/profile/avatar', form)
  return data
}

export function profileAvatarErrorMessage(error, fallback) {
  const errors = error?.response?.data?.errors
  if (errors && typeof errors === 'object') {
    const first = Object.values(errors).flat().find(Boolean)
    if (first) return String(first)
  }
  const message = error?.response?.data?.message
  if (message) return String(message)
  return fallback
}

export async function setProfileAvatarPreset(presetKey, managedUserId = null) {
  const body = { preset_key: presetKey }
  if (managedUserId) body.managed_user_id = managedUserId
  const { data } = await http.put('/profile/avatar/preset', body)
  return data
}

export async function removeProfileAvatar(managedUserId = null, clearExternal = false) {
  const params = {}
  if (managedUserId) params.managed_user_id = managedUserId
  if (clearExternal) params.clear_external = '1'
  const { data } = await http.delete('/profile/avatar', { params })
  return data
}

const AVATAR_DELIVERY_WIDTHS = Object.freeze([48, 64, 96, 128, 192, 256, 512])

export function avatarDisplayPixels(size) {
  const map = { sm: 32, md: 36, lg: 56, xl: 80 }
  return map[size] || map.md
}

export function avatarSrcsetFromUrl(url) {
  const raw = String(url || '').trim()
  if (!raw || !raw.includes('/profile/avatar/')) {
    return ''
  }
  const joiner = raw.includes('?') ? '&' : '?'
  return AVATAR_DELIVERY_WIDTHS.map((w) => `${raw}${joiner}w=${w} ${w}w`).join(', ')
}

export function bustAvatarUrl(url) {
  const raw = String(url || '').trim()
  if (!raw) return null
  const sep = raw.includes('?') ? '&' : '?'
  return `${raw}${sep}v=${Date.now()}`
}

function applyNavAvatarMediaState(img, hasUrl) {
  const wrap = img.closest('[data-app-user-avatar-wrap]')
  const fallback = wrap?.querySelector('[data-app-user-avatar-fallback]')
  if (hasUrl) {
    img.removeAttribute('hidden')
    fallback?.setAttribute('hidden', 'hidden')
    return
  }
  img.setAttribute('hidden', 'hidden')
  fallback?.removeAttribute('hidden')
  wrap?.classList.remove('app-user-avatar--media', 'app-user-avatar--preset', 'app-user-avatar--external')
  wrap?.classList.add('app-user-avatar--initials')
}

function reconcileNavAvatarImage(img) {
  if (!img.getAttribute('src') || img.hasAttribute('hidden')) return
  if (img.complete && img.naturalWidth === 0) {
    applyNavAvatarMediaState(img, false)
  }
}

export function wireGlobalUserAvatarImages() {
  if (typeof document === 'undefined') return
  document.querySelectorAll('[data-app-user-avatar-img]').forEach((img) => {
    if (img.dataset.avatarNavWired === '1') {
      reconcileNavAvatarImage(img)
      return
    }
    img.dataset.avatarNavWired = '1'
    img.addEventListener('error', () => applyNavAvatarMediaState(img, false))
    img.addEventListener('load', () => {
      if (img.naturalWidth > 0) applyNavAvatarMediaState(img, true)
    })
    reconcileNavAvatarImage(img)
  })
}

export function syncGlobalUserAvatars(avatar) {
  if (typeof document === 'undefined') return
  const canonicalUrl = avatar?.avatar_url ? String(avatar.avatar_url).trim() : ''
  const url = canonicalUrl ? bustAvatarUrl(canonicalUrl) : null
  const srcset = url ? avatarSrcsetFromUrl(url) : ''
  const initials = String(avatar?.initials || '?').trim() || '?'
  const kind = String(avatar?.kind || '').trim()
  document.querySelectorAll('[data-app-user-avatar-wrap]').forEach((wrap) => {
    wrap.classList.remove(
      'app-user-avatar--media',
      'app-user-avatar--initials',
      'app-user-avatar--preset',
      'app-user-avatar--external',
    )
    if (url) {
      wrap.classList.add('app-user-avatar--media')
      if (kind === 'preset') wrap.classList.add('app-user-avatar--preset')
      if (kind === 'external') wrap.classList.add('app-user-avatar--external')
    } else {
      wrap.classList.add('app-user-avatar--initials')
    }
  })
  document.querySelectorAll('[data-app-user-avatar-fallback]').forEach((el) => {
    el.textContent = initials
    if (url) {
      el.setAttribute('hidden', 'hidden')
    } else {
      el.removeAttribute('hidden')
    }
  })
  document.querySelectorAll('[data-app-user-avatar-img]').forEach((img) => {
    if (!url) {
      img.removeAttribute('src')
      applyNavAvatarMediaState(img, false)
      return
    }
    img.src = url
    if (srcset) {
      img.srcset = srcset
      img.sizes = '30px'
    } else {
      img.removeAttribute('srcset')
      img.removeAttribute('sizes')
    }
    if (img.complete) {
      if (img.naturalWidth > 0) applyNavAvatarMediaState(img, true)
      else applyNavAvatarMediaState(img, false)
    } else {
      img.removeAttribute('hidden')
    }
  })
  wireGlobalUserAvatarImages()
}

export function avatarInitialsFromName(name, email = '') {
  const trimmed = String(name || '').trim()
  const parts = trimmed.split(/\s+/).filter(Boolean)
  if (parts.length >= 2) {
    return `${parts[0][0] || ''}${parts[parts.length - 1][0] || ''}`.toUpperCase()
  }
  if (parts.length === 1 && parts[0]) return parts[0].charAt(0).toUpperCase()
  const mail = String(email || '').trim()
  return mail ? mail.charAt(0).toUpperCase() : '?'
}