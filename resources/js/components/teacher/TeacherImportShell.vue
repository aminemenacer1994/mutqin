<template>
  <TeacherDialog
    ref="dialog"
    :open="open"
    class="teacher-student-import-dialog teacher-import-dialog"
    :class="{ 'is-plain': plain }"
    :size="size"
    :title="title"
    :eyebrow="eyebrow"
    :busy="busy"
    :dirty="dirty"
    @close="$emit('close')"
  >
    <ol class="teacher-plan-steps teacher-student-import__steps" :aria-label="t('teacher.import_steps_label')">
      <li v-for="item in steps" :key="item.id" :class="stepClass(item.id)">
        <button type="button" :disabled="!reachable[item.id]" @click="$emit('jump', item.id)">
          {{ item.id }}. {{ item.label }}
        </button>
      </li>
    </ol>

    <p v-if="error" class="teacher-inline-feedback" role="alert">{{ error }}</p>
    <p v-if="error && step === 2 && rows.length" class="teacher-meta" role="status">{{ t('teacher.import_preview_kept') }}</p>

    <Transition name="teacher-import-step" mode="out-in">
      <section v-if="step === 1" :key="1" :aria-label="t('teacher.import_step_upload')">
        <p v-if="instructions" class="teacher-import__lede">{{ instructions }}</p>
        <p v-if="showLimits" class="teacher-meta teacher-import__limits mb-3">
          {{ t('teacher.import_drop_help', { formats: formatsText }) }}
          {{ t('teacher.import_size_limit', { size: sizeLabel }) }}
        </p>
        <slot name="upload-extra" />
        <div v-if="showDownloads && samples.length && !uploadLocked" class="teacher-student-import__samples mb-3">
          <p class="teacher-meta mb-1">{{ samplesHelp || t('teacher.import_templates_help') }}</p>
          <div class="d-flex flex-wrap gap-2">
            <a
              v-for="sample in samples"
              :key="sample.format"
              class="btn btn-sm btn-outline-secondary"
              :href="sample.url"
              download
            >{{ t('teacher.import_templates_toggle') }} ({{ sample.label }})</a>
          </div>
        </div>

        <div v-if="uploadLocked" class="teacher-student-import__progress" role="status">
          <div v-for="file in progressFiles" :key="file.id" class="teacher-student-import__batch-file">
            <div class="teacher-student-import__batch-file-head">
              <span class="teacher-student-import__file-name">{{ file.name }}</span>
              <span class="teacher-student-import__file-status">{{ file.status }}</span>
            </div>
            <div class="teacher-student-import__progress-track" aria-hidden="true">
              <div
                class="teacher-student-import__progress-fill"
                :class="{ 'is-indeterminate': progressIndeterminate }"
                :style="progressStyle"
              ></div>
            </div>
            <p v-if="file.error" class="teacher-student-import__file-error mb-0">{{ file.error }}</p>
          </div>
          <p v-if="uploadLockedLabel" class="teacher-meta mb-0 mt-2">{{ uploadLockedLabel }}</p>
          <button v-if="canRestart" type="button" class="btn btn-link btn-sm px-0 mt-2" :disabled="busy" @click="$emit('restart')">
            {{ t('teacher.import_start_over') }}
          </button>
        </div>

        <template v-else>
          <div
            class="teacher-student-import__drop"
            :class="{ 'is-dragover': dragOver, 'is-compact': dropCompact || files.length > 0 }"
            role="button"
            tabindex="0"
            :aria-label="dropLabel"
            @dragenter.prevent="dragOver = true"
            @dragover.prevent="dragOver = true"
            @dragleave.prevent="dragOver = false"
            @drop.prevent="onDrop"
            @keydown.enter.prevent="openFilePicker"
            @keydown.space.prevent="openFilePicker"
            @click="openFilePicker"
          >
            <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
            <p class="mb-1">{{ files.length ? t('teacher.import_drop_add_more') : t('teacher.import_drop_title') }}</p>
            <p v-if="dropHint || showLimits" class="teacher-meta mb-0">{{ dropHint || t('teacher.import_drop_help', { formats: formatsText }) }}</p>
            <input ref="fileInput" class="visually-hidden" type="file" :multiple="multiple" :accept="accept" @change="onFileInput">
          </div>
          <ul v-if="files.length" class="teacher-student-import__files list-unstyled mt-3 mb-0">
            <li v-for="(file, index) in files" :key="`${file.name}-${file.size}-${index}`" class="teacher-student-import__file-chip">
              <i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i>
              <span class="teacher-student-import__file-name" :title="file.name">{{ file.name }}</span>
              <span class="teacher-student-import__file-size">{{ formatFileSize(file.size) }}</span>
              <button
                type="button"
                class="teacher-student-import__file-remove"
                :disabled="busy"
                :aria-label="t('teacher.import_remove_file', { name: file.name })"
                @click.stop="$emit('remove-file', index)"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </li>
          </ul>
          <slot name="upload-after" />
        </template>
        <p v-if="uploadNote" class="teacher-meta mt-3 mb-0" role="status">{{ uploadNote }}</p>
      </section>

      <section v-else-if="step === 2" :key="2" :aria-label="t('teacher.import_step_review')">
        <div v-if="rows.length" class="teacher-import__counts" role="status" :aria-label="t('teacher.import_step_review')">
          <p class="teacher-import__count is-ready">
            <strong>{{ counts.ready }}</strong>
            <span>{{ t('teacher.import_count_ready') }}</span>
          </p>
          <p class="teacher-import__count is-invalid">
            <strong>{{ counts.invalid }}</strong>
            <span>{{ t('teacher.import_count_invalid') }}</span>
          </p>
          <p class="teacher-import__count is-duplicate">
            <strong>{{ counts.duplicate }}</strong>
            <span>{{ t('teacher.import_count_duplicate') }}</span>
          </p>
          <p class="teacher-import__count">
            <strong>{{ counts.excluded }}</strong>
            <span>{{ t('teacher.import_count_excluded') }}</span>
          </p>
        </div>
        <p v-if="rows.length" class="teacher-import__final mb-3">{{ t('teacher.import_final_count', { n: counts.final }) }}</p>
        <div v-if="rows.length && $slots['review-options']" class="d-flex flex-column gap-2 mb-3">
          <slot name="review-options" />
        </div>
        <p v-if="!rows.length" class="teacher-meta" role="status">{{ emptyLabel || t('teacher.import_review_empty') }}</p>
        <template v-else>
          <div class="table-responsive teacher-student-import__table-wrap">
            <table class="table table-sm teacher-student-import__table mb-0">
              <thead>
                <tr>
                  <th v-for="column in columns" :key="column.key" scope="col">{{ column.label }}</th>
                  <th scope="col">{{ t('teacher.col_status') }}</th>
                  <th scope="col"><span class="visually-hidden">{{ t('teacher.import_col_actions') }}</span></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in pagedRows" :key="row.key" :class="rowClass(row)">
                  <td v-for="column in columns" :key="column.key">
                    <input
                      class="form-control form-control-sm"
                      :class="fieldClass(row, column.key)"
                      :type="column.type || 'text'"
                      :dir="column.dir || 'auto'"
                      :value="row.values[column.key] || ''"
                      :disabled="busy || row.kind === 'excluded'"
                      :aria-invalid="row.fieldErrors[column.key] ? 'true' : undefined"
                      :aria-label="column.label"
                      @change="$emit('edit', { key: row.key, field: column.key, value: $event.target.value })"
                    >
                    <span v-if="column.key === columns[0].key && row.hint" class="teacher-meta d-block" dir="auto">{{ row.hint }}</span>
                    <select
                      v-if="column.key === associationField && row.candidates.length"
                      class="form-select form-select-sm mt-1"
                      :value="row.selectedCandidate"
                      :disabled="busy || row.kind === 'excluded'"
                      :aria-label="t('teacher.assignment_import_choose_student')"
                      @change="$emit('choose-student', { key: row.key, id: $event.target.value })"
                    >
                      <option value="">{{ t('teacher.assignment_import_choose_student') }}</option>
                      <option v-for="candidate in row.candidates" :key="candidate.id" :value="String(candidate.id)">
                        {{ candidate.name }} · {{ candidate.email }}
                      </option>
                    </select>
                    <p v-if="row.fieldErrors[column.key]" class="teacher-import__issue is-error mb-0">{{ row.fieldErrors[column.key] }}</p>
                    <p v-else-if="row.fieldWarnings[column.key]" class="teacher-import__issue is-warning mb-0">
                      {{ t('teacher.import_warning_label') }}: {{ row.fieldWarnings[column.key] }}
                    </p>
                  </td>
                  <td>
                    <span class="teacher-student-import__badge" :class="`is-${row.kind}`">{{ row.badge || kindLabel(row.kind) }}</span>
                    <ul v-if="unscopedIssues(row).length" class="list-unstyled mb-0 mt-1">
                      <li
                        v-for="(issue, index) in unscopedIssues(row)"
                        :key="`${row.key}-issue-${index}`"
                        class="teacher-import__issue"
                        :class="issue.level === 'warning' ? 'is-warning' : 'is-error'"
                      >
                        <template v-if="issue.level === 'warning'">{{ t('teacher.import_warning_label') }}: </template>{{ issue.message }}
                      </li>
                    </ul>
                  </td>
                  <td class="text-end">
                    <button
                      v-if="row.kind !== 'excluded'"
                      type="button"
                      class="btn btn-outline-secondary btn-sm"
                      :disabled="busy"
                      @click="$emit('exclude', row.key)"
                    >{{ t('teacher.import_skip_row') }}</button>
                    <button
                      v-else-if="canRestore"
                      type="button"
                      class="btn btn-outline-secondary btn-sm"
                      :disabled="busy"
                      @click="$emit('include', row.key)"
                    >{{ t('teacher.import_include_row') }}</button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <TeacherPagination
            :current-page="page"
            :page-count="pageCount"
            :total="rows.length"
            :loading="busy"
            summary-mode="rows"
            root-class="mt-2"
            @page="page = $event"
          />
        </template>
      </section>

      <section v-else :key="3" :aria-label="t('teacher.import_step_complete')">
        <div class="teacher-student-import__complete">
          <div class="teacher-student-import__complete-card">
            <div class="teacher-student-import__complete-icon" aria-hidden="true">
              <i :class="complete?.succeeded ? 'bi bi-check-lg' : 'bi bi-exclamation-triangle'"></i>
            </div>
            <h3 class="teacher-student-import__complete-title">{{ complete?.title }}</h3>
            <p class="teacher-student-import__complete-lede">{{ complete?.lede }}</p>
            <ul class="teacher-student-import__complete-grid list-unstyled mb-0">
              <li>
                <span class="teacher-student-import__complete-value">{{ complete?.imported || 0 }}</span>
                <span class="teacher-student-import__complete-label">{{ t('teacher.import_count_imported') }}</span>
              </li>
              <li>
                <span class="teacher-student-import__complete-value">{{ complete?.skipped || 0 }}</span>
                <span class="teacher-student-import__complete-label">{{ t('teacher.import_count_skip') }}</span>
              </li>
              <li>
                <span class="teacher-student-import__complete-value">{{ complete?.failed || 0 }}</span>
                <span class="teacher-student-import__complete-label">{{ t('teacher.import_count_failed') }}</span>
              </li>
              <li v-for="extra in complete?.extras || []" :key="extra.label">
                <span class="teacher-student-import__complete-value" :class="{ 'teacher-student-import__complete-value--text': extra.text }">{{ extra.value }}</span>
                <span class="teacher-student-import__complete-label">{{ extra.label }}</span>
              </li>
            </ul>
            <div v-if="complete?.failures?.length" class="teacher-import__failures">
              <h4 class="h6 mb-2">{{ t('teacher.import_failure_details') }}</h4>
              <ul class="list-unstyled mb-0">
                <li v-for="failure in complete.failures" :key="failure.id" class="teacher-import__failure">
                  <strong dir="auto">{{ failure.label }}</strong>
                  <p v-if="failure.detail" class="teacher-import__issue is-error mb-0">{{ failure.detail }}</p>
                </li>
              </ul>
            </div>
          </div>
        </div>
      </section>
    </Transition>

    <template #footer>
      <button v-if="step === 2" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="$emit('jump', 1)">{{ t('teacher.plan_back_step') }}</button>
      <button v-if="step === 1" type="button" class="btn btn-primary" :disabled="primaryDisabled || submitLock" @click="guarded('primary')">
        <span v-if="busy" class="dash-spinner me-2" aria-hidden="true"></span>
        {{ primaryLabel }}
      </button>
      <button v-else-if="step === 2" type="button" class="btn btn-primary" :disabled="busy || confirmDisabled || submitLock" @click="guarded('confirm')">
        {{ confirmLabel }}
      </button>
      <template v-else>
        <button v-if="showDownloads && downloadRows.length" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="downloadFailed">{{ t('teacher.import_download_failed') }}</button>
        <button v-if="downloadRows.length && allowRetry" type="button" class="btn btn-outline-secondary" :disabled="busy || submitLock" @click="guarded('retry')">{{ t('teacher.import_retry_failed') }}</button>
        <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="$emit('restart')">{{ t('teacher.import_another') }}</button>
        <button v-if="showView" type="button" class="btn btn-primary" :disabled="busy" @click="$emit('view-records')">{{ viewLabel }}</button>
      </template>
      <button type="button" class="btn btn-link" :disabled="busy" @click="requestCancel">{{ t('teacher.import_cancel') }}</button>
    </template>
  </TeacherDialog>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { setMobileRefreshGuard } from '../../scripts/mobile/mobileRefreshGuards'
