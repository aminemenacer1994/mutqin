<template>
  <TeacherDialog
    ref="dialog"
    :open="open"
    :title="t('teacher.add_student_title')"
    :busy="busy"
    :dirty="Boolean(name || (!practiceEmails && email))"
    compact
    size="sm"
    class="teacher-add-student is-flow"
    @close="$emit('close')"
  >
    <form id="teacher-add-student-form" class="teacher-add-student__form" @submit.prevent="save">
      <p v-if="error" class="teacher-inline-feedback" role="alert">{{ error }}</p>
      <label class="teacher-field">
        <span>{{ t('beta_setup.student_name') }}</span>
        <input
          v-model="name"
          class="form-control"
          required
          maxlength="120"
          autocomplete="name"
          :disabled="busy || Boolean(batch)"
        >
      </label>
      <template v-if="!practiceEmails">
        <label class="teacher-field">
          <span>{{ t('teacher.import_col_email') }}</span>
          <input
            v-model="email"
            class="form-control"
            type="email"
            required
            maxlength="255"
            autocomplete="email"
            :disabled="busy || Boolean(batch)"
            :aria-describedby="emailHelpId"
          >
        </label>
        <p :id="emailHelpId" class="teacher-add-student__hint">{{ t('teacher.add_student_email_hint') }}</p>
        <button
          v-if="teacherId && !email.trim()"
          type="button"
          class="btn btn-link btn-sm teacher-add-student__suggest"
          :disabled="busy || !name.trim() || Boolean(batch)"
          @click="applySuggestedEmail"
        >
          {{ t('teacher.add_student_suggest_email') }}
        </button>
      </template>
      <p v-else class="teacher-add-student__hint">{{ t('beta_setup.add_help') }}</p>
      <label v-if="groups.length > 1" class="teacher-field">
        <span>{{ t('teacher.group') }}</span>
        <select v-model="groupId" class="form-select" required :disabled="busy || Boolean(batch)">
          <option v-for="group in groups" :key="group.id" :value="group.id">{{ group.name }}</option>
        </select>
      </label>
    </form>
    <template #footer>
      <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="$refs.dialog.requestClose()">{{ t('teacher.cancel') }}</button>
      <button type="submit" form="teacher-add-student-form" class="btn btn-primary" :disabled="busy || !resolvedGroupId || !name.trim() || (!practiceEmails && !email.trim())">
        {{ t(busy ? 'teacher.saving' : 'beta_setup.add') }}
      </button>
    </template>
  </TeacherDialog>
</template>
<script>
import TeacherDialog from './TeacherDialog.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import { learningApi } from '../../scripts/api/learning'
import { teacherErrorMessage } from '../../scripts/teacher/errors'
import { pushAppToast } from '../../utils/appToast'

let addStudentUid = 0

export default {
  components: { TeacherDialog },
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    open: Boolean,
    groups: { type: Array, default: () => [] },
    teacherId: { type: Number, default: null },
    practiceEmails: { type: Boolean, default: false },
  },
  emits: ['close', 'created'],
  data() {
    addStudentUid += 1
    return {
      name: '',
      email: '',
      groupId: null,
      busy: false,
      error: '',
      batch: null,
      emailHelpId: `teacher-add-student-email-help-${addStudentUid}`,
    }
  },
  watch: {
    open(value) {
      if (value) {
        this.name = ''
        this.email = ''
        this.error = ''
        this.batch = null
        this.groupId = this.groups[0]?.id || null
      }
    },
    groups(value) {
      if (!this.groupId) this.groupId = value[0]?.id || null
    },
  },
  computed: {
    resolvedGroupId() {
      return this.groupId || this.groups[0]?.id || null
    },
  },
  methods: {
    slugify(value) {
      return value.trim().toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '') || 'student'
    },
    suggestedEmail() {
      if (!this.teacherId || !this.name.trim()) return ''
      return `${this.slugify(this.name)}+${this.teacherId}.custom@students.beta.mutqin.test`
    },
    importEmail() {
      if (this.practiceEmails) return this.practiceImportEmail()
      return this.email.trim()
    },
    applySuggestedEmail() {
      const suggested = this.suggestedEmail()
      if (suggested) this.email = suggested
    },
    practiceImportEmail() {
      if (!this.teacherId || !this.name.trim()) return ''
      const slug = this.slugify(this.name) || 'student'
      return `${slug}+${this.teacherId}.${Date.now()}@students.beta.mutqin.test`
    },
    finish() {
      this.$emit('created')
      this.$emit('close')
      pushAppToast({ kind: 'success', message: this.t('beta_setup.student_added') })
    },
    async save() {
      const groupId = this.resolvedGroupId
      if (this.busy || !groupId) return
      this.busy = true
      this.error = ''
      try {
        if (!this.batch) {
          const cell = value => `"${value.trim().replaceAll('"', '""')}"`
          // Resolve the phone form's email without changing the desktop save path.
          const email = this.mobileShell ? this.importEmail() : this.importEmail
          const file = new File([`name,email\n${cell(this.name)},${cell(email)}\n`], 'student.csv', { type: 'text/csv' })
          this.batch = await learningApi.createTeacherStudentImport(groupId, { files: [file] })
        }
        if (['uploaded', 'processing'].includes(this.batch.status)) this.batch = await learningApi.processTeacherStudentImport(this.batch.id)
        this.batch = await learningApi.getTeacherStudentImport(this.batch.id)
        if (this.batch.status === 'completed' && Number(this.batch.rows_imported) > 0) { this.finish(); return }
        const row = this.batch.rows?.[0]
        if (!row || ['invalid', 'failed', 'skipped'].includes(row.status)) {
          this.error = this.t('teacher.mobile_student_invalid')
          this.batch = null
          return
        }
        const result = await learningApi.commitTeacherStudentImport(this.batch.id, { runAsync: false })
        if (result.status !== 'completed' || !Number(result.rows_imported)) { this.error = this.t('teacher.mobile_student_invalid'); return }
        this.finish()
      } catch (error) { this.error = teacherErrorMessage(error, this.t.bind(this)) }
      finally { this.busy = false }
    },
  },
}
</script>
<style scoped>
.teacher-add-student__form { display: grid; gap: 14px; }
.teacher-add-student__hint { margin: -6px 0 0; color: var(--text-subtle); font-size: .76rem; line-height: 1.6; }
.teacher-add-student__suggest { justify-self: start; padding-inline: 0; margin-top: -8px; }
.teacher-add-student__form :is(.form-control, .form-select) { min-height: 48px; border-radius: 12px; font-size: max(16px, .95rem); }
</style>
