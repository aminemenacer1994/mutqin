<template>
  <section class="parent-home parent-home-dashboard teacher-stack" aria-labelledby="parent-overview-heading">
    <header class="dash-reveal teacher-hero parent-home-hero">
      <div class="teacher-hero__row">
        <div class="teacher-hero__identity">
          <span class="teacher-hero__mark" aria-hidden="true"><i class="bi bi-people"></i></span>
          <div class="teacher-hero__copy">
            <p class="teacher-hero__eyebrow">{{ t('parent.workspace_label') }}</p>
            <h1 id="parent-overview-heading" class="teacher-hero__title">{{ t('parent.greeting', { name: firstName }) }}</h1>
          </div>
        </div>
      </div>
    </header>

    <ConnectPrompt
      v-if="!children.length"
      storage-key="mutqin_connect_prompt_parent"
      :title="t('ui.connections_connect_title')"
      :body="t('ui.connections_prompt_parent')"
      :status="t('ui.connections_status_none')"
    />

    <section v-if="!children.length" class="parent-panel parent-home-empty">
      <TeacherEmpty
        icon="bi bi-people"
        :title="t('parent.children_empty_title')"
        :description="t('parent.children_empty')"
        :action-label="t('parent.home_empty_action_messages')"
        :secondary-action-label="t('parent.nav_profile')"
        @action="$emit('open-messages', null)"
        @secondary-action="$emit('open-settings')"
      />
    </section>

    <template v-else>
      <TeacherSectionPane
        :title="childrenTitle"
        icon="bi bi-people"
        flat
      >
        <div class="parent-home-children-grid">
          <ParentHomeChildCard
            v-for="child in summaryChildren"
            :key="child.id"
            :child="child"
            @open-profile="$emit('open-child', $event)"
          />
        </div>
      </TeacherSectionPane>

      <div v-if="showHomeworkPane" class="parent-home-summary">
        <section class="parent-panel" :aria-labelledby="homeworkHeadingId">
          <h2 :id="homeworkHeadingId" class="parent-report__subhead">{{ t('parent.overview_homework') }}</h2>
          <p v-if="!homeworkCounts.shared" class="parent-stat__hint">{{ t('parent.monitor_hidden') }}</p>
          <dl v-else class="parent-home-summary__stats">
            <div v-for="stat in homeworkStats" :key="stat.key" class="parent-home-summary__stat">
              <dt>
                <i :class="stat.icon" aria-hidden="true"></i>
                <span class="parent-status" :class="stat.className">{{ stat.label }}</span>
              </dt>
              <dd>{{ stat.value }}</dd>
            </div>
          </dl>
          <div class="parent-home-section-foot">
            <button
              type="button"
              class="parent-home-link"
              @click="$emit('open-learning', focusChild?.id || selectedChildId || (children.length === 1 ? children[0].id : null))"
            >
              {{ t('parent.home_view_homework') }}<i class="bi bi-arrow-right" aria-hidden="true"></i>
            </button>
          </div>
        </section>
      </div>
    </template>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'
import { homeworkOverviewCounts, resolveFocusChild } from '../../scripts/parent/homeDashboard'
import ConnectPrompt from '../ConnectPrompt.vue'
import TeacherEmpty from '../teacher/TeacherEmpty.vue'
import TeacherSectionPane from '../teacher/TeacherSectionPane.vue'
import ParentHomeChildCard from './ParentHomeChildCard.vue'

export default {
  name: 'ParentFamilyOverview',
  components: { ConnectPrompt, ParentHomeChildCard, TeacherEmpty, TeacherSectionPane },
  mixins: [i18nMixin],
  props: {
    firstName: { type: String, required: true },
    children: { type: Array, default: () => [] },
    selectedChildId: { type: Number, default: null },
  },
  emits: ['open-child', 'open-children', 'open-learning', 'open-messages', 'open-settings'],
  computed: {
    focusChild() {
      return resolveFocusChild(this.children, this.selectedChildId)
    },
    summaryChildren() {
      return this.focusChild ? [this.focusChild] : this.children
    },
    childrenTitle() {
      return this.summaryChildren.length > 1
        ? this.t('parent.home_children_title')
        : (this.summaryChildren[0]?.name || this.t('parent.home_children_title'))
    },
    homeworkCounts() {
      return homeworkOverviewCounts(this.summaryChildren)
    },
    homeworkStats() {
      const counts = this.homeworkCounts
      return [
        { key: 'completed', className: 'is-ok', icon: 'bi bi-check-circle', label: this.t('parent.kpi_completed'), value: counts.completed },
        { key: 'awaiting', className: 'is-submitted', icon: 'bi bi-hourglass-split', label: this.t('parent.homework_status_awaiting_review'), value: counts.awaiting },
        { key: 'overdue', className: 'is-late', icon: 'bi bi-exclamation-circle', label: this.t('parent.homework_overdue'), value: counts.overdue },
        { key: 'open', className: 'is-wait', icon: 'bi bi-pencil', label: this.t('parent.kpi_active'), value: counts.open },
      ]
    },
    homeworkHeadingId() {
      return 'parent-home-homework-overview'
    },
    showHomeworkPane() {
      return this.children.some((child) => child.permissions?.assignments)
    },
  },
}
</script>
