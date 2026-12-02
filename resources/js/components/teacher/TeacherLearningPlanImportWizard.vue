<template>
  <TeacherTabularImportWizard
    kind="plan"
    :open="open"
    :preview-fn="previewTeacherLearningPlanImport"
    :commit-fn="commitTeacherLearningPlanImport"
    :replace-drafts="replaceDrafts"
    :save-additional="saveAdditional"
    @close="$emit('close')"
    @finished="$emit('finished', $event)"
    @view-records="$emit('view-records')"
  >
    <template #review-options>
      <label class="form-check mb-0">
        <input v-model="showStudents" class="form-check-input" type="checkbox">
        <span class="form-check-label">{{ t('teacher.plan_import_assign') }}</span>
      </label>
      <p class="teacher-meta mb-0">{{ t('teacher.plan_import_assign_help') }}</p>
      <label class="form-check mb-0">
        <input v-model="replaceDrafts" class="form-check-input" type="checkbox" :disabled="saveAdditional">
        <span class="form-check-label">{{ t('teacher.plan_import_overwrite') }}</span>
      </label>
      <label class="form-check mb-0">
        <input v-model="saveAdditional" class="form-check-input" type="checkbox" :disabled="replaceDrafts">
        <span class="form-check-label">{{ t('teacher.plan_import_duplicate') }}</span>
      </label>
    </template>
  </TeacherTabularImportWizard>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { learningApi } from '../../scripts/api/learning'
import TeacherTabularImportWizard from './TeacherTabularImportWizard.vue'

export default {
  name: 'TeacherLearningPlanImportWizard',
  components: { TeacherTabularImportWizard },
  mixins: [i18nMixin],
  props: {
    open: { type: Boolean, default: false },
  },
  emits: ['close', 'finished', 'view-records'],
  data() {
    return {
      showStudents: true,
      replaceDrafts: false,
      saveAdditional: false,
    }
  },
  watch: {
    open(value) {
      if (!value) return
      this.showStudents = true
      this.replaceDrafts = false
      this.saveAdditional = false
    },
  },
  methods: {
    previewTeacherLearningPlanImport(payload) {
      return learningApi.previewTeacherLearningPlanImport(payload)
    },
    commitTeacherLearningPlanImport(rows) {
      const next = (Array.isArray(rows) ? rows : []).map((row) => ({
        ...row,
        confirm_overwrite: this.replaceDrafts,
        allow_duplicate: this.saveAdditional,
        fields: {
          ...(row.fields || {}),
          confirm_overwrite: this.replaceDrafts,
          allow_duplicate: this.saveAdditional,
        },
      }))
      return learningApi.commitTeacherLearningPlanImport(next, this.showStudents)
    },
  },
}
</script>
