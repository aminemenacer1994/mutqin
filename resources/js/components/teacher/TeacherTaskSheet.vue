<template>
  <TeacherDialog
    ref="dialog"
    :open="open"
    :title="editing ? t('teacher.task_edit') : t('teacher.assign_form_title')"
    :close-label="t('teacher.close')"
    :busy="saving"
    :dirty="isDirty"
    compact
    class="teacher-task-dialog"
    @close="$emit('close')"
  >
    <form :id="formId" class="teacher-task-form teacher-homework-form" @submit.prevent="submit">
      <p v-if="error" class="teacher-inline-feedback" role="alert">{{ error }}</p>
      <p v-if="suggestionNote" class="teacher-suggestion__form-note">
        <span>{{ suggestionNote }}</span>
        <span class="teacher-suggestion__hint">{{ t('teacher.suggestion_confirm_hint') }}</span>
      </p>
      <p v-if="planPrefillNote" class="teacher-homework-form__preview">{{ planPrefillNote }}</p>
      <p v-if="passagePreview" class="teacher-homework-form__preview">{{ passagePreview }}</p>
      <div class="teacher-form-grid teacher-form-grid--task">
        <div v-if="!bulkStudents.length && !(mobileShell && !editing)" class="teacher-form-field" :class="mobileShell ? 'teacher-form-field--half' : 'teacher-form-field--full'">
          <label class="form-label" :for="`${formId}-student`">{{ t('teacher.student') }}</label>
          <div class="teacher-task-modal__student-picker">
            <input
              :id="`${formId}-student`"
              ref="studentField"
              v-model="studentQuery"
              class="form-control"
              type="search"
              autocomplete="off"
              role="combobox"
              aria-autocomplete="list"
              :aria-controls="`${formId}-student-options`"
              :aria-activedescendant="studentOptionsOpen && filteredStudents[highlightedStudent] ? `${formId}-student-option-${highlightedStudent}` : undefined"
              :aria-expanded="studentOptionsOpen ? 'true' : 'false'"
              :placeholder="t('teacher.student_search_placeholder')"
              :disabled="editing"
              :required="!bulkStudents.length"
              @input="onStudentInput"
              @click="openStudentOptions"
              @keydown.down.prevent="moveStudent(1)"
              @keydown.up.prevent="moveStudent(-1)"
              @keydown.enter.prevent="chooseHighlightedStudent"
              @keydown.esc="onStudentEscape"
              @blur="closeStudentOptions"
            >
            <ul v-if="studentOptionsOpen && !editing" :id="`${formId}-student-options`" class="teacher-task-modal__student-options" role="listbox">
              <li v-for="(student, index) in filteredStudents" :key="student.id" :id="`${formId}-student-option-${index}`" role="option" :aria-selected="index === highlightedStudent" :class="{ 'is-highlighted': index === highlightedStudent }" @mousedown.prevent @click.prevent="chooseStudent(student)">{{ rosterDisplayName(student) }}</li>
              <li v-if="!filteredStudents.length" class="teacher-task-modal__student-no-results">{{ t('teacher.student_no_results') }}</li>
            </ul>
          </div>
        </div>
        <div v-if="!editing && mobileShell" class="teacher-form-field teacher-form-field--full teacher-task-form__mobile-students">
          <label class="form-label" :for="`${formId}-bulk-search`">{{ t('teacher.search') }}</label>
          <input :id="`${formId}-bulk-search`" v-model="bulkQuery" class="form-control" type="search" autocomplete="off" :placeholder="t('teacher.student_search_placeholder')">
          <div v-if="bulkQuery.trim()" class="teacher-bulk-picker__list">
            <label v-for="student in bulkOptions" :key="`m-${student.id}`">
              <input type="checkbox" :checked="selectedStudentIds.includes(Number(student.id))" @change="toggleBulkStudent(student, $event.target.checked)">
              <span dir="auto">{{ rosterDisplayName(student) }}</span>
            </label>
          </div>
          <ul v-if="selectedStudentIds.length" class="teacher-task-form__selected-students">
            <li v-for="id in selectedStudentIds" :key="`sel-${id}`">
              <span dir="auto">{{ rosterDisplayName(students.find((student) => Number(student.id) === Number(id)) || { id, name: String(id) }) }}</span>
              <button type="button" class="btn btn-link btn-sm" :aria-label="t('teacher.close')" @click="toggleBulkStudent({ id }, false)">×</button>
            </li>
          </ul>
        </div>
        <div class="teacher-form-field teacher-form-field--half">
          <label class="form-label" :for="`${formId}-category`">{{ t('teacher.hifz_task_type') }}</label>
          <select :id="`${formId}-category`" ref="categoryField" class="form-select" :value="form.task_type || ''" required @change="onTaskTypeChange($event.target.value)">
            <option value="" disabled>{{ t('teacher.hifz_choose_type') }}</option>
            <option v-for="type in taskTypes" :key="type.id" :value="type.id">{{ mobileShell ? teacherTaskTypePlainLabel(type.id, t) : t(type.labelKey) }}</option>
          </select>
        </div>
        <div class="teacher-form-field teacher-form-field--half">
          <label class="form-label" :for="`${formId}-surah`">{{ t('teacher.surah') }}</label>
          <TeacherSurahSelect :id="`${formId}-surah`" :model-value="form.surah_number" :surahs="surahs" :disabled="saving" @update:model-value="onSurahChange" />
        </div>
        <div class="teacher-form-field teacher-form-field--quarter">
          <label class="form-label" :for="`${formId}-from`">{{ t('teacher.from') }}</label>
          <input :id="`${formId}-from`" class="form-control" :value="form.ayah_start" type="number" min="1" :max="selectedSurahAyahCount || undefined" :aria-invalid="rangeError ? 'true' : 'false'" :aria-describedby="rangeError ? `${formId}-range-error` : undefined" inputmode="numeric" required @input="patch('ayah_start', Number($event.target.value))">
        </div>
        <div class="teacher-form-field teacher-form-field--quarter">
          <label class="form-label" :for="`${formId}-to`">{{ t('teacher.to') }}</label>
          <input :id="`${formId}-to`" class="form-control" :value="form.ayah_end" type="number" min="1" :max="selectedSurahAyahCount || undefined" :aria-invalid="rangeError ? 'true' : 'false'" :aria-describedby="rangeError ? `${formId}-range-error` : undefined" inputmode="numeric" required @input="patch('ayah_end', Number($event.target.value))">
        </div>
        <div v-if="rangeError" class="teacher-form-field teacher-form-field--full">
          <p :id="`${formId}-range-error`" class="text-danger small mb-0" role="alert">{{ rangeError }}</p>
        </div>
        <div v-if="!isExaminationTask && showTargetError" class="teacher-form-field teacher-form-field--half teacher-form-field--reps">
          <label class="form-label" :for="`${formId}-reps`">{{ requirementLabel }}</label>
          <input :id="`${formId}-reps`" class="form-control" :class="{ 'is-invalid': showTargetError }" :value="form.repetition_target" type="number" min="1" max="50" inputmode="numeric" required :aria-invalid="showTargetError ? 'true' : 'false'" :aria-describedby="showTargetError ? `${formId}-reps-error` : undefined" @input="patch('repetition_target', $event.target.value)">
          <p v-if="showTargetError" :id="`${formId}-reps-error`" class="text-danger small mb-0 mt-1" role="alert">{{ targetError }}</p>
        </div>
        <div v-if="showRecordingOption" class="teacher-form-field teacher-form-field--full teacher-task-form__recording">
          <label class="form-check" :for="`${formId}-recording`">
            <input :id="`${formId}-recording`" class="form-check-input" type="checkbox" :checked="Boolean(form.recording_required)" :disabled="saving" @change="onRecordingChange($event.target.checked)">
            <span class="form-check-label">{{ t('teacher.recording_required') }}</span>
          </label>
        </div>
        <div class="teacher-form-pair">
        <div class="teacher-form-field teacher-form-field--due">
          <label class="form-label" :for="`${formId}-due`">{{ t('teacher.due_date') }}</label>
          <input
            :id="`${formId}-due`"
            class="form-control"
            :class="{ 'is-invalid': showDueError }"
            :value="form.due_at"
            type="date"
            :min="editing ? undefined : minDueDate"
            required
            :aria-invalid="showDueError ? 'true' : 'false'"
            :aria-describedby="showDueError ? `${formId}-due-error` : undefined"
            @input="onDueInput($event.target.value)"
          >
          <p v-if="showDueError" :id="`${formId}-due-error`" class="text-danger small mb-0 mt-1" role="alert">{{ dueError }}</p>
        </div>
        <div v-if="!editing" class="teacher-form-field teacher-form-field--due">
          <label class="form-label" :for="`${formId}-repeat`">{{ t('teacher.repeat_label') }}</label>
          <select :id="`${formId}-repeat`" class="form-select" :value="form.repeat || 'never'" :disabled="saving" @change="onRepeatChange($event.target.value)">
            <option value="never">{{ t('teacher.repeat_never') }}</option>
            <option value="daily">{{ t('teacher.repeat_daily') }}</option>
            <option value="weekly">{{ t('teacher.repeat_weekly') }}</option>
          </select>
        </div>
        </div>
        <div v-if="!editing && form.repeat && form.repeat !== 'never'" class="teacher-form-field teacher-form-field--full teacher-repeat-fields">
          <div v-if="form.repeat === 'weekly'" class="teacher-repeat-fields__days">
            <p class="form-label" :id="`${formId}-repeat-days`">{{ t('teacher.repeat_weekdays') }}</p>
            <div class="teacher-weekday-chips" role="group" :aria-labelledby="`${formId}-repeat-days`">
              <button
                v-for="day in weekdayOptions"
                :key="day.id"
                type="button"
                class="teacher-weekday-chip"
                :class="{ 'is-selected': selectedWeekdays.includes(day.id) }"
                :aria-pressed="selectedWeekdays.includes(day.id) ? 'true' : 'false'"
                :disabled="saving"
                @click="toggleWeekday(day.id)"
              >{{ t(day.labelKey) }}</button>
            </div>
          </div>
          <div class="teacher-repeat-fields__end">
            <label class="form-label" :for="`${formId}-repeat-end`">{{ t('teacher.repeat_end_date') }} <span class="text-body-secondary fw-normal">{{ t('teacher.optional_short') }}</span></label>
            <input
              :id="`${formId}-repeat-end`"
              class="form-control"
              :class="{ 'is-invalid': showRepeatError }"
              :value="form.repeat_ends_on || ''"
              type="date"
              :min="form.due_at || minDueDate"
              :disabled="saving"
              @input="patch('repeat_ends_on', $event.target.value)"
            >
            <p class="text-body-secondary small mb-0 mt-1">{{ t('teacher.repeat_end_help') }}</p>
          </div>
          <p v-if="repeatPreview" class="teacher-homework-form__preview mb-0">{{ repeatPreview }}</p>
          <p v-if="showRepeatError" class="text-danger small mb-0" role="alert">{{ repeatError }}</p>
        </div>
        <component :is="mobileShell ? 'details' : 'div'" class="teacher-form-field teacher-form-field--full teacher-task-form__optional" @toggle="keepRecordingVisible">
          <summary v-if="mobileShell">{{ t('teacher.feedback') }} <span class="text-body-secondary fw-normal">{{ t('teacher.optional_short') }}</span><i class="bi bi-chevron-down" aria-hidden="true"></i></summary>
          <label class="form-label" :class="{ 'visually-hidden': mobileShell }" :for="`${formId}-feedback`">{{ t('teacher.feedback') }} <span class="text-body-secondary fw-normal">{{ t('teacher.optional_short') }}</span></label>
          <textarea :id="`${formId}-feedback`" class="form-control" :value="form.feedback" rows="2" maxlength="2000" :placeholder="t('teacher.task_message_prompt')" @input="patch('feedback', $event.target.value)"></textarea>
          <div class="teacher-task-form__voice-instruction mt-2">
            <TeacherAudioFeedbackPlayer
              v-if="savedInstructionAudio?.available && savedInstructionAudio?.url && !instructionVoiceState?.hasRecording"
              :src="savedInstructionAudio.url"
              :duration-ms="savedInstructionAudio.duration_ms"
              compact
              :play-label="t('teacher.assignment_voice_instruction_label')"
              :pause-label="t('teacher.pause_recording')"
            />
            <div class="teacher-task-form__voice-actions">
              <TeacherVoiceNoteControls ref="instructionVoice" :disabled="saving" @state-change="instructionVoiceState = $event" />
              <button
                v-if="savedInstructionAudio?.available && !instructionVoiceState?.hasRecording && !instructionVoiceState?.active"
                type="button"
                class="btn btn-link btn-sm teacher-task-form__voice-remove"
                :disabled="saving"
                @click="clearSavedInstruction = true"
              >
                {{ t('teacher.remove_voice_note') }}
              </button>
              <button v-if="clearSavedInstruction" type="button" class="btn btn-link btn-sm teacher-task-form__voice-remove" :disabled="saving" @click="clearSavedInstruction = false">
                {{ t('teacher.cancel') }}
              </button>
            </div>
            <p class="text-body-secondary small mb-0">{{ t('teacher.assignment_voice_instruction_help') }}</p>
          </div>
        </component>
      </div>
    </form>
    <template #footer>
      <div class="teacher-task-form__footer">
        <span v-if="!canSubmit && submitHint" :id="`${formId}-submit-hint`" class="teacher-task-form__submit-hint" aria-live="polite">{{ submitHint }}</span>
        <div class="teacher-task-form__actions">
          <button type="button" class="btn btn-outline-secondary" :disabled="saving" @click="$refs.dialog.requestClose()">{{ t('teacher.cancel') }}</button>
          <button ref="submitButton" type="submit" class="btn btn-primary" :form="formId" :disabled="saving || !canSubmit" :aria-describedby="!canSubmit && submitHint ? `${formId}-submit-hint` : undefined" :title="!canSubmit && submitHint ? submitHint : undefined">{{ saving ? t('teacher.saving_pending') : (editing ? t('teacher.task_save') : t('teacher.assign_action')) }}</button>
        </div>
      </div>
    </template>
  </TeacherDialog>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import TeacherDialog from './TeacherDialog.vue'
