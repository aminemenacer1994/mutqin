export const STUDENT_DIRECTORY_MATCH_LIMIT = 8

const ARABIC_CHAR_RE = /[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF]/

export function createStudentSearchDebouncer(delayMs = 200) {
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

export function normalizeStudentSearchQuery(query) {
  return String(query ?? '').trim()
}

/** Case-fold Latin segments; leave Arabic code points unchanged for stable partial matching. */
export function foldStudentSearchText(text) {
  const value = String(text ?? '')
  if (!value) return ''
  return [...value]
    .map((ch) => (ARABIC_CHAR_RE.test(ch) ? ch : ch.toLocaleLowerCase()))
    .join('')
}

function queryNeedles(rawQuery) {
  const query = normalizeStudentSearchQuery(rawQuery)
  if (!query) return []
  return query.split(/\s+/).filter(Boolean).map(foldStudentSearchText)
}

/**
 * @returns {string[]}
 */
export function collectStudentSearchFields(student) {
  if (!student || typeof student !== 'object') return []
  const fields = []
  const push = (value) => {
    const text = String(value ?? '').trim()
    if (text) fields.push(text)
  }

  push(student.name)
  push(student.email)
  push(student.name_ar)
  push(student.arabic_name)

  const id = Number(student.id)
  if (id > 0) push(String(id))

  const groups = student.groups
  if (Array.isArray(groups)) {
    groups.forEach((group) => push(group?.name))
  }
  const groupName = student.group_name || student.class_name
  push(groupName)

  const alternates = student.alternate_names
  if (Array.isArray(alternates)) alternates.forEach(push)

  return fields
}

export function studentMatchesQuery(student, rawQuery) {
  const needles = queryNeedles(rawQuery)
  if (!needles.length) return true

  const foldedFields = collectStudentSearchFields(student).map(foldStudentSearchText)
  const haystack = foldedFields.join('\n')
  if (!haystack) return false

  return needles.every(
    (needle) => foldedFields.some((field) => field.includes(needle)) || haystack.includes(needle),
  )
}

function matchRank(student, rawQuery) {
  const needles = queryNeedles(rawQuery)
  const primary = needles[0] || ''
  if (!primary) return 50

  const fields = collectStudentSearchFields(student).map(foldStudentSearchText)
  const name = foldStudentSearchText(student?.name ?? '')
  const idText = String(student?.id ?? '')

  if (fields.some((field) => field === primary) || idText === primary) return 0
  if (
    name.startsWith(primary)
    || idText.startsWith(primary)
    || fields.some((field) => field.startsWith(primary))
  ) return 1
  if (name.includes(primary) || fields.some((field) => field.includes(primary))) return 2
  return 3
}

export function filterStudentDirectory(students, rawQuery, options = {}) {
  const limit = Number(options.limit ?? STUDENT_DIRECTORY_MATCH_LIMIT)
  const rows = Array.isArray(students) ? students : []
  const query = normalizeStudentSearchQuery(rawQuery)
  if (!query) return []

  return rows
    .filter((row) => studentMatchesQuery(row, query))
    .sort((left, right) => {
      const rankDelta = matchRank(left, query) - matchRank(right, query)
      if (rankDelta !== 0) return rankDelta
      return String(left?.name ?? '').localeCompare(String(right?.name ?? ''), undefined, { sensitivity: 'base' })
    })
    .slice(0, Math.max(1, limit))
}

export function studentDirectoryPrimaryName(student) {
  return String(student?.name ?? student?.name_ar ?? student?.arabic_name ?? '').trim()
}

export function studentDirectorySubtitle(student) {
  const groupNames = (Array.isArray(student?.groups) ? student.groups : [])
    .map((group) => String(group?.name ?? '').trim())
    .filter(Boolean)
  if (groupNames.length) return groupNames.join(', ')
  const displayName = studentDirectoryPrimaryName(student)
  const arabic = String(student?.name_ar || student?.arabic_name || '').trim()
  if (arabic && arabic !== displayName) return arabic
  if (student?.email) return String(student.email)
  const id = Number(student?.id)
  return id > 0 ? `#${id}` : ''
}