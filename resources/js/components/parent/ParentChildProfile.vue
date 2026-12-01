<template>
  <section class="parent-home teacher-stack">
    <div v-if="loading" class="teacher-skeletons" role="status">
      <div v-for="n in 3" :key="n" class="teacher-skeleton"></div>
      <span class="visually-hidden">{{ t('parent.loading') }}</span>
    </div>
    <NetworkFallback v-else-if="error" @retry="$emit('reload')" />
    <TeacherEmpty
      v-else-if="!profile"
      variant="error"
      :title="t('parent.profile_empty_title')"
      :description="t('parent.profile_empty')"
      :action-label="t('common.status.retry')"
      @action="$emit('reload')"
    />
    <template v-else>
      <header class="teacher-page-header">
        <div class="parent-progress__head-copy">
          <button type="button" class="parent-back" @click="$emit('back')">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>{{ t('parent.back_children') }}
          </button>
          <p class="teacher-kicker">{{ t('parent.workspace_label') }}</p>
          <h1 class="teacher-page-header__title">{{ profile.child?.name }}</h1>
          <p class="teacher-page-header__hint">{{ teacherLine }}</p>
        </div>
        <ProfileAvatar
          class="parent-avatar parent-avatar--lg"
          :name="profile.child?.name"
          :avatar-url="profile.child?.avatar_url"
          :initials="profile.child?.avatar_initials"
          size="lg"
        />
      </header>

      <ProfileAvatarEditor
        v-if="profile.child?.permissions?.manage_avatar"
        class="parent-panel"
        :display-name="profile.child?.name"
        :managed-user-id="profile.child?.id"
        :heading-id="`parent-child-avatar-${profile.child?.id}`"
        @updated="onChildAvatarUpdated"
      />

      <div v-if="cards.length" class="parent-stats" role="list">
        <article v-for="card in cards" :key="card.key" class="parent-stat" role="listitem">
          <span aria-hidden="true"><i :class="card.icon"></i></span>
          <strong>{{ card.value }}</strong>
          <small>{{ card.label }}</small>
        </article>
      </div>

      <section class="parent-panel">
        <h2><i class="bi bi-book" aria-hidden="true"></i>{{ t('parent.learning_area') }}</h2>
        <p>{{ learningLabel(t, profile.learning_area) || t('parent.learning_empty') }}</p>
      </section>

      <section v-if="latestNote" class="parent-panel">
        <h2><i class="bi bi-chat-left-quote" aria-hidden="true"></i>{{ t('parent.profile_feedback') }}</h2>
        <p>{{ latestNote.body }}</p>
        <small>{{ latestNote.teacher_name || t('parent.teacher_fallback') }} · {{ formatWhen(latestNote.at) }}</small>
      </section>
    </template>
  </section>
</template>

<script>
import ProfileAvatar from '../shared/ProfileAvatar.vue'
import ProfileAvatarEditor from '../shared/ProfileAvatarEditor.vue'
import { i18nMixin } from '../../mixins/i18nMixin'
import { formatWhen, initial, learningLabel } from '../../scripts/parent/dashboard'
import { metricScopeText, withMetricScope } from '../../scripts/teacher/homeworkMonitor'
import TeacherEmpty from '../teacher/TeacherEmpty.vue'
import NetworkFallback from '../NetworkFallback.vue'

export default {
  name: 'ParentChildProfile',
  components: { ProfileAvatar, ProfileAvatarEditor, TeacherEmpty, NetworkFallback },
  mixins: [i18nMixin],
  props: {
    profile: { type: Object, default: null },
    loading: { type: Boolean, default: false },
    error: { type: Boolean, default: false },
  },
  emits: ['reload', 'back', 'open-learning', 'open-progress'],
  computed: {
    teacherLine() {
      const name = this.profile?.teachers?.[0]?.name
      return name ? this.t('parent.teacher_named', { name }) : this.t('parent.teachers_empty')
    },
    latestNote() {
      return this.profile?.feedback?.[0] || null
    },
    cards() {
      const summary = this.profile?.assignment_summary
      const memorised = this.profile?.curriculum?.memorised_ayahs
      const cards = []
      if (memorised !== undefined && memorised !== null) {
        cards.push({ key: 'memorised', label: withMetricScope(this.t('parent.kpi_memorised'), metricScopeText(this.t.bind(this), 'all')), value: memorised, icon: 'bi bi-journal-bookmark' })
      }
      if (summary) {
        cards.push(
          { key: 'active', label: withMetricScope(this.t('parent.kpi_active'), metricScopeText(this.t.bind(this), 'all')), value: summary.active || 0, icon: 'bi bi-journal-text' },
          { key: 'attention', label: withMetricScope(this.t('parent.kpi_attention'), metricScopeText(this.t.bind(this), 'all')), value: summary.needs_attention || 0, icon: 'bi bi-exclamation-circle' },
        )
      }
      return cards.slice(0, 3)
    },
  },
  methods: {
    learningLabel,
    initials: initial,
    formatWhen,
    onChildAvatarUpdated(avatar) {
      if (!this.profile?.child || !avatar) return
      Object.assign(this.profile.child, {
        avatar_url: avatar.avatar_url,
        avatar_initials: avatar.initials,
        avatar_kind: avatar.kind,
      })
    },
  },
}
</script>
