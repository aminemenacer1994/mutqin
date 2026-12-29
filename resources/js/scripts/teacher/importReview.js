/** Shared review-row shaping for student, assignment, and learning-plan imports. */

export function friendlyImportMessage(message) {
  const text = String(message || '').trim()
  if (!text) return ''
  if (/sqlstate|stack trace|exception in|undefined offset|server error|symfony\\/i.test(text)) {
    return 'Something went wrong while saving this row. Try again.'
  }
  if (/json could not be parsed|unable to read|runtimeexception|upload could not be read/i.test(text)) {
    return 'This file could not be read. Download a template and try that format.'
  }
  return text
}

export function classifyImportIssue(message) {
  const text = friendlyImportMessage(message)
  const lower = text.toLowerCase()
  let field = ''
  if (/parent|guardian/.test(lower)) field = 'parent_email'
  else if (/end date/.test(lower)) field = 'ends_on'
  else if (/start date|starts on/.test(lower)) field = 'starts_on'
  else if (/due date/.test(lower)) field = 'due_date'
  else if (/starting ayah|ayah start|from ayah/.test(lower)) field = 'ayah_start'
  else if (/ayah/.test(lower)) field = 'ayah_end'
  else if (/surah/.test(lower)) field = 'surah'
  else if (/assignment type|type is required|type is not|supported nazra/.test(lower)) field = 'assignment_type'
  else if (/learning category|category/.test(lower)) field = 'learning_category'
  else if (/cadence|schedule/.test(lower)) field = 'cadence'
  else if (/goal/.test(lower)) field = 'student_goal'
  else if (/title/.test(lower)) field = 'title'
  else if (/class|halaqa/.test(lower)) field = 'class_name'
  else if (/more than one shared student|no shared student|choose the correct student|choose one student|student is not|student email/.test(lower)) field = 'student'
  else if (/email/.test(lower)) field = 'email'
  else if (/note/.test(lower)) field = 'notes'
  else if (/name/.test(lower)) field = 'name'

  return {
    field,
    duplicate: /duplicate|already exists|already in your class|repeats an earlier/.test(lower),
    message: text,
  }
}

/**
 * @param {{
 *   key: string|number,
 *   kind: string,
 *   badge?: string,
 *   hint?: string,
 *   values: Record<string, string>,
 *   errors?: string[],
 *   warnings?: string[],
 *   candidates?: Array<{id: number|string, name: string, email: string}>,
 *   selectedCandidate?: string|number|null,
 * }} input
 */
export function decorateImportRow(input) {
  const fieldErrors = {}
  const fieldWarnings = {}
  const issues = []
  const values = input.values || {}
  ;(input.errors || []).forEach((message) => {
    const issue = classifyImportIssue(message)
    issue.field = placeField(issue.field, values)
    issues.push({ ...issue, level: 'error' })
    if (issue.field && !fieldErrors[issue.field]) fieldErrors[issue.field] = issue.message
  })
  ;(input.warnings || []).forEach((message) => {
    const issue = classifyImportIssue(message)
    issue.field = placeField(issue.field, values)
    issues.push({ ...issue, level: 'warning' })
    if (issue.field && !fieldWarnings[issue.field] && !fieldErrors[issue.field]) {
      fieldWarnings[issue.field] = issue.message
    }
  })

  let kind = input.kind || 'ready'
  if (kind === 'invalid' && issues.some((issue) => issue.level === 'error' && issue.duplicate)) kind = 'duplicate'
  if (kind === 'ready' && issues.some((issue) => issue.level === 'warning')) kind = 'warning'

  return {
    key: input.key,
    kind,
    badge: input.badge || '',
    hint: input.hint || '',
    values,
    fieldErrors,
    fieldWarnings,
    issues,
    candidates: Array.isArray(input.candidates) ? input.candidates : [],
    selectedCandidate: input.selectedCandidate ? String(input.selectedCandidate) : '',
  }
}

export function importRowsToCsv(columns, rows) {
  const headers = (columns || []).map((column) => column.key)
  const lines = [headers.join(',')]
  ;(rows || []).forEach((row) => {
    const values = row.values || row.fields || {}
    lines.push(headers.map((key) => csvCell(values[key])).join(','))
  })
  return `\uFEFF${lines.join('\n')}`
}

function placeField(field, values) {
  if (!field) return ''
  if (Object.prototype.hasOwnProperty.call(values, field)) return field
  if (field === 'title' && Object.prototype.hasOwnProperty.call(values, 'plan_title')) return 'plan_title'
  if ((field === 'email' || field === 'name') && Object.prototype.hasOwnProperty.call(values, 'student')) return 'student'
  if (field === 'student' && Object.prototype.hasOwnProperty.call(values, 'email')) return 'email'
  return field
}

function csvCell(value) {
  const text = String(value ?? '')
  if (/[",\n]/.test(text)) return `"${text.replace(/"/g, '""')}"`
  return text
}
