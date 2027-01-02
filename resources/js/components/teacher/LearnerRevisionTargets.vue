<template>
  <section
    class="learner-revision-targets"
    :class="embedded ? 'learner-revision-targets--embedded' : 'teacher-pane'"
    :aria-label="t('dashboard.revision_targets_title')"
  >
    <header v-if="embedded" class="learner-circle__subhead-wrap">
      <h3 class="teacher-pane__title learner-circle__subhead">{{ t('dashboard.revision_targets_title') }}</h3>
    </header>
    <header v-else class="teacher-pane__head">
      <div class="teacher-pane__titles">
        <h2 class="teacher-pane__title">{{ t('dashboard.revision_targets_title') }}</h2>
      </div>
    </header>
    <div :class="embedded ? 'learner-revision-targets__body' : 'teacher-pane__body'">
      <p v-if="!targets.length" class="teacher-meta">{{ t('dashboard.revision_targets_empty') }}</p>
      <ul v-else class="learner-circle__list">
        <li v-for="target in targets" :key="target.id" class="learner-circle__teacher">
          <div>
            <strong>{{ target.label }}</strong>
            <p class="teacher-meta">
              <template v-if="target.teacher_name">{{ target.teacher_name }}</template>
              <template v-if="target.due_on"> · {{ target.due_on }}</template>
            </p>
            <p v-if="target.instructions" class="teacher-meta">{{ target.instructions }}</p>
          </div>
          <a
            v-if="target.practice_href"
            class="student-action dash-btn dash-btn--primary dash-btn--sm"
            :href="target.practice_href"
            :aria-label="t('dashboard.revision_practise')"
            :title="t('dashboard.revision_practise')"
          >
            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
            <span class="student-action__label">{{ t('dashboard.revision_practise') }}</span>
          </a>
        </li>
      </ul>
    </div>
  </section>
</template>

<script>
import { i18nMixin } from '../../mixins/i18nMixin'

export default {
  name: 'LearnerRevisionTargets',
  mixins: [i18nMixin],
  props: {
    targets: { type: Array, default: () => [] },
    embedded: { type: Boolean, default: false },
  },
}
</script>