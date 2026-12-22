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

/** Normalized display name for duplicate detection within a teacher roster. */
export function studentNameCollisionKey(student) {
  const name = studentDirectoryPrimaryName(student).replace(/\s+/g, ' ').trim()
  return name ? foldStudentSearchText(name) : ''
}

/**
 * @param {Iterable<object>} students
 * @returns {Set<string>}
 */
export function buildStudentNameCollisionKeys(students) {
  const counts = new Map()
  for (const row of students || []) {
    const key = studentNameCollisionKey(row)
    if (!key) continue
    counts.set(key, (counts.get(key) || 0) + 1)
  }
  const colliding = new Set()
  for (const [key, count] of counts) {
    if (count > 1) colliding.add(key)
  }
  return colliding
}

export function isStudentNameAmbiguous(student, collidingKeys) {
  if (!collidingKeys || collidingKeys.size === 0) return false
  const key = studentNameCollisionKey(student)
  return Boolean(key && collidingKeys.has(key))
}

export function studentAuthorizedClassLabel(student) {
  const groupNames = (Array.isArray(student?.groups) ? student.groups : [])
    .map((group) => String(group?.name ?? '').trim())
    .filter(Boolean)
  if (groupNames.length) return groupNames.join(', ')
  const groupName = String(student?.group_name || student?.class_name || '').trim()
  return groupName
}

export function maskStudentEmail(email) {
  const value = String(email ?? '').trim()
  const at = value.indexOf('@')
  if (at <= 0) return ''
  const local = value.slice(0, at)
  const domain = value.slice(at + 1)
  if (!domain) return ''
  const visible = local.slice(0, 1)
  return `${visible}***@${domain}`
}

/** Class, masked email, or masked id — used only when names collide. */
export function studentDisambiguationHint(student) {
  const groupLabel = studentAuthorizedClassLabel(student)
  if (groupLabel) return groupLabel
  const masked = maskStudentEmail(student?.email)
  if (masked) return masked
  const id = Number(student?.id)
  return id > 0 ? `#${id}` : ''
}

export function studentRosterDisplayName(student, collidingKeys) {
  const name = studentDirectoryPrimaryName(student)
  if (!name) return ''
  if (!isStudentNameAmbiguous(student, collidingKeys)) return name
  const hint = studentDisambiguationHint(student)
  return hint ? `${name} · ${hint}` : name
}

/**
 * @param {object} student
 * @param {{ collidingKeys?: Set<string> }} [options]
 */
export function studentDirectorySubtitle(student, options = {}) {
  const collidingKeys = options.collidingKeys
  if (isStudentNameAmbiguous(student, collidingKeys)) {
    return studentDisambiguationHint(student)
  }

  const groupNames = studentAuthorizedClassLabel(student)
  if (groupNames) return groupNames
  const displayName = studentDirectoryPrimaryName(student)
  const arabic = String(student?.name_ar || student?.arabic_name || '').trim()
  if (arabic && arabic !== displayName) return arabic
  if (student?.email) return String(student.email)
  const id = Number(student?.id)
  return id > 0 ? `#${id}` : ''
}

/**
 * Helpers for roster lists and selectors that share one collision index.
 * @param {Iterable<object>} students
 */
export function createStudentRosterNameContext(students) {
  const collidingKeys = buildStudentNameCollisionKeys(students)
  return {
    collidingKeys,
    isAmbiguous(student) {
      return isStudentNameAmbiguous(student, collidingKeys)
    },
    displayName(student) {
      return studentRosterDisplayName(student, collidingKeys)
    },
    subtitle(student) {
      return studentDirectorySubtitle(student, { collidingKeys })
    },
  }
}