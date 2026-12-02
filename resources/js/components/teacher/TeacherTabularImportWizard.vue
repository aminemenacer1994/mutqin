<template>
  <TeacherImportShell
    :open="open"
    :title="dialogTitle"
    :eyebrow="t(copy.eyebrowKey)"
    :busy="busy"
    :dirty="dirty"
    :step="step"
    :error="error"
    :instructions="t(copy.helpKey)"
    :formats-text="copy.formats"
    :samples-help="t(copy.samplesHelpKey)"
    :samples="copy.samples"
    :accept="copy.accept"
    :max-bytes="maxBytes"
    :max-files="1"
    :files="file ? [file] : []"
    :drop-label="t(copy.dropKey)"
    :columns="importColumns"
    :rows="reviewRows"
    association-field="student"
    :empty-label="t(copy.emptyKey)"
    :primary-label="t('teacher.import_start')"
    :primary-disabled="primaryDisabled"
    :confirm-label="t(copy.confirmKey)"
    :confirm-disabled="!canConfirm"
    :complete="completeState"
    :download-rows="downloadRows"
    :download-name="copy.downloadName"
    :show-view="Boolean(outcome?.succeeded)"
    :view-label="t(copy.viewKey)"
    :reachable="reachable"
    :guard-id="copy.guardId"
    @close="$emit('close')"
    @jump="onJump"
    @files-selected="onFilesSelected"
    @remove-file="onRemoveFile"
    @edit="onEdit"
    @exclude="onExclude"
    @include="onInclude"
    @choose-student="onChooseStudent"
    @primary="runPreview"
    @confirm="runCommit"
    @restart="resetImport"
    @retry="retryFailed"
    @view-records="$emit('view-records')"
  >
    <template #review-options>
      <slot name="review-options" />
    </template>
    <template #upload-after>
      <label class="teacher-field mt-3 mb-0">
        <span class="form-label">{{ t('teacher.import_paste_optional') }}</span>
        <textarea
          v-model="pasted"
          class="form-control"
          rows="4"
          :disabled="busy || Boolean(file)"
          :placeholder="t('teacher.import_paste_placeholder')"
        ></textarea>
      </label>
    </template>
  </TeacherImportShell>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import TeacherImportShell from './TeacherImportShell.vue'
import { assignmentCommit, assignmentPreview, planCommit, planPreview, tabularImportMixin } from '../../scripts/teacher/tabularImport'

const MAX_BYTES = 10 * 1024 * 1024

