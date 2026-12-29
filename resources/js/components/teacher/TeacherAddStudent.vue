<template>
  <TeacherDialog
    ref="dialog"
    :open="open"
    :title="t('teacher.add_student_title')"
    :busy="busy"
    :dirty="Boolean(name || (!practiceEmails && email))"
    compact
    :size="mobileShell ? 'lg' : 'sm'"
    class="teacher-add-student is-flow"
    @close="$emit('close')"
  >
    <div class="teacher-add-student__tabs" role="tablist" :aria-label="t('teacher.add_student_title')">
      <button type="button" role="tab" :aria-selected="mode === 'individual' ? 'true' : 'false'" :class="{ 'is-active': mode === 'individual' }" @click="mode = 'individual'">{{ t('teacher.add_student_individual') }}</button>
      <button type="button" role="tab" :aria-selected="mode === 'import' ? 'true' : 'false'" :class="{ 'is-active': mode === 'import' }" @click="mode = 'import'">{{ t('teacher.add_student_import') }}</button>
    </div>
    <form v-if="mode === 'individual'" id="teacher-add-student-form" class="teacher-add-student__form" @submit.prevent="save">
      <label class="teacher-field">
        <span>{{ t('beta_setup.student_name') }}</span>
        <input
          ref="nameField"
          v-model="name"
          class="form-control"
          required
          maxlength="120"
          autocomplete="name"
          :disabled="busy || Boolean(batch)"
          :aria-invalid="error ? 'true' : 'false'"
          :aria-describedby="error ? nameErrorId : undefined"
        >
      </label>
      <p v-if="error" :id="nameErrorId" class="teacher-inline-feedback" role="alert">{{ error }}</p>
      <template v-if="!practiceEmails">
        <button type="button" class="btn btn-link btn-sm teacher-add-student__suggest" :aria-expanded="showOptional ? 'true' : 'false'" @click="showOptional = !showOptional">{{ t('teacher.add_student_optional') }}</button>
        <template v-if="showOptional">
        <label class="teacher-field">
          <span>{{ t('teacher.import_col_email') }}</span>
          <input
            ref="emailField"
            v-model="email"
            class="form-control"
            type="email"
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
      </template>
      <p v-else class="teacher-add-student__hint">{{ t('beta_setup.add_help') }}</p>
      <label v-if="groups.length > 1" class="teacher-field">
        <span>{{ t('teacher.group') }}</span>
        <select v-model="groupId" class="form-select" required :disabled="busy || Boolean(batch)">
          <option v-for="group in groups" :key="group.id" :value="group.id">{{ group.name }}</option>
        </select>
      </label>
    </form>
    <div v-else class="teacher-add-student__import">
      <p class="teacher-add-student__hint">{{ t('beta_setup.import_help') }}</p>
      <a class="btn btn-outline-secondary" href="/api/teacher/imports/samples/csv">{{ t('teacher.import_templates_toggle') }}</a>
      <button type="button" class="btn btn-primary" @click="$emit('import')">{{ t('teacher.add_student_import') }}</button>
    </div>
    <template #footer>
      <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="$refs.dialog.requestClose()">{{ t('teacher.cancel') }}</button>
      <button v-if="mode === 'individual'" type="submit" form="teacher-add-student-form" class="btn btn-primary" :disabled="busy || !resolvedGroupId || !name.trim()">
        {{ t(busy ? 'teacher.saving_pending' : 'beta_setup.add') }}
      </button>
    </template>
  </TeacherDialog>
</template>
<script>
import TeacherDialog from './TeacherDialog.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import { createClientMessageId, learningApi } from '../../scripts/api/learning'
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
  emits: ['close', 'created', 'import'],
  data() {
    addStudentUid += 1
    return {
      name: '',
      email: '',
      mode: 'individual',
      showOptional: false,
      groupId: null,
      busy: false,
      error: '',
      batch: null,
      requestId: '',
      emailHelpId: `teacher-add-student-email-help-${addStudentUid}`,
      nameErrorId: `teacher-add-student-name-error-${addStudentUid}`,
    }
  },
  watch: {
    open(value) {
      if (value) {
        this.name = ''
        this.email = ''
        this.mode = 'individual'
        this.showOptional = false
        this.error = ''
        this.batch = null
        this.requestId = ''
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
      if (this.busy || !groupId || !this.name.trim()) return
      this.busy = true
      this.error = ''
      try {
        if (!this.requestId) this.requestId = createClientMessageId()
        await learningApi.createTeacherStudent({
          name: this.name.trim(),
          email: this.practiceEmails ? '' : this.email.trim(),
          groupId,
          requestId: this.requestId,
        })
        this.finish()
      } catch (error) {
        this.error = teacherErrorMessage(error, this.t.bind(this))
        this.$nextTick(() => {
          const field = /email/i.test(this.error) ? this.$refs.emailField : this.$refs.nameField
          field?.focus?.()
        })
      }
      finally { this.busy = false }
    },
  },
}
</script>
<style scoped>
.teacher-add-student__tabs { display: flex; gap: 8px; margin-bottom: 14px; }
.teacher-add-student__tabs button { min-height: 44px; border: 1px solid var(--border); border-radius: 999px; background: transparent; color: var(--text-muted); padding: 6px 12px; }
.teacher-add-student__tabs button.is-active { background: var(--accent-light); color: var(--accent-strong); border-color: transparent; }
.teacher-add-student__import { display: grid; gap: 12px; }
.teacher-add-student__form { display: grid; gap: 14px; }
.teacher-add-student__hint { margin: -6px 0 0; color: var(--text-subtle); font-size: .76rem; line-height: 1.6; }
.teacher-add-student__suggest { justify-self: start; padding-inline: 0; margin-top: -8px; }
.teacher-add-student__form :is(.form-control, .form-select) { min-height: 48px; border-radius: 12px; font-size: max(16px, .95rem); }
</style>
