<template>
  <TeacherDialog
    ref="dialog"
    :open="open"
    :title="t('teacher.add_student_title')"
    :eyebrow="t('beta_setup.add')"
    :busy="busy"
    :dirty="Boolean(name || email)"
    :compact="mobileShell"
    size="sm"
    class="teacher-add-student"
    @close="$emit('close')"
  >
    <p class="teacher-add-student__lede">{{ t('teacher.add_student_lede') }}</p>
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
          @input="maybeSuggestEmail"
        >
      </label>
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
          @input="emailTouched = true"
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
      <label v-if="groups.length > 1" class="teacher-field">
        <span>{{ t('teacher.group') }}</span>
        <select v-model="groupId" class="form-select" required :disabled="busy || Boolean(batch)">
          <option v-for="group in groups" :key="group.id" :value="group.id">{{ group.name }}</option>
        </select>
      </label>
      <p v-if="!allowed" class="teacher-inline-feedback">{{ t('teacher.beta_imports_locked') }}</p>
      <p v-if="matched" class="teacher-inline-feedback">{{ t('teacher.mobile_existing_student') }}</p>
    </form>
    <template #footer>
      <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="$refs.dialog.requestClose()">{{ t('teacher.cancel') }}</button>
      <button type="submit" form="teacher-add-student-form" class="btn btn-primary" :disabled="busy || !allowed || !resolvedGroupId || !name.trim() || !email.trim()">
        {{ t(busy ? 'teacher.saving' : matched ? 'teacher.import_confirm' : 'beta_setup.add') }}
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
    allowed: { type: Boolean, default: true },
    teacherId: { type: Number, default: null },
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
      matched: false,
      emailTouched: false,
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
        this.matched = false
        this.emailTouched = false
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
    maybeSuggestEmail() {
      if (this.emailTouched || this.email.trim()) return
      const suggested = this.suggestedEmail()
      if (suggested) this.email = suggested
    },
    applySuggestedEmail() {
      const suggested = this.suggestedEmail()
      if (suggested) this.email = suggested
    },
    finish() {
      this.$emit('created')
      this.$emit('close')
      pushAppToast({ kind: 'success', message: this.t('beta_setup.student_added') })
    },
    async save() {
      const groupId = this.resolvedGroupId
      if (this.busy || !this.allowed || !groupId) return
      this.busy = true
      this.error = ''
      try {
        if (!this.batch) {
          const cell = value => `"${value.trim().replaceAll('"', '""')}"`
          const file = new File([`name,email\n${cell(this.name)},${cell(this.email)}\n`], 'student.csv', { type: 'text/csv' })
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
        if (row.matched_user_id && !this.matched) { this.matched = true; return }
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
.teacher-add-student__lede { margin: 0 0 16px; color: var(--text-muted); font-size: .88rem; line-height: 1.65; }
.teacher-add-student__form { display: grid; gap: 14px; }
.teacher-add-student__hint { margin: -6px 0 0; color: var(--text-subtle); font-size: .76rem; line-height: 1.6; }
.teacher-add-student__suggest { justify-self: start; padding-inline: 0; margin-top: -8px; }
.teacher-add-student__form :is(.form-control, .form-select) { min-height: 48px; border-radius: 12px; font-size: max(16px, .95rem); }
</style>