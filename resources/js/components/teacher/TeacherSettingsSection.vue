<template>
  <section class="teacher-stack teacher-account-page teacher-profile">
    <header class="teacher-page-header">
      <div>
        <p class="teacher-kicker">{{ t('teacher.workspace_label') }}</p>
        <h1 class="teacher-page-header__title">{{ t('teacher.nav_settings') }}</h1>
        <p class="teacher-page-header__hint">{{ t('teacher.account_hint') }}</p>
      </div>
    </header>

    <div
      :id="tabsId"
      ref="tabStrip"
      class="nav nav-tabs teacher-tabs teacher-tabs--scroll"
      role="tablist"
      :aria-label="t('teacher.nav_settings')"
      aria-orientation="horizontal"
    >
      <button
        v-for="tab in accountTabs"
        :key="tab.id"
        type="button"
        role="tab"
        :id="tabId(tab.id)"
        class="nav-link teacher-tabs__tab"
        :class="{ 'is-active': selectedSection === tab.id, active: selectedSection === tab.id }"
        :aria-selected="selectedSection === tab.id ? 'true' : 'false'"
        :aria-controls="panelId"
        :tabindex="selectedSection === tab.id ? 0 : -1"
        @keydown="onTabKeydown($event, tab.id)"
        @click="selectSection(tab.id)"
      >
        <i :class="tab.icon" aria-hidden="true"></i>
        <span>{{ t(tab.label) }}</span>
      </button>
    </div>

    <div
      :id="panelId"
      class="card teacher-tab-panel"
      :class="`is-${selectedSection}`"
      role="tabpanel"
      :aria-labelledby="tabId(selectedSection)"
      tabindex="0"
    >
      <section
        v-if="selectedSection === 'profile'"
        class="card teacher-account teacher-account__profile"
        :aria-labelledby="profileHeadingId"
      >
        <div class="teacher-account__section-head">
          <span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-person"></i></span>
          <div><h2 :id="profileHeadingId">{{ t('teacher.account_profile_title') }}</h2><p>{{ t('teacher.account_profile_hint') }}</p></div>
        </div>
        <div class="teacher-account__identity">
          <ProfileAvatar
            class="teacher-profile-hero__avatar"
            :name="teacher?.name || teacherName"
            :email="teacher?.email"
            :avatar-url="teacher?.avatar_url"
            :initials="teacher?.avatar_initials"
            size="lg"
          />
          <div>
            <p class="teacher-account__role">{{ t('teacher.account_role') }}</p>
            <h3>{{ teacher?.name || teacherName }}</h3>
            <p v-if="teacher?.email" class="teacher-account__email">{{ teacher.email }}</p>
            <p v-if="teacher?.organisation?.name" class="teacher-account__org"><i class="bi bi-building" aria-hidden="true"></i>{{ teacher.organisation.name }}</p>
          </div>
        </div>
        <a class="btn btn-outline-secondary btn-sm teacher-account__action" :href="profileUrl">{{ t('teacher.manage') }}<i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
      </section>

      <section
        v-else-if="selectedSection === 'classes'"
        class="card teacher-account teacher-account__classes-panel"
        :aria-labelledby="classesHeadingId"
      >
        <div class="teacher-account__section-head">
          <span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-people"></i></span>
          <div><h2 :id="classesHeadingId">{{ t('teacher.account_classes') }}</h2><p>{{ t('teacher.authorised_count', { n: classStudentCount }) }}</p></div>
        </div>
        <form class="teacher-account__create-class" @submit.prevent="createClass">
          <label class="visually-hidden" :for="classNameId">{{ t('teacher.group_name') }}</label>
          <input :id="classNameId" v-model="newClassName" type="text" maxlength="120" :placeholder="t('teacher.group_name')" :disabled="creatingClass">
          <button type="submit" class="btn btn-outline-secondary btn-sm" :disabled="creatingClass || !newClassName.trim()"><i class="bi" :class="creatingClass ? 'bi-arrow-repeat' : 'bi-plus-lg'" aria-hidden="true"></i>{{ creatingClass ? t('teacher.saving') : t('teacher.create_group') }}</button>
        </form>
        <p v-if="classError" class="teacher-account__error" role="alert">{{ classError }}</p>
        <ul v-if="classes.length" class="teacher-account__classes">
          <li v-for="group in classes" :key="group.id">
            <span class="teacher-account__link-icon" aria-hidden="true"><i class="bi bi-people"></i></span>
            <span class="teacher-account__link-text"><span class="teacher-account__link-title">{{ group.name }}</span><span class="teacher-account__link-desc">{{ t('teacher.account_class_students', { n: group.authorised_students || 0 }) }}</span></span>
            <button type="button" class="btn btn-link btn-sm teacher-account__class-manage" @click="openClass(group)">{{ t('teacher.manage') }}</button>
          </li>
        </ul>
        <p v-else class="teacher-account__empty">{{ t('teacher.groups_empty') }}</p>
      </section>

      <section
        v-else-if="selectedSection === 'export'"
        class="card teacher-account teacher-account__reports"
        :aria-labelledby="reportsHeadingId"
      >
        <div class="teacher-account__section-head"><span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-file-earmark-arrow-down"></i></span><div><h2 :id="reportsHeadingId">{{ t('teacher.account_export') }}</h2><p>{{ t('teacher.account_export_help') }}</p></div></div>
        <button type="button" class="btn btn-outline-secondary btn-sm teacher-account__action" @click="$emit('export')">{{ t('teacher.account_export_action') }}<i class="bi bi-download" aria-hidden="true"></i></button>
      </section>

      <section
        v-else-if="selectedSection === 'practice'"
        class="card teacher-account teacher-account__practice"
        :aria-labelledby="practiceHeadingId"
      >
        <div class="teacher-account__section-head"><span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-book"></i></span><div><h2 :id="practiceHeadingId">{{ t('teacher.my_practice') }}</h2><p>{{ t('teacher.account_practice_hint') }}</p></div></div>
        <a class="btn btn-outline-secondary btn-sm teacher-account__action" :href="practiceUrl">{{ t('teacher.my_practice') }}<i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
      </section>

      <section
        v-else-if="selectedSection === 'connections'"
        class="card teacher-account teacher-account__connections"
        :aria-labelledby="connectionsHeadingId"
      >
        <div class="teacher-account__section-head">
          <span class="teacher-account__section-icon" aria-hidden="true"><i class="bi bi-diagram-3"></i></span>
          <div>
            <h2 :id="connectionsHeadingId">{{ t('ui.connections_my_title') }}</h2>
            <p>{{ t('ui.connections_connect_lede') }}</p>
          </div>
        </div>
        <p class="teacher-meta mb-2">
          {{ teacher?.organisation?.name ? t('ui.connections_status_connected') : t('ui.connections_status_none') }}
        </p>
        <p v-if="teacher?.organisation?.name" class="teacher-account__org mb-2">
          <i class="bi bi-building" aria-hidden="true"></i>{{ teacher.organisation.name }}
        </p>
        <ul v-if="organisationMemberships.length" class="teacher-account__classes mb-2">
          <li v-for="membership in organisationMemberships" :key="membership.id">
            <span class="teacher-account__link-text">
              <span class="teacher-account__link-title">{{ membership.organisation?.name }}</span>
              <span class="teacher-account__link-desc">{{ membership.status }}{{ membership.active ? ' · active' : '' }}</span>
            </span>
            <button
              v-if="membership.status === 'approved' && !membership.active && membership.organisation?.id"
              type="button"
              class="btn btn-link btn-sm"
              :disabled="orgBusy"
              @click="switchOrganisation(membership.organisation.id)"
            >{{ t('ui.connections_org_switch') }}</button>
          </li>
        </ul>
        <ul v-if="pendingOrgMemberships.length" class="teacher-account__member-list mb-2">
          <li v-for="request in pendingOrgMemberships" :key="request.id">
            <strong>{{ request.user?.name }}</strong>
            <span class="teacher-account__member-actions">
              <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="orgBusy" @click="reviewOrgMembership(request.id, 'reject')">{{ t('teacher.reject') }}</button>
              <button type="button" class="btn btn-primary btn-sm" :disabled="orgBusy" @click="reviewOrgMembership(request.id, 'approve')">{{ t('teacher.approve') }}</button>
            </span>
          </li>
        </ul>
        <a class="btn btn-outline-secondary btn-sm teacher-account__action" href="/onboarding/connections">{{ t('ui.connections_connect_action') }}</a>
      </section>

      <section
        v-else-if="selectedSection === 'widgets'"
        class="card teacher-account teacher-account__widgets"
      >
        <WidgetsShortcutsSettings role="teacher" />
      </section>

      <section
        v-else-if="selectedSection === 'photo'"
        class="card teacher-account teacher-account__photo"
      >
        <ProfileAvatarSettings :display-name="teacher?.name || teacherName" />
      </section>

      <TeacherInstitutionAdminPanel
        v-else-if="selectedSection === 'institution' && teacher?.organisation?.id"
        :current-user-id="teacher?.id"
      />
    </div>

    <TeacherDialog :open="Boolean(activeClass)" size="md" :title="activeClass?.name || t('teacher.account_classes')" :close-label="t('teacher.close')" :busy="classLoading || membershipActionId !== null" @close="closeClass">
      <p v-if="classLoading" class="teacher-loading-inline" role="status">{{ t('teacher.loading') }}</p>
      <p v-else-if="classError" class="teacher-account__error" role="alert">{{ classError }}</p>
      <template v-else-if="activeClass">
        <section v-if="activeClass.monitoring" class="teacher-account__class-detail" :aria-label="t('teacher.monitor_class')">
          <div class="teacher-account__class-detail-head">
            <h3>{{ t('teacher.monitor_class') }}</h3>
            <span class="dash-range-toggle" role="group" :aria-label="t('teacher.monitor_period')">
              <button type="button" class="dash-btn dash-btn--ghost dash-btn--sm" :class="{ 'is-active': classPeriod === 'week' }" @click="setClassPeriod('week')">{{ t('teacher.monitor_week') }}</button>
              <button type="button" class="dash-btn dash-btn--ghost dash-btn--sm" :class="{ 'is-active': classPeriod === 'month' }" @click="setClassPeriod('month')">{{ t('teacher.monitor_month') }}</button>
            </span>
          </div>
          <p class="teacher-meta">{{ classMonitorSummary }}</p>
          <ul v-if="monitoredStudents.length" class="teacher-account__member-list">
            <li v-for="student in monitoredStudents" :key="`monitor-${student.user_id}`">
              <span><strong>{{ student.name }}</strong><small>{{ studentMonitorLine(student) }}</small></span>
            </li>
          </ul>
        </section>
        <section class="teacher-account__class-detail" :aria-label="t('teacher.students_heading')">
          <div class="teacher-account__class-detail-head"><h3>{{ t('teacher.students_heading') }}</h3><span>{{ t('teacher.authorised_count', { n: activeClass.authorised_students || 0 }) }}</span></div>
          <ul v-if="activeClass.students?.length" class="teacher-account__member-list"><li v-for="student in activeClass.students" :key="student.id"><span><strong>{{ student.name }}</strong><small>{{ student.sharing ? t('teacher.sharing_yes') : t('teacher.sharing_no') }}</small></span><button type="button" class="btn btn-link btn-sm text-danger" :disabled="membershipActionId !== null" @click="reviewMembership(student, 'remove')">{{ t('teacher.remove') }}</button></li></ul>
          <p v-else class="teacher-account__empty">{{ t('teacher.groups_empty') }}</p>
        </section>
        <section class="teacher-account__class-detail" :aria-label="t('teacher.requests')">
          <div class="teacher-account__class-detail-head"><h3>{{ t('teacher.requests') }}</h3><span>{{ t('teacher.pending_count', { n: activeClass.pending_requests || 0 }) }}</span></div>
          <ul v-if="activeClass.requests?.length" class="teacher-account__member-list"><li v-for="request in activeClass.requests" :key="request.id"><strong>{{ request.name }}</strong><span class="teacher-account__member-actions"><button type="button" class="btn btn-outline-secondary btn-sm" :disabled="membershipActionId !== null" @click="reviewMembership(request, 'reject')">{{ t('teacher.reject') }}</button><button type="button" class="btn btn-primary btn-sm" :disabled="membershipActionId !== null" @click="reviewMembership(request, 'approve')">{{ t('teacher.approve') }}</button></span></li></ul>
          <p v-else class="teacher-account__empty">{{ t('teacher.requests_empty') }}</p>
        </section>
        <section class="teacher-account__class-detail" :aria-label="t('ui.connections_invite_title')">
          <div class="teacher-account__class-detail-head"><h3>{{ t('ui.connections_invite_title') }}</h3></div>
          <button type="button" class="btn btn-primary btn-sm" :disabled="inviteBusy" @click="createInvite">{{ t('ui.connections_invite_title') }}</button>
          <p v-if="inviteCode" class="teacher-meta mb-0">{{ t('ui.connections_invite_created') }} <strong>{{ inviteCode }}</strong></p>
        </section>
      </template>
    </TeacherDialog>
  </section>
