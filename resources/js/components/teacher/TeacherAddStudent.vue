<template>
  <TeacherDialog ref="dialog" :open="open" :title="t('beta_setup.add')" :busy="busy" :dirty="Boolean(name || email)" class="teacher-add-student" @close="$emit('close')">
    <form id="teacher-add-student-form" @submit.prevent="save">
      <p v-if="error" class="teacher-inline-feedback" role="alert">{{ error }}</p>
      <label class="teacher-field"><span>{{ t('beta_setup.student_name') }}</span><input v-model="name" class="form-control" required maxlength="120" autocomplete="off" :disabled="busy || Boolean(batch)"></label>
      <label class="teacher-field mt-3"><span>{{ t('teacher.import_col_email') }}</span><input v-model="email" class="form-control" type="email" required maxlength="255" autocomplete="off" :disabled="busy || Boolean(batch)"></label>
      <label v-if="groups.length > 1" class="teacher-field mt-3"><span>{{ t('teacher.group') }}</span><select v-model="groupId" class="form-select" required :disabled="busy || Boolean(batch)"><option v-for="group in groups" :key="group.id" :value="group.id">{{ group.name }}</option></select></label>
      <p v-if="!allowed" class="teacher-inline-feedback">{{ t('teacher.beta_imports_locked') }}</p>
      <p v-if="matched" class="teacher-inline-feedback">{{ t('teacher.mobile_existing_student') }}</p>
    </form>
    <template #footer>
      <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="$refs.dialog.requestClose()">{{ t('teacher.cancel') }}</button>
      <button type="submit" form="teacher-add-student-form" class="btn btn-primary" :disabled="busy || !allowed || !groupId || !name.trim() || !email.trim()">{{ t(busy ? 'teacher.saving' : matched ? 'teacher.import_confirm' : 'beta_setup.add') }}</button>
    </template>
  </TeacherDialog>
</template>
<script>
import TeacherDialog from './TeacherDialog.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { learningApi } from '../../scripts/api/learning'
import { teacherErrorMessage } from '../../scripts/teacher/errors'
import { pushAppToast } from '../../utils/appToast'
export default {
  components: { TeacherDialog },
  mixins: [i18nMixin],
  props: { open: Boolean, groups: { type: Array, default: () => [] }, allowed: { type: Boolean, default: true } },
  emits: ['close', 'created'],
  data() { return { name: '', email: '', groupId: null, busy: false, error: '', batch: null, matched: false } },
  watch: {
    open(value) { if (value) { this.name = ''; this.email = ''; this.error = ''; this.batch = null; this.matched = false; this.groupId = this.groups[0]?.id || null } },
    groups(value) { if (!this.groupId) this.groupId = value[0]?.id || null },
  },
  methods: {
    finish() {
      this.$emit('created')
      this.$emit('close')
      pushAppToast({ kind: 'success', message: this.t('beta_setup.student_added') })
    },
    async save() {
      if (this.busy || !this.allowed || !this.groupId) return
      this.busy = true
      this.error = ''
      try {
        if (!this.batch) {
          const cell = value => `"${value.trim().replaceAll('"', '""')}"`
          const file = new File([`name,email\n${cell(this.name)},${cell(this.email)}\n`], 'student.csv', { type: 'text/csv' })
          this.batch = await learningApi.createTeacherStudentImport(this.groupId, { files: [file] })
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
