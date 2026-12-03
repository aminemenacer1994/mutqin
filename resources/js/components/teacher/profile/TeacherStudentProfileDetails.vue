<template>
  <div class="teacher-profile-details teacher-stack">
    <section class="teacher-profile-sheet" :aria-label="t('teacher.profile_details_personal')">
      <header class="teacher-profile-sheet__head">
        <div class="teacher-profile-sheet__copy">
          <strong>{{ t('teacher.profile_details_personal') }}</strong>
        </div>
      </header>
      <dl class="teacher-profile-details__facts">
        <div>
          <dt>{{ t('teacher.student') }}</dt>
          <dd>{{ student.name }}</dd>
        </div>
        <div v-if="student.email">
          <dt>{{ t('teacher.profile_details_email') }}</dt>
          <dd>{{ student.email }}</dd>
        </div>
        <div v-if="classLabel">
          <dt>{{ t('teacher.profile_details_class_label') }}</dt>
          <dd>{{ classLabel }}</dd>
        </div>
        <div v-if="categories.length">
          <dt>{{ t('teacher.profile_details_category') }}</dt>
          <dd>{{ categories.join(' · ') }}</dd>
        </div>
        <div v-if="planLine">
          <dt>{{ t('teacher.profile_details_plan') }}</dt>
          <dd>{{ planLine }}</dd>
        </div>
      </dl>
    </section>

    <TeacherStudentSuggestionPreferences v-if="student.id" :student-id="Number(student.id)" />

    <TeacherStudentProfileGuardians v-if="student.id && !teacherBeta" :student-id="Number(student.id)" />

    <TeacherStudentProfileNotes :profile="profile" :format-when="formatWhen" />
  </div>
</template>

<script>
import { i18nMixin } from '../../../mixins/i18nMixin'
import TeacherStudentProfileGuardians from './TeacherStudentProfileGuardians.vue'
import TeacherStudentProfileNotes from './TeacherStudentProfileNotes.vue'
import TeacherStudentSuggestionPreferences from './TeacherStudentSuggestionPreferences.vue'

export default {
  name: 'TeacherStudentProfileDetails',
  components: { TeacherStudentProfileGuardians, TeacherStudentProfileNotes, TeacherStudentSuggestionPreferences },
  mixins: [i18nMixin],
  props: {
    profile: { type: Object, required: true },
    formatWhen: { type: Function, required: true },
    teacherBeta: { type: Boolean, default: false },
  },
  computed: {
    student() {
      return this.profile?.student || {}
    },
    classLabel() {
      return (this.student.groups || []).map((group) => group.name).filter(Boolean).join(', ')
    },
    categories() {
      const lesson = this.profile?.meta?.hifz?.lessons?.next || this.profile?.meta?.hifz?.next || null
      const values = [lesson?.hifz_category, lesson?.activity].filter(Boolean)
      return [...new Set(values)].map((value) => this.categoryLabel(value)).filter(Boolean)
    },
    planLine() {
      const plan = this.profile?.meta?.learning_plan
      if (!plan) return ''
      const key = `teacher.plan_status_${plan.status}`
      const status = this.t(key)
      const label = status && status !== key ? status : plan.status
      return plan.title ? `${plan.title} · ${label}` : label
    },
  },
  methods: {
    categoryLabel(value) {
      const hifz = this.t(`teacher.hifz_${value}`)
      if (hifz && hifz !== `teacher.hifz_${value}`) return hifz
      const activity = this.t(`teacher.activity_${value}`)
      if (activity && activity !== `teacher.activity_${value}`) return activity
      return ''
    },
  },
}
</script>
