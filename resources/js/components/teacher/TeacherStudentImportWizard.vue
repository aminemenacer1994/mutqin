<template>
  <TeacherImportShell
    :open="open"
    :title="dialogTitle"
    :busy="busy"
    :dirty="discardDirty"
    :step="step"
    :error="error"
    :instructions="t('teacher.import_file_help')"
    size="lg"
    plain
    :show-limits="false"
    :show-downloads="true"
    :drop-hint="t('teacher.import_file_hint')"
    :formats-text="formatSummary"
    :samples="sampleLinks"
    :accept="acceptList"
    multiple
    :max-files="maxFiles"
    :max-bytes="maxBytes"
    :files="pendingFiles"
    :drop-label="t('teacher.import_drop_label')"
    :upload-locked="Boolean(batch)"
    :upload-locked-label="processingLabel"
    :upload-note="uploadNote"
    :progress-files="progressFiles"
    :progress-indeterminate="Boolean(batch) && !processingDone"
    :progress-style="progressBarStyle"
    :can-restart="Boolean(batch)"
    :columns="columns"
    :rows="reviewRows"
    :can-restore="false"
    :primary-label="stepOnePrimaryLabel"
    :primary-disabled="stepOnePrimaryDisabled"
    :confirm-label="t('teacher.import_confirm')"
    :confirm-disabled="!canCommit || confirmLock"
    :complete="completeState"
    :download-rows="downloadRows"
    download-name="mutqin-students-failed.csv"
    :show-view="importSucceeded"
    :view-label="t('teacher.import_view_students')"
    :reachable="reachable"
    guard-id="teacher-student-import"
    @close="$emit('close')"
    @jump="goToStep"
    @files-selected="onFilesSelected"
    @remove-file="removePendingFile"
    @edit="onEdit"
    @exclude="onExclude"
    @primary="stepOnePrimary"
    @confirm="confirmImport"
    @restart="restart"
    @retry="retryFailed"
    @view-records="finish"
  >
    <template #upload-extra>
      <p class="teacher-meta">{{ t('teacher.beta_import_fields') }}</p>
      <p class="teacher-meta">{{ t('teacher.beta_import_example') }}</p>
      <p v-if="!realImports" class="teacher-inline-feedback" role="status">{{ t('teacher.beta_imports_locked') }}</p>
      <label v-if="groupChoices.length > 1 && !batch" class="teacher-field teacher-import__group">
        <span class="form-label">{{ t('teacher.group') }}</span>
        <select v-model="groupId" class="form-select" :disabled="busy">
          <option v-for="group in groupChoices" :key="group.id" :value="group.id">{{ group.name }}</option>
        </select>
      </label>
    </template>
  </TeacherImportShell>
</template>

<script>
import { pushAppToast } from '../../utils/appToast'
import { i18nMixin } from '../../mixins/i18nMixin'
import { learningApi } from '../../scripts/api/learning'
import { teacherErrorMessage } from '../../scripts/teacher/errors'
import { decorateImportRow, friendlyImportMessage } from '../../scripts/teacher/importReview'
import TeacherImportShell from './TeacherImportShell.vue'

const STORAGE_KEY = 'mutqin.teacher.studentImport.batchId'
const PROCESSING = new Set(['uploaded', 'processing', 'importing'])

