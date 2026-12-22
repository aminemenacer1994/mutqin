<template>
  <button v-if="completed" type="button" class="btn btn-outline-secondary" @click="begin">{{ t('teacher.reopen_homework') }}</button>
  <TeacherDialog :open="open" size="sm" stacked class="teacher-reopen-dialog" :title="t('teacher.reopen_homework')" :busy="busy" @close="open = false">
    <p>{{ t('teacher.reopen_homework_confirm') }}</p>
    <label class="teacher-field">
      <span>{{ t('teacher.reopen_homework_note') }}</span>
      <textarea v-model="note" class="form-control" rows="3" maxlength="2000" :disabled="busy"></textarea>
    </label>
    <p v-if="error" class="teacher-inline-feedback" role="alert">{{ error }}</p>
    <template #footer>
      <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="open = false">{{ t('teacher.cancel') }}</button>
      <button type="button" class="btn btn-primary" :disabled="busy" @click="save">{{ t(busy ? 'teacher.saving' : 'teacher.reopen_homework') }}</button>
    </template>
  </TeacherDialog>
</template>
<script>
import TeacherDialog from './TeacherDialog.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { learningApi, createClientMessageId } from '../../scripts/api/learning'
import { teacherErrorMessage } from '../../scripts/teacher/errors'
import { pushAppToast } from '../../utils/appToast'
export default {
  components: { TeacherDialog },
  mixins: [i18nMixin],
  props: { recipient: { type: Object, required: true } },
  emits: ['reopened'],
  data() { return { open: false, busy: false, note: '', error: '', requestId: '', version: 0 } },
  computed: { completed() { return this.recipient.status === 'completed' || this.recipient.review_state === 'approved' } },
  methods: {
    begin() {
      this.note = ''
      this.error = ''
      this.requestId = createClientMessageId()
      this.version = this.recipient.review_version ?? this.recipient.completion_evidence?.reviews?.length ?? 0
      this.open = true
    },
    async save() {
      if (this.busy) return
      const recipientId = this.recipient.id
      const requestId = this.requestId
      this.busy = true
      this.error = ''
      try {
        const result = await learningApi.reopenTeacherAssignmentRecipient(recipientId, {
          note: this.note.trim() || null, review_version: this.version, client_request_id: requestId,
        })
        if (Number(this.recipient?.id) !== Number(recipientId) || this.requestId !== requestId) return
        this.open = false
        this.$emit('reopened', result.recipient)
        pushAppToast({ kind: 'success', message: this.t('teacher.reopen_homework_saved') })
      } catch (error) { this.error = teacherErrorMessage(error, this.t.bind(this)) }
      finally {
        if (Number(this.recipient?.id) === Number(recipientId) && this.requestId === requestId) {
          this.busy = false
        }
      }
    },
  },
}
</script>
