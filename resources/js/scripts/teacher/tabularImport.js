import { learningApi } from '../api/learning'
import { teacherErrorMessage } from './errors'
import { decorateImportRow, friendlyImportMessage } from './importReview'

/**
 * Shared upload → review → complete behaviour for assignment and learning-plan imports.
 * Preview rows stay in place when a request fails.
 */
export const tabularImportMixin = {
  props: {
    open: { type: Boolean, default: false },
  },
  emits: ['close', 'finished', 'view-records'],
  data() {
    return {
      step: 1,
      busy: false,
      error: '',
      file: null,
      pasted: '',
      rows: [],
      outcome: null,
      recheckTimer: null,
      recheckSeq: 0,
      confirmLock: false,
    }
  },
  computed: {
    importColumns() {
      return []
    },
    reviewRows() {
      return this.rows.map((row) => {
        const errors = Array.isArray(row.errors) ? row.errors : []
        const warnings = Array.isArray(row.warnings) ? row.warnings : []
        const duplicate = Boolean(row.duplicate) || errors.some((message) => classifyDuplicate(message))
        let kind = 'ready'
        if (row.skip) kind = 'excluded'
        else if (row.status === 'failed') kind = 'failed'
        else if (!row.valid && duplicate) kind = 'duplicate'
        else if (!row.valid) kind = 'invalid'
        else if (warnings.length) kind = 'warning'
        const values = {}
        this.importColumns.forEach((column) => {
          values[column.key] = row.fields?.[column.key] ?? ''
        })
        if (Object.prototype.hasOwnProperty.call(values, 'student') && !String(values.student || '').trim()) {
          values.student = row.fields?.student_email || row.fields?.student_name || ''
        }
        const studentName = String(row.resolved?.student_name || '').trim()
        const studentField = String(row.fields?.student || '').trim()
        return decorateImportRow({
          key: row.row_index,
          kind,
          values,
          errors,
          warnings,
          candidates: row.resolved?.candidates || [],
          selectedCandidate: row.fields?.student_id || '',
          hint: studentName && studentName !== studentField ? studentName : '',
        })
      })
    },
    reachable() {
      return {
        1: true,
        2: this.rows.length > 0,
        3: Boolean(this.outcome),
      }
    },
    canPreview() {
      return Boolean(this.file || String(this.pasted || '').trim())
    },
    canConfirm() {
      return this.reviewRows.some((row) => row.kind === 'ready' || row.kind === 'warning')
    },
    dirty() {
      if (this.step >= 3) return false
      return Boolean(this.file || String(this.pasted || '').trim() || this.rows.length)
    },
    completeState() {
      if (!this.outcome) return null
      const failures = this.outcome.failures || []
      return {
        succeeded: this.outcome.succeeded,
        title: this.outcome.succeeded ? this.t('teacher.import_complete_title') : this.t('teacher.import_status_failed'),
        lede: this.outcome.succeeded ? this.t(this.completeHelpKey) : this.t('teacher.import_complete_failed_lede'),
        imported: this.outcome.imported,
        skipped: this.outcome.skipped,
        failed: this.outcome.failed,
        extras: [],
        failures: failures.map((row) => ({
          id: row.row_index,
          label: row.fields?.title || row.fields?.student || this.t('teacher.import_row_invalid'),
          detail: (row.errors || []).map((message) => friendlyImportMessage(message)).filter(Boolean).join(' '),
        })),
      }
    },
    downloadRows() {
      return (this.outcome?.failures || []).map((row) => ({
        key: row.row_index,
        values: row.fields || {},
      }))
    },
    primaryDisabled() {
      return this.busy || !this.canPreview
    },
  },
  watch: {
    open(value) {
      if (value) this.resetImport()
    },
  },
  beforeUnmount() {
    clearTimeout(this.recheckTimer)
  },
  methods: {
    previewRequest() {
      return Promise.reject(new Error('Import preview is not configured.'))
    },
    commitRequest() {
      return Promise.reject(new Error('Import confirm is not configured.'))
    },
    importError(error) {
      return friendlyImportMessage(teacherErrorMessage(error, this.t))
    },
    onJump(step) {
      if (!this.reachable[step]) return
      this.error = ''
      this.step = step
    },
    onFilesSelected({ files, error }) {
      if (files?.length) {
        this.file = files[0]
        this.pasted = ''
      }
      this.error = error || (files?.length ? '' : this.error)
    },
    onRemoveFile() {
      this.file = null
    },
    onEdit({ key, field, value }) {
      const row = this.rowByKey(key)
      if (!row) return
      row.fields = { ...(row.fields || {}), [field]: value }
      this.scheduleRecheck()
    },
    onExclude(key) {
      const row = this.rowByKey(key)
      if (!row) return
      row.skip = true
    },
    onInclude(key) {
      const row = this.rowByKey(key)
      if (!row) return
      row.skip = false
    },
    onChooseStudent({ key, id }) {
      const row = this.rowByKey(key)
      if (!row) return
      const candidate = (row.resolved?.candidates || []).find((item) => String(item.id) === String(id))
      row.fields = {
        ...(row.fields || {}),
        student_id: id || null,
        student: candidate?.email || row.fields?.student || '',
      }
      this.scheduleRecheck()
    },
    rowByKey(key) {
      return this.rows.find((row) => String(row.row_index) === String(key)) || null
    },
    scheduleRecheck() {
      clearTimeout(this.recheckTimer)
      this.recheckSeq += 1
      const request = this.recheckSeq
      this.recheckTimer = setTimeout(() => this.recheck(request), 500)
    },
    cloneRows() {
      return this.rows.map((row) => ({
        ...row,
        fields: { ...(row.fields || {}) },
        errors: [...(row.errors || [])],
        warnings: [...(row.warnings || [])],
        resolved: {
          ...(row.resolved || {}),
          candidates: [...(row.resolved?.candidates || [])],
        },
      }))
    },
    async runPreview() {
      if (this.busy || !this.canPreview) return
      this.busy = true
      this.error = ''
      try {
        const data = await this.previewRequest({ file: this.file, pastedText: this.pasted })
        this.rows = Array.isArray(data?.rows) ? data.rows : []
        this.outcome = null
        if (this.rows.length) this.step = 2
        else this.error = this.t(this.emptyKey)
      } catch (error) {
        this.error = this.importError(error)
      } finally {
        this.busy = false
      }
    },
    async recheck(request = ++this.recheckSeq) {
      if (!this.rows.length) return
      const snapshot = this.cloneRows()
      try {
        const data = await this.previewRequest({ rows: snapshot })
        if (request !== this.recheckSeq) return
        const skips = new Map(snapshot.map((row) => [String(row.row_index), Boolean(row.skip)]))
        this.rows = (Array.isArray(data?.rows) ? data.rows : []).map((row) => ({
          ...row,
          skip: skips.get(String(row.row_index)) ?? Boolean(row.skip),
        }))
        this.error = ''
      } catch (error) {
        if (request !== this.recheckSeq) return
        this.rows = snapshot
        this.error = this.importError(error)
      }
    },
    async runCommit() {
      if (this.busy || this.confirmLock || !this.canConfirm) return
      this.confirmLock = true
      this.busy = true
      this.error = ''
      const snapshot = this.cloneRows()
      try {
        const data = await this.commitRequest(snapshot)
        const resultRows = Array.isArray(data?.rows) ? data.rows : []
        const failures = resultRows.filter((row) => row.status === 'invalid' || row.status === 'failed')
        const imported = Number(data?.created || 0)
        this.outcome = {
          imported,
          skipped: resultRows.filter((row) => row.status === 'skipped').length,
          failed: failures.length,
          failures,
          succeeded: imported > 0,
        }
        this.rows = resultRows.map((row) => ({
          row_index: row.row_index,
          skip: false,
          valid: row.status !== 'invalid' && row.status !== 'failed',
          duplicate: Boolean(row.duplicate),
          errors: row.errors || [],
          warnings: row.warnings || [],
          fields: row.fields || {},
          resolved: row.resolved || {},
          status: row.status,
        }))
        this.step = 3
        if (imported > 0) this.$emit('finished', data)
      } catch (error) {
        this.rows = snapshot
        this.outcome = null
        this.step = 2
        this.error = this.importError(error)
      } finally {
        this.busy = false
        this.confirmLock = false
      }
    },
    retryFailed() {
      const failed = this.rows.filter((row) => row.status === 'invalid' || row.status === 'failed')
      this.rows = failed.map((row) => ({ ...row, skip: false, status: null }))
      this.outcome = null
      this.error = ''
      this.step = failed.length ? 2 : 1
    },
    resetImport() {
      clearTimeout(this.recheckTimer)
      this.step = 1
      this.busy = false
      this.error = ''
      this.file = null
      this.pasted = ''
      this.rows = []
      this.outcome = null
      this.confirmLock = false
      this.recheckSeq += 1
    },
  },
}

function classifyDuplicate(message) {
  return /duplicate|already exists|repeats an earlier/i.test(String(message || ''))
}

export function assignmentPreview(payload) {
  return learningApi.previewTeacherAssignmentImport(payload)
}

export function assignmentCommit(rows) {
  return learningApi.commitTeacherAssignmentImport(rows)
}

export function planPreview(payload) {
  return learningApi.previewTeacherLearningPlanImport(payload)
}

export function planCommit(rows) {
  return learningApi.commitTeacherLearningPlanImport(rows)
}
