<template>
  <div class="student-practice" data-testid="student-practice-workspace">
    <TeacherPageHeader :title="t('dashboard.jump_practice')" :subtitle="t('dashboard.nav_practice_hint')" />

    <StudentContinueCard v-if="continueAction" :action="continueAction" data-testid="dashboard-primary-continue" />

    <section class="teacher-stack" aria-labelledby="practice-modes-heading">
      <header class="teacher-page-header">
        <div>
          <h2 id="practice-modes-heading" class="teacher-pane__title">{{ t('dashboard.practice_group_core') }}</h2>
          <p class="teacher-meta">{{ t('dashboard.practice_personal_note') }}</p>
        </div>
      </header>
      <div class="teacher-pane student-practice__passage">
        <div>
          <h3 class="teacher-pane__title">{{ t('dashboard.practice_passage_title') }}</h3>
          <p class="teacher-meta">{{ t('dashboard.practice_passage_hint') }}</p>
        </div>
        <div class="student-practice__passage-fields">
          <label class="form-label" for="practice-surah">{{ t('dashboard.practice_passage_surah') }}
            <select id="practice-surah" v-model.number="passage.surah" class="form-select" @change="resetPassageRange">
              <option value="">{{ t('dashboard.practice_passage_choose') }}</option>
              <option v-for="surah in surahs" :key="surah.number" :value="surah.number">{{ surah.number }} · {{ surah.name }}</option>
            </select>
          </label>
          <label class="form-label" for="practice-from">{{ t('dashboard.practice_passage_from') }}
            <input id="practice-from" v-model.number="passage.from" class="form-control" type="number" inputmode="numeric" min="1" :max="selectedAyahCount" :disabled="!selectedAyahCount" @change="clampPassageRange">
          </label>
          <label class="form-label" for="practice-to">{{ t('dashboard.practice_passage_to') }}
            <input id="practice-to" v-model.number="passage.to" class="form-control" type="number" inputmode="numeric" :min="passage.from || 1" :max="selectedAyahCount" :disabled="!selectedAyahCount" @change="clampPassageRange">
          </label>
        </div>
      </div>
      <div class="student-practice__modes">
        <a
          v-for="tool in modeTools"
          :key="tool.key"
          class="teacher-pane student-practice__mode"
          :class="{ 'student-practice__mode--recite': tool.key === 'recite' }"
          :href="modeHref(tool)"
          :data-mode="tool.key"
        >
          <span class="teacher-metric__icon" aria-hidden="true"><i class="bi" :class="tool.icon"></i></span>
          <span class="student-practice__mode-copy">
            <strong>{{ tool.label }}</strong>
            <span>{{ modeHint(tool) }}</span>
            <small v-if="tool.key === 'recite'">{{ t('dashboard.practice_ai_scope') }}</small>
          </span>
          <i class="bi bi-arrow-up-right student-practice__arrow" aria-hidden="true"></i>
        </a>
      </div>
    </section>

    <section class="teacher-stack" aria-labelledby="practice-features-heading">
      <header class="teacher-page-header">
        <h2 id="practice-features-heading" class="teacher-pane__title">{{ t('dashboard.practice_features_title') }}</h2>
      </header>
      <div class="student-practice__features">
        <article class="teacher-pane student-practice__feature">
          <div class="student-practice__feature-heading">
            <span class="teacher-metric__icon" aria-hidden="true"><i class="bi bi-eye-slash"></i></span>
            <h3>{{ t('dashboard.practice_hiding_title') }}</h3>
          </div>
          <p>{{ t('dashboard.practice_hiding_hint') }}</p>
          <a
            class="student-action btn btn-outline-secondary btn-sm"
            :href="modeHref(hideTool)"
            :aria-label="t('dashboard.practice_hiding_action')"
            :title="t('dashboard.practice_hiding_action')"
          >
            <i class="bi bi-eye-slash" aria-hidden="true"></i>
            <span class="student-action__label">{{ t('dashboard.practice_hiding_action') }}</span>
          </a>
        </article>

        <article class="teacher-pane student-practice__feature">
          <div class="student-practice__feature-heading">
            <span class="teacher-metric__icon" aria-hidden="true"><i class="bi bi-arrow-repeat"></i></span>
            <h3>{{ t('dashboard.practice_smart_revision_title') }}</h3>
          </div>
          <p v-if="revisionTarget">{{ t('dashboard.practice_smart_revision_hint') }} <strong>{{ revisionTarget.title }}</strong></p>
          <p v-else>{{ t('dashboard.practice_smart_revision_empty') }}</p>
          <div v-if="weakSpots.length" class="student-practice__evidence">
            <span class="teacher-kicker">{{ t('dashboard.practice_recorded_mistakes') }}</span>
            <a
              v-for="spot in weakSpots"
              :key="spot.key"
              :href="spot.href"
              class="student-action"
              :aria-label="spot.title"
              :title="spot.title"
            >
              <i class="bi bi-arrow-right" aria-hidden="true"></i>
              <span class="student-action__label">{{ spot.title }}</span>
            </a>
          </div>
          <a
            class="student-action btn btn-outline-secondary btn-sm"
            :href="revisionTarget?.href || reviseTool.href"
            :aria-label="t('dashboard.review_now')"
            :title="t('dashboard.review_now')"
          >
            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
            <span class="student-action__label">{{ t('dashboard.review_now') }}</span>
          </a>
        </article>

        <article v-if="correction" class="teacher-pane student-practice__feature">
          <div class="student-practice__feature-heading">
            <span class="teacher-metric__icon" aria-hidden="true"><i class="bi bi-pencil-square"></i></span>
            <h3>{{ t('dashboard.practice_teacher_corrections_title') }}</h3>
          </div>
          <p>{{ correction.title }}</p>
          <p class="teacher-meta">{{ t('dashboard.practice_teacher_corrections_hint') }}</p>
          <button v-if="correction.annotations.length" type="button" class="btn btn-outline-secondary btn-sm" :aria-expanded="showCorrection ? 'true' : 'false'" @click="showCorrection = !showCorrection">{{ showCorrection ? t('dashboard.practice_corrections_hide') : t('dashboard.practice_corrections_show') }}</button>
          <PublishedMushafPassage
            v-if="showCorrection && correction.annotations.length"
            :annotations="correction.annotations"
            :surah="correction.surah"
            :ayah-from="correction.from"
            :ayah-to="correction.to"
            :title="t('dashboard.practice_teacher_corrections_title')"
            :hint="t('dashboard.practice_teacher_corrections_hint')"
          />
          <button
            type="button"
            class="student-action btn btn-link dash-text-link"
            @click="$emit('open-assignment', correction.id)"
            :aria-label="t('dashboard.practice_teacher_corrections_action')"
            :title="t('dashboard.practice_teacher_corrections_action')"
          >
            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
            <span class="student-action__label">{{ t('dashboard.practice_teacher_corrections_action') }}</span>
          </button>
        </article>
      </div>
    </section>

    <section v-if="hasAssignedWork" class="teacher-pane student-practice__assigned" aria-labelledby="practice-assigned-heading">
      <span class="teacher-metric__icon" aria-hidden="true"><i class="bi bi-journal-check"></i></span>
      <div>
        <h2 id="practice-assigned-heading" class="teacher-pane__title">{{ t('dashboard.practice_assigned_title') }}</h2>
        <p class="teacher-meta">{{ t('dashboard.practice_assigned_hint') }}</p>
      </div>
      <button
        type="button"
        class="student-action btn btn-outline-secondary btn-sm"
        @click="$emit('open-learning')"
        :aria-label="t('dashboard.home_all_tasks')"
        :title="t('dashboard.home_all_tasks')"
      >
        <i class="bi bi-three-dots" aria-hidden="true"></i>
        <span class="student-action__label">{{ t('dashboard.home_all_tasks') }}</span>
      </button>
    </section>

    <section class="teacher-stack" aria-labelledby="practice-tools-heading">
      <header class="teacher-page-header"><h2 id="practice-tools-heading" class="teacher-pane__title">{{ t('dashboard.practice_group_utilities') }}</h2></header>
      <div class="student-practice__tools">
        <a v-for="tool in secondaryTools" :key="tool.key" class="teacher-pane student-practice__tool" :href="tool.href">
          <i class="bi" :class="tool.icon" aria-hidden="true"></i>
          <span><strong>{{ tool.label }}</strong><small>{{ tool.hint }}</small></span>
          <i class="bi bi-chevron-right student-practice__arrow" aria-hidden="true"></i>
        </a>
      </div>
    </section>
  </div>