</template>

<script>
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import ProfileAvatarSettings from '../shared/ProfileAvatarSettings.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { metricScopeText, studentHomeworkHeaderLine } from '../../scripts/teacher/homeworkMonitor'
import { TEACHER_ACCOUNT_TABS } from '../../scripts/teacher/constants'
import { learningApi } from '../../scripts/api/learning'
import TeacherDialog from './TeacherDialog.vue'
import TeacherInstitutionAdminPanel from './TeacherInstitutionAdminPanel.vue'
import WidgetsShortcutsSettings from '../widgets/WidgetsShortcutsSettings.vue'

export default {
  name: 'TeacherSettingsSection',
  components: { ProfileAvatar, ProfileAvatarSettings, TeacherDialog, TeacherInstitutionAdminPanel, WidgetsShortcutsSettings },
  mixins: [i18nMixin],
  props: { teacher: { type: Object, default: null }, teacherName: { type: String, required: true }, studentInitial: { type: Function, required: true }, practiceUrl: { type: String, required: true }, profileUrl: { type: String, required: true }, groups: { type: Array, default: () => [] } },
  emits: ['export', 'refresh-classes'],
  data() {
    const uid = Math.random().toString(36).slice(2, 9)
    return {
      selectedSection: 'profile',
      tabsId: `teacher-account-tabs-${uid}`,
      panelId: `teacher-account-panel-${uid}`,
      tabPrefix: `teacher-account-tab-${uid}`,
      profileHeadingId: `teacher-account-profile-${uid}`,
      classesHeadingId: `teacher-account-classes-${uid}`,
      reportsHeadingId: `teacher-account-reports-${uid}`,
      practiceHeadingId: `teacher-account-practice-${uid}`,
      connectionsHeadingId: `teacher-account-connections-${uid}`,
      classNameId: `teacher-account-class-name-${uid}`,
      newClassName: '',
      creatingClass: false,
      activeClass: null,
      classLoading: false,
      classError: '',
      membershipActionId: null,
      organisationMemberships: [],
      pendingOrgMemberships: [],
      orgBusy: false,
      inviteBusy: false,
      inviteCode: '',
      classPeriod: 'week',
    }
  },
  computed: {
    accountTabs() {
      return TEACHER_ACCOUNT_TABS.filter((tab) => tab.id !== 'institution' || this.teacher?.organisation?.id)
    },
    classes() { return this.groups.filter((group) => group.teaches === true) },
    monitoredStudents() {
      return (this.activeClass?.students || []).filter((student) => student.monitoring)
    },
    classMonitorSummary() {
      const rollup = this.activeClass?.monitoring
      if (!rollup) return ''
      if (!rollup.assigned) return this.t('teacher.monitor_none_period')
      const rate = rollup.completion_rate == null ? this.t('teacher.monitor_unknown') : `${rollup.completion_rate}%`
      const attendance = rollup.attendance_rate == null ? this.t('teacher.monitor_attendance_unmarked') : `${rollup.attendance_rate}%`
      const scope = metricScopeText(this.t.bind(this), this.classPeriod === 'month' ? 'month' : 'week')
      return `${scope}: ${this.t('teacher.monitor_class_summary', {
        completed: rollup.completed,
        assigned: rollup.assigned,
        outstanding: rollup.outstanding,
        rate,
        attendance,
      })}`
    },
    classStudentCount() { return this.classes.reduce((total, group) => total + Number(group.authorised_students || 0), 0) },
  },
  watch: {
    accountTabs(tabs) {
      if (!tabs.some((tab) => tab.id === this.selectedSection)) {
        this.selectedSection = 'profile'
      }
    },
  },
  mounted() {
    this.loadOrganisationConnections()
    const section = new URL(window.location.href).searchParams.get('account_section')
    if (section && this.accountTabs.some((tab) => tab.id === section)) {
      this.selectedSection = section
    }
  },
  methods: {
    tabId(id) { return `${this.tabPrefix}-${id}` },
    onTabKeydown(event, id) {
      const keys = ['ArrowLeft', 'ArrowRight', 'Home', 'End']
      if (!keys.includes(event.key)) return
      event.preventDefault()
      const current = this.accountTabs.findIndex((tab) => tab.id === id)
      if (current < 0) return
      let next = current
      if (event.key === 'ArrowLeft') next = (current - 1 + this.accountTabs.length) % this.accountTabs.length
      if (event.key === 'ArrowRight') next = (current + 1) % this.accountTabs.length
      if (event.key === 'Home') next = 0
      if (event.key === 'End') next = this.accountTabs.length - 1
      const nextTab = this.accountTabs[next]
      if (!nextTab) return
      this.selectSection(nextTab.id, true)
    },
    selectSection(id, focus = false) {
      if (!this.accountTabs.some((tab) => tab.id === id)) return
      this.selectedSection = id
      this.$nextTick(() => {
        this.revealActiveTab(id)
        if (focus) document.getElementById(this.tabId(id))?.focus({ preventScroll: true })
      })
    },
    revealActiveTab(id = this.selectedSection) {
      const strip = this.$refs.tabStrip
      const tab = document.getElementById(this.tabId(id))
      if (!strip || !tab) return
      const stripRect = strip.getBoundingClientRect()
      const tabRect = tab.getBoundingClientRect()
      if (tabRect.left < stripRect.left) {
        strip.scrollLeft -= stripRect.left - tabRect.left + 8
      } else if (tabRect.right > stripRect.right) {
        strip.scrollLeft += tabRect.right - stripRect.right + 8
      }
    },
    errorMessage(error) { const errors = error?.response?.data?.errors; const first = errors ? Object.values(errors).flat().find(Boolean) : ''; return first || error?.response?.data?.message || this.t('teacher.action_failed') },
    async loadOrganisationConnections() {
      try {
        const [memberships, pending] = await Promise.all([
          learningApi.getOrganisationMemberships(),
          learningApi.getPendingOrganisationMemberships().catch(() => ({ data: [] })),
        ])
        this.organisationMemberships = Array.isArray(memberships?.data) ? memberships.data : []
        this.pendingOrgMemberships = Array.isArray(pending?.data) ? pending.data : []
      } catch {
        this.organisationMemberships = []
        this.pendingOrgMemberships = []
      }
    },
    async createClass() {
      const name = this.newClassName.trim()
      if (!name || this.creatingClass) return
      this.creatingClass = true; this.classError = ''
      try { await learningApi.createTeacherGroup(name); this.newClassName = ''; this.$emit('refresh-classes') } catch (error) { this.classError = this.errorMessage(error) } finally { this.creatingClass = false }
    },
    async openClass(group) {
      if (!group?.id || group.teaches !== true) return
      this.activeClass = { ...group }; this.classLoading = true; this.classError = ''; this.inviteCode = ''
      try { this.activeClass = await learningApi.getTeacherGroup(group.id, { period: this.classPeriod }) } catch (error) { this.classError = this.errorMessage(error) } finally { this.classLoading = false }
    },
    closeClass() { if (this.classLoading || this.membershipActionId !== null) return; this.activeClass = null; this.classError = ''; this.inviteCode = ''; this.classPeriod = 'week' },
    studentMonitorLine(student) {
      return studentHomeworkHeaderLine(this.t.bind(this), student.monitoring, this.classPeriod)
    },
    async setClassPeriod(period) {
      if (!this.activeClass?.id || period === this.classPeriod) return
      this.classPeriod = period
      this.classLoading = true
      try { this.activeClass = await learningApi.getTeacherGroup(this.activeClass.id, { period }) } catch (error) { this.classError = this.errorMessage(error) } finally { this.classLoading = false }
    },
    async reviewMembership(membership, action) {
      if (!membership?.id || this.membershipActionId !== null || !this.activeClass?.id) return
      this.membershipActionId = membership.id; this.classError = ''
      try { await learningApi.reviewTeacherMembership(membership.id, action); this.activeClass = await learningApi.getTeacherGroup(this.activeClass.id); this.$emit('refresh-classes') } catch (error) { this.classError = this.errorMessage(error) } finally { this.membershipActionId = null }
    },
    async createInvite() {
      if (!this.activeClass?.id || this.inviteBusy) return
      this.inviteBusy = true
      this.classError = ''
      try {
        const result = await learningApi.createTeacherClassInvite(this.activeClass.id)
        this.inviteCode = result?.code || ''
      } catch (error) {
        this.classError = this.errorMessage(error)
      } finally {
        this.inviteBusy = false
      }
    },
    async switchOrganisation(organisationId) {
      if (!organisationId || this.orgBusy) return
      this.orgBusy = true
      try {
        await learningApi.switchOrganisation(organisationId)
        await this.loadOrganisationConnections()
        this.$emit('refresh-classes')
      } catch (error) {
        this.classError = this.errorMessage(error)
      } finally {
        this.orgBusy = false
      }
    },
    async reviewOrgMembership(membershipId, action) {
      if (!membershipId || this.orgBusy) return
      this.orgBusy = true
      try {
        await learningApi.reviewOrganisationMembership(membershipId, action)
        await this.loadOrganisationConnections()
      } catch (error) {
        this.classError = this.errorMessage(error)
      } finally {
        this.orgBusy = false
      }
    },
  },
}
</script>