import { importRowsToCsv } from '../../scripts/teacher/importReview'
import { tablePageCount, tablePageSlice } from '../../scripts/teacher/tablePagination'
import TeacherDialog from './TeacherDialog.vue'
import TeacherPagination from './TeacherPagination.vue'

const PAGE_SIZE = 25

export default {
  name: 'TeacherImportShell',
  components: { TeacherDialog, TeacherPagination },
  mixins: [i18nMixin],
  props: {
    open: { type: Boolean, default: false },
    title: { type: String, default: '' },
    eyebrow: { type: String, default: '' },
    busy: { type: Boolean, default: false },
    dirty: { type: Boolean, default: false },
    step: { type: Number, default: 1 },
    error: { type: String, default: '' },
    instructions: { type: String, default: '' },
    formatsText: { type: String, default: 'CSV' },
    samplesHelp: { type: String, default: '' },
    samples: { type: Array, default: () => [] },
    accept: { type: String, default: '' },
    multiple: { type: Boolean, default: false },
    maxFiles: { type: Number, default: 1 },
    maxBytes: { type: Number, default: 10 * 1024 * 1024 },
    files: { type: Array, default: () => [] },
    dropLabel: { type: String, default: '' },
    uploadLocked: { type: Boolean, default: false },
    uploadLockedLabel: { type: String, default: '' },
    uploadNote: { type: String, default: '' },
    progressFiles: { type: Array, default: () => [] },
    progressIndeterminate: { type: Boolean, default: false },
    progressStyle: { type: Object, default: () => ({}) },
    canRestart: { type: Boolean, default: false },
    columns: { type: Array, default: () => [] },
    rows: { type: Array, default: () => [] },
    associationField: { type: String, default: '' },
    canRestore: { type: Boolean, default: true },
    emptyLabel: { type: String, default: '' },
    primaryLabel: { type: String, default: '' },
    primaryDisabled: { type: Boolean, default: false },
    confirmLabel: { type: String, default: '' },
    confirmDisabled: { type: Boolean, default: false },
    complete: { type: Object, default: null },
    downloadRows: { type: Array, default: () => [] },
    downloadName: { type: String, default: 'mutqin-import-failed.csv' },
    allowRetry: { type: Boolean, default: true },
    showView: { type: Boolean, default: false },
    viewLabel: { type: String, default: '' },
    reachable: { type: Object, default: () => ({ 1: true, 2: false, 3: false }) },
    guardId: { type: String, default: 'teacher-unified-import' },
    size: { type: String, default: 'xl' },
    dropCompact: { type: Boolean, default: false },
    plain: { type: Boolean, default: false },
    showLimits: { type: Boolean, default: true },
    showDownloads: { type: Boolean, default: true },
    dropHint: { type: String, default: '' },
  },
  emits: [
    'close', 'jump', 'files-selected', 'remove-file', 'edit', 'exclude', 'include',
    'choose-student', 'primary', 'confirm', 'restart', 'retry', 'view-records',
  ],
  data() {
    return { dragOver: false, page: 1, submitLock: false }
  },
  computed: {
    steps() {
      return [
        { id: 1, label: this.t('teacher.import_step_upload') },
        { id: 2, label: this.t('teacher.import_step_review') },
        { id: 3, label: this.t('teacher.import_step_complete') },
      ]
    },
    sizeLabel() {
      return this.formatFileSize(this.maxBytes)
    },
    columnKeys() {
      return new Set(this.columns.map((column) => column.key))
    },
    counts() {
      const counts = { ready: 0, invalid: 0, duplicate: 0, excluded: 0, final: 0 }
      this.rows.forEach((row) => {
        if (row.kind === 'excluded') counts.excluded += 1
        else if (row.kind === 'duplicate') counts.duplicate += 1
        else if (row.kind === 'invalid' || row.kind === 'failed' || row.kind === 'fix') counts.invalid += 1
        else {
          counts.ready += 1
          counts.final += 1
        }
      })
      return counts
    },
    pageCount() {
      return tablePageCount(this.rows.length, PAGE_SIZE)
    },
    pagedRows() {
      return tablePageSlice(this.rows, this.page, PAGE_SIZE)
    },
  },
  watch: {
    open: {
      immediate: true,
      handler(value) {
        setMobileRefreshGuard(this.guardId, Boolean(value))
        if (value) this.page = 1
      },
    },
    busy(value) {
      if (!value) this.submitLock = false
    },
    rows() {
      if (this.page > this.pageCount) this.page = 1
    },
  },
  beforeUnmount() {
    setMobileRefreshGuard(this.guardId, false)
  },
  methods: {
    formatFileSize(bytes) {
      const size = Number(bytes) || 0
      if (size < 1024) return `${size} B`
      if (size < 1024 * 1024) return `${Math.max(1, Math.round(size / 1024))} KB`
      const mb = size / (1024 * 1024)
      return `${Number.isInteger(mb) ? mb : mb.toFixed(1)} MB`
    },
    stepClass(id) {
      return { 'is-current': this.step === id, 'is-done': this.step > id }
    },
    rowClass(row) {
      return {
        'is-invalid-row': row.kind === 'invalid' || row.kind === 'failed' || row.kind === 'fix',
        'is-duplicate-row': row.kind === 'duplicate',
      }
    },
    fieldClass(row, key) {
      return {
        'is-field-error': Boolean(row.fieldErrors[key]),
        'is-field-warning': Boolean(row.fieldWarnings[key]) && !row.fieldErrors[key],
      }
    },
    unscopedIssues(row) {
      return (row.issues || []).filter((issue) => !issue.field || !this.columnKeys.has(issue.field))
    },
    kindLabel(kind) {
      const keys = {
        ready: 'teacher.import_row_ready',
        warning: 'teacher.import_row_warning',
        invalid: 'teacher.import_row_fix',
        fix: 'teacher.import_row_fix',
        duplicate: 'teacher.import_row_duplicate',
        excluded: 'teacher.import_row_excluded',
        failed: 'teacher.import_count_failed',
      }
      return this.t(keys[kind] || 'teacher.import_row_ready')
    },
    openFilePicker() {
      if (this.busy || this.uploadLocked) return
      this.$refs.fileInput?.click()
    },
    onFileInput(event) {
      this.takeFiles([...(event.target.files || [])])
      event.target.value = ''
    },
    onDrop(event) {
      this.dragOver = false
      if (this.busy || this.uploadLocked) return
      this.takeFiles([...(event.dataTransfer?.files || [])])
    },
    takeFiles(list) {
      const accepted = []
      let error = ''
      list.forEach((file) => {
        if (this.files.length + accepted.length >= this.maxFiles) {
          error = this.t('teacher.import_too_many_files', { n: this.maxFiles })
          return
        }
        if (file.size > this.maxBytes) {
          error = this.t('teacher.import_file_too_large')
          return
        }
        accepted.push(file)
      })
      this.$emit('files-selected', { files: accepted, error })
    },
    guarded(event) {
      if (this.busy || this.submitLock) return
      this.submitLock = true
      this.$emit(event)
      this.$nextTick(() => {
        if (!this.busy) this.submitLock = false
      })
    },
    downloadFailed() {
      const csv = importRowsToCsv(this.columns, this.downloadRows)
      const blob = new Blob([csv], { type: 'text/csv;charset=utf-8' })
      const url = URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = url
      link.download = this.downloadName
      link.click()
      URL.revokeObjectURL(url)
    },
    requestCancel() {
      this.$refs.dialog?.requestClose()
    },
  },
}
</script>