import TeacherSurahSelect from './TeacherSurahSelect.vue'
import TeacherVoiceNoteControls from './TeacherVoiceNoteControls.vue'
import TeacherAudioFeedbackPlayer from './TeacherAudioFeedbackPlayer.vue'
import { assignmentRequirementLabel } from '../../scripts/teacher/formatters'
import { defaultExaminationSettings } from '../../scripts/teacher/assignmentExaminationSettings'
import { applyStudentLessonContext } from '../../scripts/teacher/lessonContext.js'
import {
  applyRecordingRequirement,
  applyTeacherTaskType,
  defaultAyahRange,
  teacherTaskTypesForForm,
  teacherTaskTypePlainLabel,
  TEACHER_TASK_TYPES,
} from '../../scripts/teacher/taskTypes'
import {
  createStudentRosterNameContext,
  filterStudentDirectory,
  normalizeStudentSearchQuery,
} from '../../scripts/teacher/studentDirectory'
import {
  REPEAT_NEVER,
  WEEKDAY_OPTIONS,
  previewOccurrences,
  recurrenceError,
  weekdayFromDueDate,
} from '../../scripts/teacher/assignmentRecurrence'
import { formatTeacherWhen } from '../../scripts/teacher/formatters'

let sheetUid = 0

export default {
  name: 'TeacherTaskSheet',
  components: {
    TeacherDialog,
    TeacherSurahSelect,
    TeacherVoiceNoteControls,
    TeacherAudioFeedbackPlayer,
  },
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    open: { type: Boolean, default: false },
    editing: { type: Boolean, default: false },
    form: { type: Object, required: true },
    saving: { type: Boolean, default: false },
    error: { type: String, default: '' },
    students: { type: Array, default: () => [] },
    surahs: { type: Array, default: () => [] },
    memorisationUrl: { type: String, default: '/memorisation' },
    entryFocus: { type: String, default: 'default' },
    suggestionNote: { type: String, default: '' },
    viewerTimezone: { type: String, default: '' },
  },
  emits: ['close', 'submit', 'update:form'],
  data() {
    sheetUid += 1
    const uid = sheetUid
    return {
      formId: `teacher-task-form-${uid}`,
      studentQuery: '',
      bulkQuery: '',
      studentOptionsOpen: false,
      highlightedStudent: 0,
      dueTouched: false,
      submitAttempted: false,
      initialForm: '',
      studentBlurTimer: null,
      instructionVoiceState: null,
      clearSavedInstruction: false,
    }
  },
  watch: {
    students() {
      if (this.form.student_id && !this.studentQuery) this.syncStudentQuery()
    },
    open(value) {
      window.clearTimeout(this.studentBlurTimer)
      if (!value) return
      this.dueTouched = false
      this.submitAttempted = false
      this.clearSavedInstruction = false
      this.instructionVoiceState = null
      this.initialForm = JSON.stringify(this.form)
      this.bulkQuery = ''
      this.syncStudentQuery()
      this.studentOptionsOpen = false
      this.$nextTick(() => {
        const submit = this.$refs.submitButton
        if (this.entryFocus === 'confirm' && submit && !submit.disabled) {
          submit.focus({ preventScroll: true })
          return
        }
        if (this.entryFocus === 'controls' || this.editing || this.bulkStudents.length) {
          this.$refs.categoryField?.focus({ preventScroll: true })
          return
        }
        this.$refs.studentField?.focus({ preventScroll: true })
      })
    },
  },
  beforeUnmount() { window.clearTimeout(this.studentBlurTimer) },
  computed: {
    isDirty() { return this.initialForm !== JSON.stringify(this.form) },
    rosterNames() {
      return createStudentRosterNameContext(this.students)
    },
    filteredStudents() {
      const query = normalizeStudentSearchQuery(this.studentQuery)
      if (!query) return (this.students || []).slice(0, 10)
      return filterStudentDirectory(this.students, this.studentQuery, { limit: 10 })
    },
    selectedStudentIds() {
      return (this.form.student_ids?.length ? this.form.student_ids : [this.form.student_id]).map(Number).filter(Boolean)
    },
    bulkOptions() {
      return this.bulkQuery.trim()
        ? filterStudentDirectory(this.students, this.bulkQuery, { limit: this.students.length })
        : this.students
    },
    bulkStudents() {
      const ids = Array.isArray(this.form.student_ids) ? this.form.student_ids : []
      if (ids.length < 2) return []
      return ids.map((id) => this.students.find((student) => String(student.id) === String(id)) || { id, name: String(id) })
    },
    selectedSurah() {
      return this.surahs.find((surah) => String(surah.number) === String(this.form.surah_number)) || null
    },
    selectedSurahAyahCount() {
      return Number(this.selectedSurah?.ayah_count || 0)
    },
    passagePreview() {
      if (!this.selectedSurah || !this.form.ayah_start || !this.form.ayah_end) return ''
      const name = this.selectedSurah.name || this.selectedSurah.english_name || ''
      return name ? `${name} ${this.form.ayah_start}–${this.form.ayah_end}` : ''
    },
    planPrefillNote() {
      if (this.editing || this.form.lesson_fields_edited || !this.form.plan_prefilled) return ''
      return this.t('teacher.task_plan_prefill_note')
    },
    teacherTaskTypePlainLabel() {
      return teacherTaskTypePlainLabel
    },
    taskTypes() {
      return teacherTaskTypesForForm(this.form.task_type)
    },
    selectedTaskType() {
      return TEACHER_TASK_TYPES.find((type) => type.id === this.form.task_type) || null
    },
    isExaminationTask() {
      return this.form.task_type === 'hifz_examination' || this.form.activity === 'examination'
    },
    showRecordingOption() {
      return this.form.task_type === 'hifz'
    },
    requirementLabel() {
      return assignmentRequirementLabel({ kind: this.form.kind }, this.t.bind(this))
    },
    minDueDate() {
      const today = new Date()
      return `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`
    },
    rangeError() {
      const start = Number(this.form.ayah_start)
      const end = Number(this.form.ayah_end)
      if (!Number.isInteger(start) || start < 1) return this.t('teacher.ayah_range_from_error')
      if (!Number.isInteger(end) || end < 1) return this.t('teacher.ayah_range_to_error')
      if (start > end) return this.t('teacher.ayah_range_order_error')
      if (!this.selectedSurahAyahCount) return ''
      if (start > this.selectedSurahAyahCount || end > this.selectedSurahAyahCount) {
        return this.t('teacher.ayah_range_max_error', { n: this.selectedSurahAyahCount })
      }
      return ''
    },
    showDueError() {
      return (this.dueTouched || this.submitAttempted) && Boolean(this.dueError)
    },
    dueError() {
      if (!this.form.due_at) {
        return this.editing ? this.t('teacher.due_date_required_edit') : this.t('teacher.due_date_required')
      }
      if (!this.editing && this.repeatIssue === 'due_weekday') return this.t('teacher.repeat_due_weekday')
      return ''
    },
    weekdayOptions() {
      return WEEKDAY_OPTIONS
    },
    selectedWeekdays() {
      return Array.isArray(this.form.repeat_weekdays) ? this.form.repeat_weekdays.map(Number) : []
    },
    repeatIssue() {
      if (this.editing) return ''
      return recurrenceError(this.form)
    },
    repeatError() {
      if (this.repeatIssue === 'weekdays') return this.t('teacher.repeat_weekdays_required')
      if (this.repeatIssue === 'end' || this.repeatIssue === 'end_before') return this.t('teacher.repeat_end_invalid')
      if (this.repeatIssue === 'due_weekday') return this.t('teacher.repeat_due_weekday')
      return ''
    },
    showRepeatError() {
      return this.submitAttempted && Boolean(this.repeatError)
    },
    repeatPreview() {
      const dates = previewOccurrences(this.form, 2)
      if (!dates.length) return ''
      const first = formatTeacherWhen(dates[0], this.$i18n?.locale, this.viewerTimezone)
      if (dates.length === 1) return this.t('teacher.repeat_preview_one', { date: first })
      const second = formatTeacherWhen(dates[1], this.$i18n?.locale, this.viewerTimezone)
      return this.t('teacher.repeat_preview_two', { first, second })
    },
    targetError() {
      const target = Number(this.form.repetition_target)
      if (!Number.isInteger(target) || target < 1 || target > 50) return this.t('teacher.task_target_error')
      return ''
    },
    showTargetError() {
      return this.submitAttempted && Boolean(this.targetError)
    },
    savedInstructionAudio() {
      return this.form?.voice_instructions?.instruction || this.form?.voice_instructions?.instruction_audio || null
    },
    voiceRecordingActive() {
      return Boolean(this.instructionVoiceState?.active)
    },
    submitHint() {
      if (this.voiceRecordingActive) return this.t('teacher.finish_voice_note_before_save')
      if (!this.form.student_id && !this.bulkStudents.length) return this.t('teacher.task_submit_choose_student')
      if (!this.form.task_type) return this.t('teacher.task_submit_choose_type')
      if (!this.form.surah_number || !this.form.ayah_start || !this.form.ayah_end || this.rangeError) return this.t('teacher.task_submit_choose_passage')
      if (!this.isExaminationTask && this.targetError) return this.t('teacher.task_submit_choose_target')
      if (this.dueError) return ''
      if (this.repeatError) return this.repeatError
      return this.t('teacher.complete_required_fields')
    },
    canSubmit() {
      const target = Number(this.form.repetition_target)
      const targetOk = this.isExaminationTask
        || (Number.isInteger(target) && target >= 1 && target <= 50)
      return Boolean(
        (this.form.student_id || this.bulkStudents.length)
        && this.form.task_type
        && this.form.hifz_category
        && this.form.surah_number
        && this.form.ayah_start
        && this.form.ayah_end
        && this.form.due_at
        && !this.rangeError
        && !this.dueError
        && !this.repeatIssue
        && targetOk
        && !this.voiceRecordingActive,
      )
    },
  },
  methods: {
    rosterDisplayName(student) {
      return this.rosterNames.displayName(student)
    },
    keepRecordingVisible(event) {
      if (this.mobileShell && this.instructionVoiceState?.active && !event.target.open) event.target.open = true
    },
    toggleBulkStudent(student, checked) {
      const ids = this.selectedStudentIds.filter((id) => id !== Number(student.id))
      if (checked) ids.push(Number(student.id))
      const unique = [...new Set(ids)]
      this.$emit('update:form', {
        ...this.form,
        student_ids: unique.length > 1 ? unique : [],
        student_id: unique[0] ? String(unique[0]) : '',
        lesson_fields_edited: unique.length > 1 ? true : this.form.lesson_fields_edited,
      })
      if (unique.length <= 1) {
        this.studentQuery = this.students.find((row) => Number(row.id) === unique[0])?.name || ''
      }
    },
    openStudentOptions() {
      window.clearTimeout(this.studentBlurTimer)
      if (!this.editing) this.studentOptionsOpen = true
    },
    syncStudentQuery() {
      const match = this.students.find((student) => String(student.id) === String(this.form.student_id))
      this.studentQuery = String(match?.name ?? match?.email ?? '')
    },
    onStudentInput() {
      window.clearTimeout(this.studentBlurTimer)
      this.studentOptionsOpen = true
      this.highlightedStudent = 0
      this.$emit('update:form', { ...this.form, student_id: '', student_ids: [] })
    },
    moveStudent(step) {
      this.studentOptionsOpen = true
      const count = this.filteredStudents.length
      if (count) this.highlightedStudent = (this.highlightedStudent + step + count) % count
    },
    chooseHighlightedStudent() {
      const student = this.filteredStudents[this.highlightedStudent]
      if (student) this.chooseStudent(student)
    },
    chooseStudent(student) {
      this.studentQuery = String(student?.name ?? student?.email ?? '')
      this.$emit('update:form', { ...applyStudentLessonContext(this.form, student), student_ids: [] })
      this.studentOptionsOpen = false
    },
    closeStudentOptions() {
      this.studentBlurTimer = window.setTimeout(() => {
        if (document.activeElement !== this.$refs.studentField) this.studentOptionsOpen = false
      }, 100)
    },
    onStudentEscape(event) { if (this.studentOptionsOpen) { event.stopPropagation(); this.studentOptionsOpen = false } },
    onDueInput(value) {
      this.dueTouched = true
      const next = { ...this.form, due_at: value }
      if ((this.form.repeat || REPEAT_NEVER) === 'weekly' && !(this.form.repeat_weekdays || []).length) {
        next.repeat_weekdays = weekdayFromDueDate(value)
      }
      this.$emit('update:form', next)
    },
    onRepeatChange(value) {
      const repeat = value || REPEAT_NEVER
      this.$emit('update:form', {
        ...this.form,
        repeat,
        repeat_weekdays: repeat === 'weekly' ? weekdayFromDueDate(this.form.due_at) : [],
        repeat_ends_on: repeat === REPEAT_NEVER ? '' : (this.form.repeat_ends_on || ''),
      })
    },
    toggleWeekday(day) {
      const current = this.selectedWeekdays
      const next = current.includes(day) ? current.filter((value) => value !== day) : [...current, day]
      this.patch('repeat_weekdays', next.sort((a, b) => a - b))
    },
    patch(key, value) {
      const lessonField = ['hifz_category', 'surah_number', 'ayah_start', 'ayah_end', 'task_type', 'activity', 'kind'].includes(key)
      this.$emit('update:form', { ...this.form, [key]: value, ...(lessonField ? { lesson_fields_edited: true } : {}) })
    },
    onTaskTypeChange(taskTypeId) {
      let next = { ...applyTeacherTaskType(this.form, taskTypeId), lesson_fields_edited: true }
      if (taskTypeId === 'hifz_examination') {
        const session = next.session_settings && typeof next.session_settings === 'object' ? next.session_settings : {}
        next = {
          ...next,
          repetition_target: 1,
          session_settings: {
            ...session,
            examination: { ...defaultExaminationSettings(), ...(session.examination || {}) },
          },
        }
      }
      this.$emit('update:form', next)
    },
    onRecordingChange(required) {
      this.$emit('update:form', { ...applyRecordingRequirement(this.form, required), lesson_fields_edited: true })
    },
    onSurahChange(surahNumber) {
      const previousSurah = String(this.form.surah_number)
      const preserveRange = this.editing && previousSurah === String(surahNumber)
      const range = preserveRange
        ? { ayah_start: Number(this.form.ayah_start) || 1, ayah_end: Number(this.form.ayah_end) || 1 }
        : defaultAyahRange(this.surahs, surahNumber)
      this.$emit('update:form', {
        ...this.form,
        surah_number: String(surahNumber),
        ayah_start: range.ayah_start,
        ayah_end: range.ayah_end,
        lesson_fields_edited: true,
      })
    },
    submit() {
      this.submitAttempted = true
      if (this.saving) return
      if (!this.canSubmit) {
        this.$nextTick(() => this.focusFirstInvalid())
        return
      }
      this.$emit('submit', {
        instruction: this.$refs.instructionVoice?.recordingPayload?.() || null,
        clearInstruction: this.clearSavedInstruction,
      })
    },
    focusFirstInvalid() {
      const order = [
        [!this.form.student_id && !this.bulkStudents.length, this.$refs.studentField],
        [!this.form.task_type, this.$refs.categoryField],
        [Boolean(this.rangeError), document.getElementById(`${this.formId}-from`)],
        [this.showTargetError, document.getElementById(`${this.formId}-reps`)],
        [Boolean(this.dueError), document.getElementById(`${this.formId}-due`)],
      ]
      const match = order.find(([invalid, el]) => invalid && el && typeof el.focus === 'function')
      match?.[1]?.focus({ preventScroll: false })
    },
  },
}
</script>
