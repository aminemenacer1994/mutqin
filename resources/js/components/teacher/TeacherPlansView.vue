<template>
  <section class="teacher-stack teacher-plan-hub" data-feature="learning-plans" data-tour="teacher-plans">
    <header class="teacher-page-header teacher-page-header--actions">
      <div>
        <p class="teacher-kicker">{{ t('teacher.workspace_label') }}</p>
        <h1 class="teacher-page-header__title">{{ t('teacher.nav_plans') }}<BetaTeacherTip section="plans" /></h1>
      </div>
      <div class="teacher-page-header__aside d-flex flex-wrap align-items-center gap-2">
        <button type="button" class="btn btn-primary btn-sm" data-tour="teacher-create-plan" :disabled="loading || !students.length" @click="startPlan">
          <i class="bi bi-plus-lg" aria-hidden="true"></i>
          {{ t('teacher.plan_create') }}
        </button>
      </div>
    </header>

    <div class="teacher-toolbar teacher-toolbar--filters teacher-toolbar--notion teacher-plan-toolbar d-flex align-items-center gap-2" role="group" :aria-label="t('teacher.filters')" tabindex="0">
      <label class="input-group teacher-search teacher-search--compact flex-grow-1">
        <span class="visually-hidden">{{ t('teacher.plan_search') }}</span>
        <span class="input-group-text"><i class="bi bi-search" aria-hidden="true"></i></span>
        <input
          v-model="query"
          class="form-control"
          type="search"
          :placeholder="t('teacher.plan_search_placeholder')"
          autocomplete="off"
        >
      </label>
      <div class="teacher-plan-toolbar__filters">
      <div class="teacher-student-toolbar__fields d-flex gap-2">
        <label class="teacher-field teacher-field--inline teacher-student-toolbar__field">
          <span class="visually-hidden">{{ t('teacher.student') }}</span>
          <select ref="picker" v-model="studentId" class="form-select form-select-sm">
            <option value="">{{ t('teacher.all_students') }}</option>
            <option v-for="student in students" :key="student.id" :value="String(student.id)">{{ student.name }}</option>
          </select>
        </label>
        <label class="teacher-field teacher-field--inline teacher-student-toolbar__field">
          <span class="visually-hidden">{{ t('teacher.plan_sort') }}</span>
          <select v-model="sort" class="form-select form-select-sm">
            <option value="recent">{{ t('teacher.plan_sort_recent') }}</option>
            <option value="due">{{ t('teacher.plan_sort_due') }}</option>
            <option value="progress">{{ t('teacher.plan_sort_progress') }}</option>
          </select>
        </label>
      </div>
      <div class="teacher-task-filter-shell">
        <div class="btn-group btn-group-sm teacher-task-filters" role="group" :aria-label="t('teacher.col_status')">
          <button
            v-for="filter in statusFilters"
            :key="filter.id"
            type="button"
            class="btn btn-outline-secondary btn-sm"
            :class="{ 'is-active': status === filter.id }"
            :aria-pressed="status === filter.id ? 'true' : 'false'"
            @click="status = filter.id"
          >
            {{ filter.label }}
          </button>
        </div>
      </div>
      </div>
    </div>

    <TeacherFeedback :message="error" retry :busy="loading" @retry="load" />
    <p v-if="loading && !loaded" class="teacher-loading-inline" role="status">{{ t('teacher.loading') }}</p>

    <TeacherStudentProfilePlan
      v-else
      ref="workspace"
      embedded
      :student-id="studentId"
      :student-name="studentName(studentId)"
      :students="students"
      :status-filter="status"
      :query="query"
      :sort="sort"
      :focus-plan-id="focusPlanId"
      @leave="clearStudent"
      @created="onCreated"
      @open-task="openLinkedTask"
    />
  </section>
</template>
<script>
import { teacherErrorMessage } from '../../scripts/teacher/errors'
import TeacherFeedback from './TeacherFeedback.vue'
import BetaTeacherTip from './BetaTeacherTip.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { teacherViewportMixin } from '../../mixins/teacherViewportMixin'
import { learningApi } from '../../scripts/api/learning'
import TeacherStudentProfilePlan from './profile/TeacherStudentProfilePlan.vue'
export default {
  name: 'TeacherPlansView',
  components: { TeacherFeedback, BetaTeacherTip, TeacherStudentProfilePlan },
  mixins: [i18nMixin, teacherViewportMixin],
  props: {
    initialStudentId: { type: [String, Number], default: '' },
  },
  inject: {
    openTeacherStudent: { default: null },
    teacherWorkspaceState: { default: null },
  },
  data() {
    const saved = this.teacherWorkspaceState?.read('plan-hub') || {}
    return {
      loading: true,
      loaded: false,
      students: [],
      studentId: this.initialStudentId ? String(this.initialStudentId) : '',
      status: 'all',
      query: '',
      sort: 'recent',
      focusPlanId: null,
      error: '',
      loadedAt: 0,
      ...saved,
      ...(this.initialStudentId ? { studentId: String(this.initialStudentId) } : {}),
    }
  },
  computed: {
    statusFilters() {
      return [
        { id: 'all', label: this.t('teacher.plan_filter_all') },
        { id: 'active', label: this.t('teacher.plan_status_active') },
        { id: 'draft', label: this.t('teacher.plan_filter_drafts') },
        { id: 'paused', label: this.t('teacher.plan_status_paused') },
        { id: 'completed', label: this.t('teacher.plan_status_completed') },
      ]
    },
  },
  watch: {
    initialStudentId(value) {
      this.studentId = value ? String(value) : ''
      this.focusPlanId = null
    },
  },
  mounted() {
    if (!this.loaded || Date.now() - this.loadedAt >= 60000) this.load()
  },
  beforeUnmount() {
    if (this.loaded) this.teacherWorkspaceState?.write('plan-hub', {
      students: this.students, studentId: this.studentId, status: this.status,
      query: this.query, sort: this.sort, loaded: true, loading: false, loadedAt: this.loadedAt,
    })
  },
  methods: {
    async load() {
      if (this._loadPending) return
      this._loadPending = true
      this.loading = true
      this.error = ''
      try {
        const data = await learningApi.getTeacherStudents({ per_page: 50 })
        this.students = data?.data || []
        const last = Number(data?.meta?.last_page || data?.last_page || 1)
        for (let page = 2; page <= last; page += 1) {
          const next = await learningApi.getTeacherStudents({ per_page: 50, page })
          this.students.push(...(next?.data || []))
        }
        this.loaded = true
        this.loadedAt = Date.now()
      } catch (error) {
        this.error = teacherErrorMessage(error, this.t.bind(this))
      } finally {
        this._loadPending = false
        this.loading = false
      }
    },
    startPlan() {
      this.$refs.workspace?.openComposer()
    },
    clearStudent() {
      this.studentId = ''
      this.focusPlanId = null
    },
    onCreated(plan) {
      const id = plan?.student?.id || plan?.student_id
      if (id) this.studentId = String(id)
      if (plan?.id) this.focusPlanId = plan.id
    },
    studentName(id) { return this.students.find((student) => String(student.id) === String(id))?.name || '' },
    openLinkedTask(payload) {
      const studentId = payload?.studentId
      if (!studentId || typeof this.openTeacherStudent !== 'function') return
      this.openTeacherStudent(studentId, 'tasks', { taskId: payload.assignmentId || null })
    },
  },
}
</script>