export default {
  name: 'TeacherTabularImportWizard',
  components: { TeacherImportShell },
  mixins: [i18nMixin, tabularImportMixin],
  props: {
    kind: { type: String, default: 'assignment' },
    previewFn: { type: Function, default: null },
    commitFn: { type: Function, default: null },
    replaceDrafts: { type: Boolean, default: false },
    saveAdditional: { type: Boolean, default: false },
  },
  data() {
    return { maxBytes: MAX_BYTES }
  },
  computed: {
    canConfirm() {
      const rows = this.reviewRows
      if (rows.some((row) => row.kind === 'ready' || row.kind === 'warning')) return true
      if (this.kind !== 'plan' || (!this.replaceDrafts && !this.saveAdditional)) return false
      return rows.some((row) => row.kind === 'duplicate')
    },
    copy() {
      if (this.kind === 'plan') {
        return {
          eyebrowKey: 'teacher.plan_import_eyebrow',
          helpKey: 'teacher.plan_import_help',
          samplesHelpKey: 'teacher.plan_import_templates_help',
          confirmKey: 'teacher.plan_import_confirm',
          emptyKey: 'teacher.plan_import_empty',
          viewKey: 'teacher.import_view_plans',
          dropKey: 'teacher.plan_import_drop_label',
          formats: 'CSV, Markdown, JSON',
          accept: '.csv,.md,.markdown,.json,.txt,text/csv,application/json,text/markdown,text/plain',
          downloadName: 'mutqin-learning-plans-failed.csv',
          guardId: 'teacher-plan-import',
          samples: [
            { format: 'csv', label: 'CSV', url: '/api/teacher/learning-plan-imports/samples/csv' },
            { format: 'md', label: 'Markdown', url: '/api/teacher/learning-plan-imports/samples/md' },
            { format: 'json', label: 'JSON', url: '/api/teacher/learning-plan-imports/samples/json' },
          ],
        }
      }
      return {
        eyebrowKey: 'teacher.assignment_import_eyebrow',
        helpKey: 'teacher.assignment_import_help',
        samplesHelpKey: 'teacher.assignment_import_templates_help',
        confirmKey: 'teacher.assignment_import_confirm',
        emptyKey: 'teacher.assignment_import_empty',
        viewKey: 'teacher.import_view_assignments',
        dropKey: 'teacher.assignment_import_drop_label',
        formats: 'CSV, Markdown, JSON',
        accept: '.csv,.md,.markdown,.json,.txt,text/csv,application/json,text/markdown,text/plain',
        downloadName: 'mutqin-assignments-failed.csv',
        guardId: 'teacher-assignment-import',
        samples: [
          { format: 'csv', label: 'CSV', url: '/api/teacher/assignment-imports/samples/csv' },
          { format: 'md', label: 'Markdown', url: '/api/teacher/assignment-imports/samples/md' },
          { format: 'json', label: 'JSON', url: '/api/teacher/assignment-imports/samples/json' },
        ],
      }
    },
    completeHelpKey() {
      return this.kind === 'plan' ? 'teacher.plan_import_done_help' : 'teacher.assignment_import_done_help'
    },
    emptyKey() {
      return this.copy.emptyKey
    },
    dialogTitle() {
      const labels = [
        this.t('teacher.import_step_upload'),
        this.t('teacher.import_step_review'),
        this.t('teacher.import_step_complete'),
      ]
      return labels[this.step - 1] || this.t(this.kind === 'plan' ? 'teacher.plan_import_title' : 'teacher.assignment_import_title')
    },
    importColumns() {
      if (this.kind === 'plan') {
        return [
          { key: 'student', label: this.t('teacher.student') },
          { key: 'class_name', label: this.t('teacher.group') },
          { key: 'plan_title', label: this.t('teacher.import_col_title') },
          { key: 'cadence', label: this.t('teacher.plan_import_schedule') },
          { key: 'starts_on', label: this.t('teacher.plan_import_start'), dir: 'ltr' },
          { key: 'ends_on', label: this.t('teacher.plan_import_end'), dir: 'ltr' },
          { key: 'assignment_type', label: this.t('teacher.hifz_task_type') },
          { key: 'surah', label: this.t('teacher.surah') },
          { key: 'ayah_start', label: this.t('teacher.assignment_import_col_start'), dir: 'ltr' },
          { key: 'ayah_end', label: this.t('teacher.assignment_import_col_end'), dir: 'ltr' },
          { key: 'due_date', label: this.t('teacher.due_date'), dir: 'ltr' },
        ]
      }
      return [
        { key: 'student', label: this.t('teacher.student') },
        { key: 'class_name', label: this.t('teacher.group') },
        { key: 'title', label: this.t('teacher.assignment_import_col_title') },
        { key: 'assignment_type', label: this.t('teacher.hifz_task_type') },
        { key: 'learning_category', label: this.t('teacher.import_col_category') },
        { key: 'surah', label: this.t('teacher.surah') },
        { key: 'ayah_start', label: this.t('teacher.assignment_import_col_start'), dir: 'ltr' },
        { key: 'ayah_end', label: this.t('teacher.assignment_import_col_end'), dir: 'ltr' },
        { key: 'due_date', label: this.t('teacher.due_date'), dir: 'ltr' },
      ]
    },
  },
  methods: {
    previewRequest(payload) {
      if (typeof this.previewFn === 'function') return this.previewFn(payload)
      return this.kind === 'plan' ? planPreview(payload) : assignmentPreview(payload)
    },
    commitRequest(rows) {
      if (typeof this.commitFn === 'function') return this.commitFn(rows)
      return this.kind === 'plan' ? planCommit(rows) : assignmentCommit(rows)
    },
  },
}
</script>
