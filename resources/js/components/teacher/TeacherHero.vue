<template>
  <header class="dash-reveal teacher-hero" data-tour="teacher-overview" :class="mobileShell ? 'teacher-hero--mobile' : 'teacher-hero--desktop'">
    <div class="teacher-hero__row">
      <div class="teacher-hero__identity">
        <span v-if="!teacherBeta" class="teacher-hero__mark" aria-hidden="true"><i class="bi bi-mortarboard"></i></span>
        <div class="teacher-hero__copy">
          <h1 class="teacher-hero__title">{{ t('teacher.greeting', { name: firstName }) }}<BetaTeacherTip section="overview" /></h1>
          <p v-if="organisationName" class="teacher-meta">
            <i class="bi bi-building" aria-hidden="true"></i>
            {{ organisationName }}
          </p>
        </div>
      </div>
      <div class="teacher-hero__actions">
        <button
          type="button"
          class="btn btn-primary"
          data-sandbox-tour="teacher-new-assignment"
          :aria-label="t('teacher.assign_task')"
          :title="t('teacher.assign_task')"
          @click="$emit('create-assignment')"
        >
          <i class="bi bi-plus-lg" aria-hidden="true"></i>
          <span v-if="!mobileShell">{{ t('teacher.assign_task') }}</span>
        </button>
      </div>
    </div>
    <ConnectPrompt
      v-if="!mobileShell && !organisationName && !teacherBeta"
      storage-key="mutqin_connect_prompt_teacher"
      :title="t('ui.connections_connect_title')"
      :body="t('ui.connections_prompt_teacher')"
      :status="t('ui.connections_status_none')"
    />
  </header>
</template>

<script>
import BetaTeacherTip from './BetaTeacherTip.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import ConnectPrompt from '../ConnectPrompt.vue'

export default {
  name: 'TeacherHero',
  components: { BetaTeacherTip, ConnectPrompt },
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    teacherBeta: { type: Boolean, default: false },
    firstName: { type: String, required: true },
    organisationName: { type: String, default: '' },
    studentCount: { type: Number, default: 0 },
    supportCount: { type: Number, default: 0 },
    aiUsage: { type: Object, default: null },
  },
  emits: ['open-students', 'open-attention', 'create-assignment', 'open-attendance'],
}
</script>

<style scoped>
.teacher-hero {
  box-sizing: border-box;
  padding: 18px !important;
}
</style>