export default {
  name: 'TeacherStudentImportWizard',
  components: { TeacherImportShell },
  mixins: [i18nMixin],
  props: {
    open: { type: Boolean, default: false },
    groups: { type: Array, default: () => [] },
    defaultGroupId: { type: [Number, String], default: null },
    resumeBatchId: { type: [Number, String], default: null },
    realImports: { type: Boolean, default: true },
  },
  emits: ['close', 'finished', 'view-students', 'invite'],
  data() {
    return {
      step: 1,
      groupId: null,
      pendingFiles: [],
      batch: null,
      formats: null,
      busy: false,
      error: '',
      pollTimer: null,
      rowDrafts: {},
      rowSaveTimers: {},
      confirmLock: false,
      toastedBatchId: null,
    }
  },
  computed: {
    groupChoices() {
      return (this.groups || []).filter((group) => Number(group.id) > 0 && group.teaches !== false)
    },
    selectedGroupName() {
      const match = this.groupChoices.find((group) => Number(group.id) === Number(this.groupId))
      return match?.name || this.batch?.learning_group_name || ''
    },
    dialogTitle() {
      return this.stepItems.find((item) => item.id === this.step)?.label || this.t('teacher.import_title')
    },
    stepItems() {
      return [
        { id: 1, label: this.t('teacher.import_step_upload') },
        { id: 2, label: this.t('teacher.import_step_review') },
        { id: 3, label: this.t('teacher.import_step_complete') },
      ]
    },
    acceptList() {
      const extensions = this.formats?.extensions || ['.csv', '.xlsx', '.json', '.txt', '.pdf']
      return extensions.map((ext) => (String(ext).startsWith('.') ? ext : `.${ext}`)).join(',')
    },
    formatSummary() {
      return 'CSV'
    },
    sampleLinks() {
      const samples = Array.isArray(this.formats?.samples) ? this.formats.samples : []
      const csv = samples.filter((sample) => sample.format === 'csv')
      if (csv.length) return csv
      return [{ format: 'csv', label: 'CSV', url: '/api/teacher/imports/samples/csv' }]
    },
    maxFiles() {
      return Number(this.formats?.limits?.max_files_per_batch || 10)
    },
    maxBytes() {
      return Number(this.formats?.limits?.max_file_bytes || 10 * 1024 * 1024)
    },
    importSucceeded() {
      return this.batch?.status === 'completed' && this.completeImportedCount > 0
    },
    rows() {
      return Array.isArray(this.batch?.rows) ? this.batch.rows : []
    },
    columns() {
      return [
        { key: 'name', label: this.t('teacher.col_name') },
        { key: 'email', label: this.t('teacher.import_col_email'), type: 'email', dir: 'ltr' },
      ]
    },
    reviewRows() {
      return this.rows.map((row) => {
        const kind = this.shellKind(row)
        const values = {
          name: this.draftValue(row, 'name'),
          email: this.draftValue(row, 'email'),
        }
        return decorateImportRow({
          key: row.id,
          kind,
          badge: this.rowKindLabel(row),
          hint: this.arabicName(row),
          values,
          errors: row.errors || [],
          warnings: row.normalized?.warnings || [],
        })
      })
    },
    processingDone() {
      return this.isBatchProcessingDone(this.batch)
    },
    progressBarStyle() {
      if (!this.processingDone) return {}
      const pct = Math.min(100, Math.max(8, Number(this.batch?.progress_percent) || 0))
      return { width: `${pct}%` }
    },
    progressFiles() {
      return (this.batch?.files || []).map((file) => ({
        id: file.id,
        name: file.original_filename,
        status: this.fileStatusLabel(file.status),
        error: friendlyImportMessage(file.error_message),
      }))
    },
    uploadNote() {
      if (this.batch && this.processingDone && !this.rows.length) return this.t('teacher.import_review_empty')
      return ''
    },
    canStartUpload() {
      if (this.batch && !this.processingDone) return false
      if (!this.groupId) return false
      return this.pendingFiles.length > 0
    },
    canCommit() {
      return this.reviewSummary.create + this.reviewSummary.update > 0
    },
    reviewSummary() {
      const summary = { total: 0, create: 0, update: 0, needsAttention: 0 }
      this.rows.forEach((row) => {
        if (row.status === 'skipped') return
        summary.total += 1
        if (row.status !== 'valid') {
          summary.needsAttention += 1
          return
        }
        if (row.matched_user_id) summary.update += 1
        else summary.create += 1
      })
      return summary
    },
    processingLabel() {
      if (!this.batch) return ''
      if (this.batch.status === 'completed') return this.t('teacher.import_status_completed')
      if (this.batch.status === 'failed') return this.t('teacher.import_status_failed')
      if (PROCESSING.has(this.batch.status)) return this.t('teacher.import_status_processing')
      return this.t('teacher.import_status_ready')
    },
    duplicateEmails() {
      const counts = new Map()
      this.rows.forEach((row) => {
        const email = String(row.normalized?.email || '').trim().toLowerCase()
        if (!email) return
        counts.set(email, (counts.get(email) || 0) + 1)
      })
      return new Set([...counts.entries()].filter(([, count]) => count > 1).map(([email]) => email))
    },
    skippedCount() {
      return this.rows.filter((row) => row.status === 'skipped' || row.status === 'invalid').length
    },
    failedCount() {
      return this.rows.filter((row) => row.status === 'failed').length
    },
    completeImportedCount() {
      const fromRows = this.rows.filter((row) => row.status === 'imported').length
      return fromRows > 0 ? fromRows : Number(this.batch?.rows_imported ?? 0)
    },
    completeState() {
      if (this.step < 3) return null
      const failures = this.rows.filter((row) => row.status === 'failed' || row.status === 'invalid')
      return {
        succeeded: this.importSucceeded,
        title: this.importSucceeded ? this.t('teacher.import_complete_title') : this.t('teacher.import_status_failed'),
        lede: this.importSucceeded ? this.t('teacher.import_complete_help') : this.t('teacher.import_complete_failed_lede'),
        imported: this.completeImportedCount,
        skipped: this.skippedCount,
        failed: this.failedCount,
        extras: this.selectedGroupName
          ? [{ value: this.selectedGroupName, label: this.t('teacher.import_summary_class'), text: true }]
          : [],
        failures: failures.map((row) => ({
          id: row.id,
          label: row.normalized?.name || row.normalized?.email || this.t('teacher.import_row_invalid'),
          detail: (row.errors || []).map((message) => friendlyImportMessage(message)).filter(Boolean).join(' '),
        })),
      }
    },
    downloadRows() {
      return this.rows
        .filter((row) => row.status === 'failed' || row.status === 'invalid')
        .map((row) => ({
          key: row.id,
          values: {
            name: row.normalized?.name || '',
            email: row.normalized?.email || '',
          },
        }))
    },
    reachable() {
      return {
        1: true,
        2: Boolean(this.batch && this.processingDone && this.rows.length),
        3: this.batch?.status === 'completed' || this.batch?.status === 'failed',
      }
    },
    discardDirty() {
      if (this.step >= 3) return false
      return Boolean(
        this.pendingFiles.length
        || Object.keys(this.rowDrafts).length
        || (this.batch && this.batch.status !== 'completed'),
      )
    },
    stepOnePrimaryDisabled() {
      if (this.busy || this.confirmLock) return true
      if (this.batch && !this.processingDone) return true
      if (this.batch && this.processingDone) return !this.rows.length
      return !this.canStartUpload
    },
    stepOnePrimaryLabel() {
      if (this.batch && !this.processingDone) return this.t('teacher.import_processing')
      if (this.batch && this.processingDone) return this.t('teacher.plan_next')
      return this.t('teacher.import_start')
    },
  },
  watch: {
    open(value) {
      if (value) this.onOpen()
      else this.resetWizard()
    },
    defaultGroupId(value) {
      if (value && !this.groupId) this.groupId = Number(value)
    },
  },
  beforeUnmount() {
    this.clearPoll()
    Object.values(this.rowSaveTimers).forEach((timer) => clearTimeout(timer))
  },
  methods: {
    announceFinished(payload) {
      if (payload?.status === 'completed' && Number(payload.rows_imported) > 0 && this.toastedBatchId !== payload.id) {
        this.toastedBatchId = payload.id
        pushAppToast({ kind: 'success', message: this.t('beta_setup.imported') })
      }
      this.$emit('finished', payload)
    },
    isBatchProcessingDone(batch) {
      if (!batch) return false
      if (PROCESSING.has(batch.status)) return false
      const files = Array.isArray(batch.files) ? batch.files : []
      return !files.some((file) => String(file.status || '') === 'pending')
    },
    batchNeedsRowHydration(batch) {
      if (!batch?.id) return false
      if (!this.isBatchProcessingDone(batch)) return false
      if (Array.isArray(batch.rows) && batch.rows.length > 0) return false
      const total = Number(batch.rows_total || 0)
      return total > 0 || batch.files?.some((file) => String(file.status) === 'parsed')
    },
    async hydrateBatchRows(batchId, payload = null) {
      let current = payload
      if (!current) current = await learningApi.getTeacherStudentImport(batchId)
      if (!this.isBatchProcessingDone(current)) {
        current = await learningApi.processTeacherStudentImport(batchId)
      }
      if (this.batchNeedsRowHydration(current)) {
        current = await learningApi.getTeacherStudentImport(batchId)
      }
      return current
    },
    async ensureBatchProcessed(batchId, payload) {
      return this.hydrateBatchRows(batchId, payload)
    },
    async onOpen() {
      this.error = ''
      if (!this.groupId || !this.groupChoices.some((group) => Number(group.id) === Number(this.groupId))) {
        this.groupId = Number(this.defaultGroupId) || Number(this.groupChoices[0]?.id) || null
      }
      if (!this.formats) {
        try {
          this.formats = await learningApi.getTeacherStudentImportFormats()
        } catch {
          this.formats = { extensions: ['csv', 'xlsx', 'json', 'txt'] }
        }
      }
      const resumeId = Number(this.resumeBatchId) || this.storedBatchId()
      if (resumeId > 0) await this.resumeBatch(resumeId)
    },
    storedBatchId() {
      try {
        return Number(window.localStorage.getItem(STORAGE_KEY)) || 0
      } catch {
        return 0
      }
    },
    storeBatchId(id) {
      try {
        if (id) window.localStorage.setItem(STORAGE_KEY, String(id))
        else window.localStorage.removeItem(STORAGE_KEY)
      } catch { /* Storage is optional. */ }
    },
    canJumpToStep(id) {
      return Boolean(this.reachable[id])
    },
    goToStep(id) {
      if (!this.canJumpToStep(id)) return
      this.error = ''
      this.step = id
    },
    onFilesSelected({ files, error }) {
      if (!this.realImports) {
        this.error = this.t('teacher.beta_imports_locked')
        return
      }
      if (error) this.error = error
      if (!files?.length) return
      this.pendingFiles = [...this.pendingFiles, ...files].slice(0, this.maxFiles)
      if (!error) this.error = ''
    },
    removePendingFile(index) {
      this.pendingFiles = this.pendingFiles.filter((_, i) => i !== index)
    },
    async stepOnePrimary() {
      if (this.batch && this.processingDone) {
        if (!this.rows.length) {
          this.busy = true
          try {
            this.batch = await learningApi.getTeacherStudentImport(this.batch.id)
          } catch (err) {
            this.error = friendlyImportMessage(teacherErrorMessage(err, this.t))
          } finally {
            this.busy = false
          }
        }
        if (this.rows.length) this.goToStep(2)
        return
      }
      this.startUpload()
    },
    async startUpload() {
      if (!this.realImports) {
        this.error = this.t('teacher.beta_imports_locked')
        return
      }
      if (!this.canStartUpload || this.busy) return
      this.busy = true
      this.error = ''
      try {
        let payload = await learningApi.createTeacherStudentImport(this.groupId, {
          files: this.pendingFiles,
        })
        payload = await this.ensureBatchProcessed(payload.id, payload)
        this.batch = payload
        this.pendingFiles = []
        this.storeBatchId(payload.id)
        if (this.processingDone) this.step = payload.status === 'completed' ? 3 : (this.rows.length ? 2 : 1)
        else {
          this.step = 1
          this.startPoll()
        }
      } catch (err) {
        this.error = friendlyImportMessage(teacherErrorMessage(err, this.t))
      } finally {
        this.busy = false
      }
    },
    async resumeBatch(batchId) {
      if (!batchId) return
      this.busy = true
      try {
        let payload = await learningApi.getTeacherStudentImport(batchId)
        if (!this.isBatchProcessingDone(payload)) payload = await this.ensureBatchProcessed(batchId, payload)
        this.batch = payload
        this.groupId = Number(payload.learning_group_id) || this.groupId
        if (payload.status === 'completed' || payload.status === 'failed') this.step = 3
        else if (this.processingDone && this.rows.length) this.step = 2
        else {
          this.step = 1
          this.startPoll()
        }
      } catch {
        this.storeBatchId(null)
      } finally {
        this.busy = false
      }
    },
    startPoll() {
      this.clearPoll()
      this.pollTimer = window.setInterval(() => this.refreshBatch(), 2000)
      this.refreshBatch()
    },
    clearPoll() {
      if (this.pollTimer) {
        clearInterval(this.pollTimer)
        this.pollTimer = null
      }
    },
    async refreshBatch() {
      if (!this.batch?.id) return
      try {
        let payload = await learningApi.getTeacherStudentImport(this.batch.id)
        if (!this.isBatchProcessingDone(payload)) payload = await this.ensureBatchProcessed(this.batch.id, payload)
        this.batch = payload
        if (this.processingDone) {
          this.clearPoll()
          this.confirmLock = false
          if (payload.status === 'completed' && Number(payload.rows_imported || 0) > 0) {
            this.step = 3
            this.storeBatchId(null)
            this.announceFinished(payload)
          } else if (payload.status === 'failed' || (payload.status === 'completed' && Number(payload.rows_imported || 0) === 0 && this.step !== 2)) {
            this.step = 3
            this.storeBatchId(null)
          } else if (this.step === 1 && this.rows.length) this.step = 2
        }
      } catch (err) {
        this.error = friendlyImportMessage(teacherErrorMessage(err, this.t))
        this.clearPoll()
        this.confirmLock = false
      }
    },
    draftValue(row, field) {
      const draft = this.rowDrafts[row.id]
      if (draft && Object.prototype.hasOwnProperty.call(draft, field)) return draft[field]
      return row.normalized?.[field] || ''
    },
    onEdit({ key, field, value }) {
      const row = this.rows.find((item) => String(item.id) === String(key))
      if (!row) return
      this.queueRowField(row, field, value)
    },
    queueRowField(row, field, value) {
      this.rowDrafts = { ...this.rowDrafts, [row.id]: { ...(this.rowDrafts[row.id] || {}), [field]: value } }
      if (this.rowSaveTimers[row.id]) clearTimeout(this.rowSaveTimers[row.id])
      this.rowSaveTimers[row.id] = setTimeout(() => this.saveRow(row.id), 500)
    },
    async saveRow(rowId) {
      const draft = this.rowDrafts[rowId]
      if (!draft || !this.batch?.id) return
      const previous = this.batch
      this.busy = true
      try {
        const payload = await learningApi.updateTeacherStudentImportRow(this.batch.id, rowId, draft)
        this.batch = payload
        const nextDrafts = { ...this.rowDrafts }
        delete nextDrafts[rowId]
        this.rowDrafts = nextDrafts
        this.error = ''
      } catch (err) {
        this.batch = previous
        this.error = friendlyImportMessage(teacherErrorMessage(err, this.t))
      } finally {
        this.busy = false
      }
    },
    onExclude(key) {
      const row = this.rows.find((item) => String(item.id) === String(key))
      if (row) this.skipRow(row)
    },
    async skipRow(row) {
      if (!this.batch?.id || this.busy) return
      const previous = this.batch
      this.busy = true
      try {
        this.batch = await learningApi.skipTeacherStudentImportRow(this.batch.id, row.id)
        this.error = ''
      } catch (err) {
        this.batch = previous
        this.error = friendlyImportMessage(teacherErrorMessage(err, this.t))
      } finally {
        this.busy = false
      }
    },
    shellKind(row) {
      const kind = this.rowKind(row)
      if (kind === 'skipped') return 'excluded'
      if (kind === 'failed') return 'failed'
      if (kind === 'duplicate') return 'duplicate'
      if (kind === 'invalid') return 'invalid'
      return 'ready'
    },
    rowKind(row) {
      if (row.status === 'skipped') return 'skipped'
      if (row.status === 'failed') return 'failed'
      if (row.status === 'invalid') {
        const email = String(row.normalized?.email || '').trim().toLowerCase()
        if (email && this.duplicateEmails.has(email)) return 'duplicate'
        return 'invalid'
      }
      if (row.matched_user_id) return 'existing'
      return 'new'
    },
    arabicName(row) {
      const arabic = String(row.normalized?.name_ar || '').trim()
      const name = String(row.normalized?.name || '').trim()
      return arabic && arabic !== name ? arabic : ''
    },
    rowKindLabel(row) {
      const kind = this.rowKind(row)
      if (kind === 'failed') return this.t('teacher.import_count_failed')
      return this.t(`teacher.import_row_${kind}`)
    },
    fileStatusLabel(status) {
      return this.t(`teacher.import_file_${status}`, status)
    },
    async confirmImport() {
      if (!this.realImports) {
        this.error = this.t('teacher.beta_imports_locked')
        return
      }
      if (!this.batch?.id || this.busy || this.confirmLock) return
      this.confirmLock = true
      this.busy = true
      this.error = ''
      const previous = this.batch
      try {
        const payload = await learningApi.commitTeacherStudentImport(this.batch.id, {
          runAsync: this.reviewSummary.create + this.reviewSummary.update > 50,
        })
        if (payload.queued) {
          this.startPoll()
        } else {
          this.batch = payload
          this.step = 3
          this.storeBatchId(null)
          this.confirmLock = false
          if (payload.status === 'completed' && Number(payload.rows_imported || 0) > 0) this.announceFinished(payload)
        }
      } catch (err) {
        this.batch = previous
        this.step = 2
        this.confirmLock = false
        this.error = friendlyImportMessage(teacherErrorMessage(err, this.t))
      } finally {
        this.busy = false
      }
    },
    async retryFailed() {
      if (!this.realImports) {
        this.error = this.t('teacher.beta_imports_locked')
        return
      }
      const failed = this.downloadRows
      if (!failed.length || !this.groupId || this.busy) return
      const header = this.columns.map((column) => column.key).join(',')
      const lines = failed.map((row) => this.columns.map((column) => csvCell(row.values[column.key])).join(','))
      const previous = this.batch
      this.busy = true
      this.error = ''
      try {
        let payload = await learningApi.createTeacherStudentImport(this.groupId, { pastedText: [header, ...lines].join('\n') })
        payload = await this.ensureBatchProcessed(payload.id, payload)
        this.batch = payload
        this.storeBatchId(payload.id)
        this.step = this.rows.length ? 2 : 1
      } catch (err) {
        this.batch = previous
        this.step = 3
        this.error = friendlyImportMessage(teacherErrorMessage(err, this.t))
      } finally {
        this.busy = false
      }
    },
    restart() {
      this.resetWizard()
    },
    resetWizard() {
      this.clearPoll()
      Object.values(this.rowSaveTimers).forEach((timer) => clearTimeout(timer))
      this.rowSaveTimers = {}
      this.batch = null
      this.pendingFiles = []
      this.rowDrafts = {}
      this.step = 1
      this.error = ''
      this.busy = false
      this.confirmLock = false
      this.storeBatchId(null)
    },
    finish() {
      const payload = this.batch
      this.announceFinished(payload)
      this.$emit('view-students')
      this.$emit('close')
    },
  },
}

function csvCell(value) {
  const text = String(value ?? '')
  if (/[",\n]/.test(text)) return `"${text.replace(/"/g, '""')}"`
  return text
}
</script>