</template>

<script>
import TeacherPageHeader from '../teacher/TeacherPageHeader.vue'
import StudentContinueCard from './StudentContinueCard.vue'
import PublishedMushafPassage from '../shared/PublishedMushafPassage.vue'
import { PRACTICE_SURAHS, practicePassageHref } from '../../scripts/dashboard/studentPractice.js'

export default {
  name: 'StudentPracticeWorkspace',
  components: { TeacherPageHeader, StudentContinueCard, PublishedMushafPassage },
  props: {
    t: { type: Function, required: true },
    modeTools: { type: Array, required: true },
    hideTool: { type: Object, required: true },
    reviseTool: { type: Object, required: true },
    secondaryTools: { type: Array, required: true },
    continueAction: { type: Object, default: null },
    revisionTarget: { type: Object, default: null },
    weakSpots: { type: Array, default: () => [] },
    correction: { type: Object, default: null },
    hasAssignedWork: { type: Boolean, default: false },
  },
  data() {
    return {
      passage: { surah: '', from: 1, to: 1 },
      showCorrection: false,
    }
  },
  computed: {
    surahs() { return PRACTICE_SURAHS },
    selectedAyahCount() { return PRACTICE_SURAHS[Number(this.passage.surah) - 1]?.ayahCount || 0 },
  },
  watch: {
    correction() { this.showCorrection = false },
  },
  methods: {
    resetPassageRange() {
      this.passage.from = 1
      this.passage.to = 1
    },
    clampPassageRange() {
      const maximum = this.selectedAyahCount
      if (!maximum) return
      const from = Number(this.passage.from)
      const to = Number(this.passage.to)
      this.passage.from = Number.isInteger(from) ? Math.min(maximum, Math.max(1, from)) : 1
      this.passage.to = Number.isInteger(to) ? Math.min(maximum, Math.max(this.passage.from, to)) : this.passage.from
    },
    modeHref(tool) {
      return practicePassageHref(tool.href, tool.key, this.passage) || tool.href
    },
    modeHint(tool) {
      if (!practicePassageHref(tool.href, tool.key, this.passage)) return tool.hint
      const surah = PRACTICE_SURAHS[Number(this.passage.surah) - 1]
      return this.t('dashboard.practice_passage_ready', {
        surah: surah.name,
        from: this.passage.from,
        to: this.passage.to,
      })
    },
  },
  emits: ['open-assignment', 'open-learning'],
}
</script>
