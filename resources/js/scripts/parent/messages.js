export function createSearchDebouncer(delayMs = 280) {
  let timer = null
  return {
    push(callback) {
      if (timer) clearTimeout(timer)
      timer = setTimeout(() => {
        timer = null
        callback()
      }, delayMs)
    },
    cancel() {
      if (timer) clearTimeout(timer)
      timer = null
    },
  }
}

export function filterConversations(conversations, { selectedId = null, query = '', unreadOnly = false } = {}) {
  const rows = Array.isArray(conversations) ? conversations : []
  let filtered = rows
  if (selectedId) {
    filtered = filtered.filter((row) => row.child_id === selectedId)
  }
  if (unreadOnly) {
    filtered = filtered.filter((row) => Number(row.unread || 0) > 0)
  }
  const needle = String(query || '').trim().toLocaleLowerCase()
  if (needle) {
    filtered = filtered.filter((row) => {
      const haystack = `${row.teacher_name || ''} ${row.child_name || ''} ${row.preview || ''}`.toLocaleLowerCase()
      return haystack.includes(needle)
    })
  }
  return filtered
}

export function matchContextFeedback(feedback, active) {
  if (!active || !Array.isArray(feedback)) return null
  return (
    feedback.find(
      (item) =>
        item.child_id === active.child_id
        && (item.teacher_id === active.teacher_id
          || (!item.teacher_id && item.teacher_name && item.teacher_name === active.teacher_name)),
    ) || null
  )
}

function normaliseThreadText(value) {
  return String(value || '').trim().toLocaleLowerCase()
}

export function contextFeedbackForThread(feedback, active, messages = []) {
  const row = matchContextFeedback(feedback, active)
  if (!row?.excerpt) return null
  const excerpt = normaliseThreadText(row.excerpt)
  if (!excerpt) return null
  const rows = Array.isArray(messages) ? messages : []
  const duplicated = rows.some((message) => {
    const body = normaliseThreadText(message?.body)
    return body && (body === excerpt || body.includes(excerpt) || excerpt.includes(body))
  })
  return duplicated ? null : row
}

export function conversationKey(row) {
  return `${row.teacher_id}-${row.child_id}`
}

export function sortConversations(conversations) {
  return [...(Array.isArray(conversations) ? conversations : [])].sort((left, right) => {
    const recent = Date.parse(right?.last_at || '') || 0
    const older = Date.parse(left?.last_at || '') || 0
    return recent - older
  })
}

function messageTime(message) {
  const time = Date.parse(message?.created_at || '')
  return Number.isFinite(time) ? time : 0
}

export function compareThreadMessages(left, right) {
  const delta = messageTime(left) - messageTime(right)
  if (delta !== 0) return delta
  return String(left?.id ?? '').localeCompare(String(right?.id ?? ''))
}

export function earlierCursor(messages) {
  const ids = (Array.isArray(messages) ? messages : [])
    .map((row) => Number(row?.id))
    .filter((id) => Number.isFinite(id) && id > 0)
  if (!ids.length) return null
  return Math.min(...ids)
}

/** Keep unsent parent bubbles when a poll returns the stored thread. */
export function mergeServerThread(local, server) {
  const remote = Array.isArray(server) ? server : []
  const remoteKeys = new Set(remote.map((row) => String(row?.client_message_id || '')).filter(Boolean))
  const remoteIds = new Set(remote.map((row) => String(row?.id ?? '')))
  const pending = (Array.isArray(local) ? local : []).filter((row) => {
    if (!row?.pending && !row?.failed) return false
    const clientId = String(row.client_message_id || '')
    if (clientId && remoteKeys.has(clientId)) return false
    return !remoteIds.has(String(row.id ?? ''))
  })
  return [...remote, ...pending].sort(compareThreadMessages)
}

export function optimisticParentMessage(body, clientMessageId) {
  return {
    id: `optimistic-${clientMessageId}`,
    client_message_id: clientMessageId,
    sender: 'parent',
    body,
    state: 'sent',
    created_at: new Date().toISOString(),
    pending: true,
    failed: false,
  }
}