<template>
  <div class="individual-mobile" data-testid="individual-progress-mobile" :aria-busy="loading ? 'true' : 'false'">
    <TeacherWorkspaceSkeleton v-if="loading && !payload" variant="metrics" :aria-label="t('dashboard.progress_loading')" />
    <TeacherEmpty
      v-else-if="error && !payload"
      variant="error"
      :title="t('dashboard.progress_error')"
      :action-label="t('dashboard.retry')"
      @action="$emit('retry')"
    />

    <div v-else-if="view === 'hub'" class="individual-mobile__hub" data-testid="individual-progress-mobile-hub">
      <header class="individual-mobile__intro">
        <h1 class="individual-mobile__title">{{ t('dashboard.jump_progress') }}</h1>
        <p class="individual-progress__note">{{ t('dashboard.individual_progress.progress_subtitle') }}</p>
        <span class="individual-progress__period-label">{{ periodLabel }}</span>
      </header>

      <section class="individual-mobile__summary" :aria-label="t('dashboard.individual_progress.tab_overview')">
        <p>
          <strong>{{ overview.memorised }}</strong>
          <span>{{ t('dashboard.individual_progress.ayahs_memorised') }}</span>
        </p>
        <p>
          <strong>{{ overview.revised }}</strong>
          <span>{{ t('dashboard.individual_progress.ayahs_revised') }}</span>
        </p>
        <p>
          <strong>{{ compactWording(overview.wording_match) }}</strong>
          <span>{{ wordingLabel }}</span>
        </p>
      </section>

      <section v-if="overview.next" class="individual-mobile__next">
        <h2>{{ t('dashboard.individual_progress.next_title') }}</h2>
        <p v-if="overview.next.passage">{{ overview.next.passage.label }}</p>
        <a class="btn dash-btn dash-btn--primary btn-primary individual-mobile__cta" :href="overview.next.href">{{ nextLabel(overview.next.kind) }}</a>
      </section>

      <nav class="individual-mobile__rows" :aria-label="t('dashboard.progress_sections_label')">
        <button v-for="row in rows" :key="row.id" type="button" class="individual-mobile__row" @click="$emit('open-view', row.id)">
          <i class="bi" :class="row.icon" aria-hidden="true"></i>
          <span class="individual-mobile__row-copy">
            <strong>{{ row.label }}</strong>
            <small>{{ row.hint }}</small>
          </span>
          <i class="bi bi-chevron-right individual-mobile__chevron" aria-hidden="true"></i>
        </button>
      </nav>
    </div>

    <div v-else class="individual-mobile__detail" :data-testid="`individual-progress-mobile-${view}`">
      <div class="individual-mobile__bar">
        <button type="button" class="individual-mobile__back" @click="$emit('back')">
          <i class="bi bi-chevron-left" aria-hidden="true"></i>
          {{ t('dashboard.individual_progress.mobile_back') }}
        </button>
        <h1 class="individual-mobile__title">{{ detailTitle }}</h1>
      </div>

      <nav class="individual-mobile__detail-nav" :aria-label="t('dashboard.progress_sections_label')">
        <button v-for="row in rows" :key="row.id" type="button" :aria-pressed="view === row.id" :class="{ 'is-active': view === row.id }" @click="$emit('open-view', row.id)">{{ row.id === 'analytics' ? t('dashboard.individual_progress.tab_insights') : row.id === 'learning' ? t('dashboard.individual_progress.tab_learning') : row.label }}</button>
      </nav>

      <section v-if="view === 'learning'" class="individual-mobile__panel">
        <div class="ip-group ip-learning-overview">
          <section class="individual-mobile__focus-card ip-next-practice" :aria-label="t('dashboard.individual_progress.next_title')">
            <span class="ip-next-practice__icon" aria-hidden="true"><i class="bi bi-bookmark-check"></i></span>
            <div class="ip-next-practice__copy">
              <span class="individual-progress__eyebrow">{{ t('dashboard.individual_progress.next_title') }}</span>
              <h2>{{ resumePassage ? resumePassage.label : t('dashboard.individual_progress.empty_memorise') }}</h2>
              <small>{{ t('dashboard.individual_progress.memorisation_hint') }}</small>
            </div>
            <a class="btn dash-btn dash-btn--primary btn-primary individual-mobile__cta" :href="memorisation.continue_href || memorisation.start_href">{{ memorisation.continue_href && hasLearning ? t('dashboard.individual_progress.continue') : t('dashboard.individual_progress.empty_memorise') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
          </section>
          <div class="individual-mobile__summary">
            <p>
              <strong>{{ memorisation.confirmed }}</strong>
              <span>{{ t('dashboard.individual_progress.confirmed') }}</span>
            </p>
            <p>
              <strong>{{ revision.unique_ayahs }}</strong>
              <span>{{ t('dashboard.individual_progress.ayahs_revised') }}</span>
            </p>
            <p>
              <strong>{{ revision.sessions }}</strong>
              <span>{{ t('dashboard.individual_progress.revision_sessions') }}</span>
            </p>
          </div>
        </div>
        <template v-if="hasLearning">
          <section v-if="memorisation.surahs && memorisation.surahs.length" class="individual-progress__block ip-group ip-learning-list">
            <header class="ip-group-heading"><i class="bi bi-book" aria-hidden="true"></i><h2 class="individual-progress__subhead">{{ t('dashboard.individual_progress.surah_progress') }}</h2></header>
            <ul class="individual-progress__list">
              <li v-for="(surah, index) in memorisation.surahs" :key="surah.surah_number">
                <details class="ip-surah-disclosure" :open="index === 0">
                  <summary>
                    <span class="ip-surah-disclosure__name"><strong lang="ar" dir="rtl">{{ surah.surah_name_ar }}</strong><span>{{ surah.surah_name }}</span></span>
                    <span class="ip-surah-disclosure__count"><i class="ip-surah-disclosure__dot" :style="{ '--surah-tone': progressColor(surah.percent) }" aria-hidden="true"></i>{{ surah.memorised }}<template v-if="surah.total"> / {{ surah.total }}</template></span>
                    <i class="bi bi-chevron-down ip-surah-disclosure__chevron" aria-hidden="true"></i>
                  </summary>
                  <div class="ip-surah-disclosure__body">
                    <p>{{ surah.total && surah.memorised >= surah.total ? t('dashboard.individual_progress.surah_complete') : t('dashboard.individual_progress.surah_remaining', { n: Math.max(0, Number(surah.total || 0) - Number(surah.memorised || 0)) }) }}</p>
                    <a class="individual-progress__text-action" :href="surahHref(surah)">{{ t('dashboard.individual_progress.practise_range') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                  </div>
                </details>
              </li>
            </ul>
          </section>

          <section class="individual-progress__block ip-group ip-learning-list">
            <header class="ip-group-heading"><i class="bi bi-arrow-repeat" aria-hidden="true"></i><h2 class="individual-progress__subhead">{{ t('dashboard.individual_progress.switcher_revision') }}</h2></header>
            <p class="individual-progress__note">{{ revision.last_revised_at ? t('dashboard.individual_progress.last_revised', { date: formatWhen(revision.last_revised_at) }) : t('dashboard.individual_progress.revision_hint') }}</p>
            <ul v-if="(revision.recommendations || []).length" class="individual-progress__list">
              <li v-for="item in revision.recommendations" :key="item.label">
                <span class="individual-mobile__stack"><strong>{{ item.label }}</strong><span>{{ statusLabel(item.status) }}</span></span>
                <a class="individual-progress__text-action" :href="item.href">{{ t('dashboard.individual_progress.revise') }}</a>
              </li>
            </ul>
            <a v-else class="btn dash-btn dash-btn--ghost btn-outline-secondary individual-mobile__cta" :href="revision.start_href">{{ t('dashboard.individual_progress.revise') }}</a>
          </section>

          <details class="individual-progress__block ip-history ip-group">
            <summary><span><i class="bi bi-clock-history" aria-hidden="true"></i> {{ t('dashboard.individual_progress.learning_history') }}</span><span class="ip-history__count">{{ learningHistory.length }} <i class="bi bi-chevron-down" aria-hidden="true"></i></span></summary>
            <p v-if="!learningHistory.length" class="individual-progress__note">{{ t('dashboard.individual_progress.recent_empty') }}</p>
            <ul v-else class="individual-progress__list">
              <li v-for="(item, index) in learningHistory" :key="`${item.label}-${item.at}-${index}`">
                <span class="individual-mobile__stack">
                  <strong>{{ item.kindLabel }}</strong>
                  <span>{{ item.label }}</span>
                  <time v-if="item.at" :datetime="item.at">{{ formatWhen(item.at) }}</time>
                </span>
                <a v-if="item.href" class="individual-progress__text-action" :href="item.href">{{ t('dashboard.individual_progress.practise_range') }}</a>
              </li>
            </ul>
          </details>
        </template>
      </section>

      <section v-else-if="view === 'recitation'" class="individual-mobile__panel ip-group ip-focus-group">
        <header class="weak-mobile__intro">
          <h2 class="individual-progress__subhead">{{ t('dashboard.individual_progress.weak_ayahs_title') }}</h2>
          <p class="individual-progress__note">{{ t('dashboard.individual_progress.weak_ayahs_subtitle') }}</p>
        </header>
        <p class="individual-progress__note">{{ t('memorisation.amd.disclaimerShort') }}</p>
        <section v-if="!ai.completed && !weakItems.length" class="individual-progress__recitation-start">
          <span class="individual-progress__recitation-symbol" aria-hidden="true"><i class="bi bi-mic"></i></span>
          <h2>{{ t('dashboard.individual_progress.empty_ai') }}</h2>
          <p class="individual-progress__note">{{ t('dashboard.individual_progress.empty_ai_body') }}</p>
          <a class="btn dash-btn dash-btn--primary btn-primary" :href="ai.start_href">{{ t('dashboard.individual_progress.empty_ai') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </section>
        <template v-else>
          <section class="individual-mobile__summary" :aria-label="t('dashboard.individual_progress.wording_match')">
            <p>
              <strong>{{ primaryWording.value }}</strong>
              <span>{{ primaryWording.label }}</span>
            </p>
            <p>
              <strong>{{ distinctChecks }}</strong>
              <span>{{ t('dashboard.individual_progress.checks') }}</span>
            </p>
          </section>
          <a class="btn dash-btn dash-btn--ghost btn-outline-secondary individual-mobile__cta" :href="ai.start_href">{{ t('dashboard.individual_progress.retest') }}</a>
          <p v-if="!advancedWeak && access.upgrade_prompt" class="individual-progress__note">{{ t('dashboard.individual_progress.weak_locked') }}</p>
          <button v-if="!advancedWeak && access.upgrade_prompt" type="button" class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm individual-mobile__cta" @click="$emit('upgrade', 'weak_ayah_insights')">{{ t('dashboard.advanced_analytics.upgrade_cta') }}</button>
          <div v-if="advancedWeak" class="weak-mobile__summary" :aria-label="t('dashboard.individual_progress.weak_ayahs_summary')">
            <div><strong>{{ weakItems.length }}</strong><span>{{ t('dashboard.individual_progress.weak_ayahs_revisit') }}</span></div>
            <div><strong>{{ recurringWeak.length }}</strong><span>{{ t('dashboard.individual_progress.weak_ayahs_recurring') }}</span></div>
            <div><strong>{{ improvedWeakCount }}</strong><span>{{ t('dashboard.individual_progress.weak_ayahs_improved') }}</span></div>
          </div>
          <div v-if="advancedWeak && weakItems.length" class="weak-mobile__filters" role="group" :aria-label="t('dashboard.individual_progress.weak_ayahs_filter')">
            <button v-for="filter in ['all', 'needs_revision', 'improving']" :key="filter" type="button" :aria-pressed="weakFilter === filter" :class="{ 'is-active': weakFilter === filter }" @click="weakFilter = filter">{{ t(`dashboard.individual_progress.weak_filter_${filter}`) }}</button>
          </div>
          <p v-if="!weakItems.length" class="individual-progress__note">{{ advancedWeak ? t('dashboard.individual_progress.weak_ayahs_empty') : ai.completed ? t('dashboard.individual_progress.weak_locked') : t('dashboard.individual_progress.weak_prompt') }}</p>
          <ol v-else-if="filteredWeakItems.length" class="ip-path">
            <li v-for="(item, index) in filteredWeakItems" :key="`${item.surah_number}-${item.from}`" class="ip-path__step">
              <details class="ip-focus-item" :open="index === 0">
                <summary>
                  <strong>{{ item.label }}</strong>
                  <span class="individual-progress__status" :class="statusClass(item.persistent ? 'recurring' : item.status)">{{ statusLabel(item.persistent ? 'recurring' : item.status) }}</span>
                  <i class="bi bi-chevron-down" aria-hidden="true"></i>
                  <small>{{ flaggedLabel(item) }}<span v-if="item.latest_accuracy != null"> · {{ item.latest_accuracy }}% {{ t('dashboard.individual_progress.wording_match') }}</span></small>
                </summary>
                <div class="ip-focus-item__details">
                  <p v-if="ayahHasText(item)" class="dash-ayah individual-progress__arabic ip-path__arabic" lang="ar" dir="rtl">
                    <span v-for="(word, wordIndex) in ayahLine(item).words" :key="wordIndex" class="dash-word" :class="'is-' + word.state"><span class="dash-word__text">{{ word.text }}</span></span>
                  </p>
                  <ol class="ip-path__actions ip-path__actions--streamlined">
                    <li><a class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm" :href="item.href_retest">{{ t('dashboard.individual_progress.practise_again') }}</a></li>
                    <li><a class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm" :href="item.href_revise">{{ t('dashboard.individual_progress.listen_and_practise') }}</a></li>
                    <li v-if="item.attempt_id" class="ip-path__actions-results"><button type="button" class="individual-progress__text-action" @click="$emit('open-attempt', item.attempt_id)">{{ t('dashboard.individual_progress.view_results') }}</button></li>
                  </ol>
                </div>
              </details>
            </li>
          </ol>
          <p v-else-if="weakItems.length" class="individual-progress__note">{{ t('dashboard.individual_progress.weak_ayahs_empty') }}</p>
        </template>
      </section>

      <section v-else-if="view === 'analytics'" class="individual-mobile__panel ip-group ip-insights-group">
        <div class="individual-mobile__switch" role="group" :aria-label="t('dashboard.individual_progress.analytics_switch_label')">
          <button type="button" :class="{ 'is-active': tier === 'basic' }" :aria-pressed="tier === 'basic' ? 'true' : 'false'" @click="tier = 'basic'">{{ t('dashboard.individual_progress.analytics_basic') }}</button>
          <button type="button" :class="{ 'is-active': tier === 'advanced' }" :aria-pressed="tier === 'advanced' ? 'true' : 'false'" @click="tier = 'advanced'">{{ t('dashboard.individual_progress.analytics_advanced') }}</button>
        </div>

        <div class="dash-range-toggle individual-mobile__windows" role="group" :aria-label="t('dashboard.individual_progress.window_label')">
            <button v-for="item in windows" :key="item.id" type="button" class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm" :class="{ 'is-active': windowId === item.id }" :aria-pressed="windowId === item.id ? 'true' : 'false'" @click="$emit('set-window', item.id)">{{ item.label }}</button>
        </div>
        <template v-if="tier === 'basic'">
          <div class="individual-mobile__summary">
            <p><strong>{{ overview.memorised }}</strong><span>{{ t('dashboard.individual_progress.ayahs_memorised') }}</span></p>
            <p><strong>{{ overview.revised }}</strong><span>{{ t('dashboard.individual_progress.ayahs_revised') }}</span></p>
            <p><strong>{{ compactWording(overview.wording_match) }}</strong><span>{{ wordingLabel }}</span></p>
          </div>
          <section class="individual-progress__block individual-progress__mobile-chart" :aria-label="t('dashboard.individual_progress.chart_title')">
            <h2 class="individual-progress__subhead">{{ t('dashboard.individual_progress.chart_title') }}</h2>
            <p v-if="overview.chart && overview.chart.locked" class="individual-progress__note individual-progress__insight-empty">{{ t('dashboard.individual_progress.analytics_advanced_locked') }} <a href="/pricing">{{ t('dashboard.advanced_analytics.upgrade_cta') }}</a></p>
            <p v-else-if="!overview.chart || !overview.chart.sufficient" class="individual-progress__note individual-progress__insight-empty">{{ t('dashboard.individual_progress.chart_empty') }}</p>
            <ProgressAnalyticsCharts
              v-else
              :buckets="overview.chart.buckets"
              :practice-label="t('dashboard.individual_progress.chart_title')"
            />
          </section>
          <button type="button" class="btn dash-btn dash-btn--primary btn-primary individual-mobile__cta" @click="download('basic_analytics', 'pdf')">{{ t('dashboard.individual_progress.download_report') }}</button>
        </template>

        <template v-else-if="!advanced">
          <section class="ip-gate is-locked">
            <header class="ip-gate__head">
              <span class="ip-gate__mark" aria-hidden="true"><i class="bi bi-lock"></i></span>
              <div>
                <h2 class="individual-progress__subhead">{{ t('dashboard.individual_progress.analytics_advanced') }}</h2>
                <p class="ip-gate__plan">{{ t('dashboard.individual_progress.premium_label') }}</p>
              </div>
            </header>
            <p class="individual-progress__note">{{ t('dashboard.individual_progress.advanced_locked_body') }}</p>
            <button v-if="access.upgrade_prompt" type="button" class="btn dash-btn dash-btn--primary btn-primary individual-mobile__cta" @click="$emit('upgrade')">{{ t('dashboard.advanced_analytics.upgrade_cta') }}</button>
          </section>
        </template>

        <template v-else>
          <ProgressAnalyticsCharts
            :advanced="true"
            :window-id="windowId"
            :practice-label="t('dashboard.advanced_analytics.chart_practice_title')"
          />
          <details class="individual-mobile__fold">
            <summary>{{ t('dashboard.individual_progress.section_improvement') }}</summary>
            <p class="individual-progress__note">{{ t('dashboard.individual_progress.trends_note') }}</p>
            <p v-if="!(ai.trends || []).length" class="individual-progress__note">{{ t('dashboard.individual_progress.trends_empty') }}</p>
            <ul v-else class="individual-progress__list">
              <li v-for="item in ai.trends" :key="`${item.label}-${item.model_version}`">
                <span class="individual-mobile__stack">
                  <strong>{{ item.label }}</strong>
                  <span>{{ trendLabel(item.direction) }}</span>
                  <span>{{ wordingText(item.latest) }}</span>
                  <span>{{ t('dashboard.individual_progress.checks') }}: {{ item.attempts }}</span>
                </span>
              </li>
            </ul>
          </details>
          <details class="individual-mobile__fold">
            <summary>{{ t('dashboard.individual_progress.section_practise') }}</summary>
            <p v-if="!recurringWeak.length" class="individual-progress__note">{{ t('dashboard.individual_progress.weak_clear') }}</p>
            <ul v-else class="individual-progress__list">
              <li v-for="item in recurringWeak" :key="`weak-${item.surah_number}-${item.from}`">
                <span class="individual-mobile__stack">
                  <strong>{{ item.label }}</strong>
                  <span>{{ statusLabel(item.status) }}</span>
                  <span>{{ flaggedLabel(item) }}</span>
                </span>
              </li>
            </ul>
          </details>
          <details class="individual-mobile__fold">
            <summary>{{ t('dashboard.individual_progress.section_next') }}</summary>
            <p class="individual-progress__note">{{ t('dashboard.individual_progress.revision_sessions') }}: {{ revision.sessions }}</p>
            <p v-if="revision.recommendations && !revision.recommendations.length" class="individual-progress__note">{{ t('dashboard.individual_progress.recommendations_empty') }}</p>
            <ul v-if="revision.recommendations && revision.recommendations.length" class="individual-progress__list">
              <li v-for="item in revision.recommendations" :key="`${item.label}-${item.status}`">
                <span class="individual-mobile__stack">
                  <strong>{{ item.label }}</strong>
                  <span>{{ statusLabel(item.status) }}</span>
                </span>
                <a class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm" :href="item.href">{{ t('dashboard.individual_progress.revise') }}</a>
              </li>
            </ul>
          </details>
          <button type="button" class="btn dash-btn dash-btn--primary btn-primary individual-mobile__cta" @click="download('advanced_analytics', 'pdf')">{{ t('dashboard.individual_progress.download_report') }}</button>
        </template>
      </section>

    </div>
  </div>
</template>

<script>
import TeacherEmpty from '../teacher/TeacherEmpty.vue'
import TeacherWorkspaceSkeleton from '../teacher/TeacherWorkspaceSkeleton.vue'
import ProgressAnalyticsCharts from './ProgressAnalyticsCharts.vue'
import { paintReferenceWords } from '../../scripts/dashboard/progressView.js'
import { groupWeakItems } from '../../scripts/dashboard/individualWeakAreas.js'
import { i18nMixin } from '../../mixins/i18nMixin'

const EMPTY = {
  overview: { memorised: 0, revised: 0, wording_match: null, chart: null, next: null },
  memorisation: { confirmed: 0, surahs_practised: 0, duration_seconds: null, surahs: [], recent: [], start_href: '/memorisation?setup=1&goal=memorise', continue_href: '' },
  revision: { unique_ayahs: 0, sessions: 0, recommendations: null, history: [], last_revised_at: null, start_href: '/memorisation?setup=1&goal=revise' },
  ai: { completed: 0, average: null, results: [], trends: null, start_href: '/memorisation?setup=1&goal=test' },
  weak: { items: [], mode: 'latest_check' },
  access: { upgrade_prompt: false, trends: false, analytics: 'basic' },
}

export default {
  name: 'IndividualMobileProgress',
  components: { TeacherEmpty, TeacherWorkspaceSkeleton, ProgressAnalyticsCharts },
  mixins: [i18nMixin],
  props: {
    loading: { type: Boolean, default: false },
    error: { type: Boolean, default: false },
    payload: { type: Object, default: null },
    view: { type: String, default: 'hub' },
    windowId: { type: String, default: 'month' },
  },
  emits: ['retry', 'open-view', 'back', 'set-window', 'open-attempt', 'download', 'upgrade'],
  data() {
    return {
      tier: 'basic',
      weakFilter: 'all',
    }
  },
  computed: {
    overview() { return this.payload?.overview || EMPTY.overview },
    memorisation() { return this.payload?.memorisation || EMPTY.memorisation },
    revision() { return this.payload?.revision || EMPTY.revision },
    ai() { return this.payload?.ai || EMPTY.ai },
    access() { return this.payload?.access || EMPTY.access },
    advanced() { return this.access.analytics === 'advanced' || this.access.trends === true },
    wordingLabel() { return this.overview.wording_match_kind === 'average' ? this.t('dashboard.individual_progress.wording_average') : this.t('dashboard.individual_progress.latest_score') },
    advancedWeak() { return this.payload?.weak?.mode === 'repeated' || this.access.weak_area_analysis === true },
    rows() {
      return [
        { id: 'learning', icon: 'bi-journal-bookmark', label: this.t('dashboard.individual_progress.mobile_my_learning'), hint: this.t('dashboard.individual_progress.mobile_my_learning_hint') },
        { id: 'recitation', icon: 'bi-mic', label: this.t('dashboard.individual_progress.tab_recitation'), hint: this.t('dashboard.individual_progress.mobile_recitation_hint') },
        { id: 'analytics', icon: 'bi-graph-up', label: this.t('dashboard.individual_progress.switcher_analytics'), hint: this.t('dashboard.individual_progress.mobile_analytics_hint') },
      ]
    },
    windows() {
      return [
        { id: 'week', label: this.t('dashboard.individual_progress.window_week') },
        { id: 'month', label: this.t('dashboard.individual_progress.window_month') },
        { id: 'all', label: this.t('dashboard.individual_progress.window_all') },
      ]
    },
    periodLabel() {
      return this.windows.find((item) => item.id === this.windowId)?.label || this.windows[1].label
    },
    detailTitle() {
      if (this.view === 'learning') return this.t('dashboard.jump_progress')
      if (this.view === 'analytics') return this.t('dashboard.individual_progress.tab_insights')
      return this.rows.find((row) => row.id === this.view)?.label || this.t('dashboard.jump_progress')
    },
    hasLearning() {
      return Boolean(this.memorisation.confirmed || this.memorisation.surahs_practised || this.revision.sessions || this.revision.unique_ayahs || (this.memorisation.unfinished || []).length)
    },
    resumePassage() {
      return (this.memorisation.unfinished || [])[0] || (this.memorisation.recent || [])[0] || null
    },
    learningHistory() {
      const memorised = (this.memorisation.recent || []).map((item) => ({
        ...item,
        kindLabel: this.t('dashboard.individual_progress.kind_memorise'),
        stamp: Date.parse(item.at || '') || 0,
      }))
      const revised = (this.revision.history || []).map((item) => ({
        ...item,
        kindLabel: this.t('dashboard.individual_progress.kind_revise'),
        stamp: Date.parse(item.at || '') || 0,
      }))
      return [...memorised, ...revised].sort((a, b) => b.stamp - a.stamp).slice(0, 8)
    },
    weakItems() {
      return groupWeakItems(this.payload?.weak?.items || [])
    },
    filteredWeakItems() {
      if (this.weakFilter === 'needs_revision') return this.weakItems.filter((item) => !['improving', 'recently_improved'].includes(item.status))
      if (this.weakFilter === 'improving') return this.weakItems.filter((item) => ['improving', 'recently_improved'].includes(item.status))
      return this.weakItems
    },
    improvedWeakCount() {
      return this.weakItems.filter((item) => ['improving', 'recently_improved'].includes(item.status)).length
    },
    recurringWeak() {
      return this.weakItems.filter((item) => item.status === 'recurring' || item.status === 'needs_practice' || item.persistent)
    },
    hasUncertainOnly() {
      return this.weakItems.length > 0 && this.weakItems.every((item) => item.uncertain_only)
    },
    recentResults() {
      const seen = new Set()
      return (this.ai.results || []).filter((item) => {
        const id = item?.id
        if (id == null || seen.has(id)) return false
        seen.add(id)
        return true
      })
    },
    distinctChecks() {
      const completed = Number(this.ai.completed)
      if (Number.isFinite(completed) && completed > 0) return completed
      return this.recentResults.length
    },
    latestScored() {
      return this.recentResults.find((item) => item.scored && this.wordingNumber(item.accuracy) != null) || null
    },
    primaryWording() {
      const average = this.wordingNumber(this.ai.average ?? this.overview.wording_match)
      if (average != null) {
        return { value: `${average}%`, label: this.t('dashboard.individual_progress.wording_average') }
      }
      if (this.latestScored) {
        return { value: this.wordingText(this.latestScored.accuracy), label: this.t('dashboard.individual_progress.wording_latest') }
      }
      return { value: this.t('dashboard.individual_progress.wording_empty'), label: this.t('dashboard.individual_progress.wording_match') }
    },
    chartMax() {
      const buckets = this.overview.chart?.buckets || []
      return Math.max(1, ...buckets.map((bar) => Number(bar.value || 0)))
    },
  },
  watch: {
    view(value) {
      if (value === 'analytics') this.tier = 'basic'
    },
  },
  methods: {
    ayahLine(item) {
      return paintReferenceWords(item?.reference_text || '', item?.words || [], item?.from || 0)
    },
    ayahHasText(item) {
      return this.ayahLine(item).words.some((word) => String(word.text || '').trim())
    },
    surahHref(surah) {
      const range = (surah.ranges || [])[0]
      if (!range) return this.memorisation.start_href
      const params = new URLSearchParams({ goal: 'memorise', surah: String(surah.surah_number), from: String(range.from), to: String(range.to || range.from), return: 'dashboard', return_tab: 'progress' })
      return String(this.memorisation.start_href).split('?')[0] + '?' + params.toString()
    },
    progressColor(value) {
      const percent = Number(value) || 0
      if (percent >= 67) return '#278365'
      if (percent >= 34) return '#bd8741'
      return '#a76548'
    },
    wordingNumber(value) {
      if (value == null || value === '') return null
      const number = Number(value)
      if (!Number.isFinite(number)) return null
      return Math.round(number)
    },
    wordingText(value) {
      const number = this.wordingNumber(value)
      return number == null ? this.t('dashboard.individual_progress.wording_empty') : `${number}%`
    },
    compactWording(value) {
      const number = this.wordingNumber(value)
      return number == null ? '\u2014' : `${number}%`
    },
    minutes(seconds) {
      const number = Number(seconds)
      if (!Number.isFinite(number) || number <= 0) return ''
      return this.t('dashboard.individual_progress.minutes', { n: Math.max(1, Math.round(number / 60)) })
    },
    formatWhen(value) {
      const date = new Date(value)
      if (Number.isNaN(date.getTime())) return ''
      return date.toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
    },
    meterWidth(value) {
      return `${Math.round((Number(value || 0) / this.chartMax) * 100)}%`
    },
    nextLabel(kind) {
      if (kind === 'revise') return this.t('dashboard.individual_progress.next_revise')
      if (kind === 'test') return this.t('dashboard.individual_progress.next_test')
      if (kind === 'continue') return this.t('dashboard.individual_progress.next_continue')
      return this.t('dashboard.individual_progress.next_memorise')
    },
    statusLabel(status) {
      const keys = {
        recently_revised: 'status_recent',
        ready_to_revisit: 'status_ready',
        needs_attention: 'status_attention',
        not_yet_revised: 'status_none',
        recently_flagged: 'status_flagged',
        recurring: 'status_recurring',
        needs_practice: 'needs_practice',
        improving: 'improving',
        resolved: 'status_resolved',
      }
      return this.t(`dashboard.individual_progress.${keys[status] || 'needs_practice'}`)
    },
    statusClass(status) {
      if (status === 'recently_revised' || status === 'improving' || status === 'resolved') return 'is-recent'
      if (status === 'needs_attention' || status === 'recurring' || status === 'needs_practice') return 'is-attention'
      if (status === 'ready_to_revisit') return 'is-ready'
      return 'is-none'
    },
    trendLabel(direction) {
      if (direction === 'improving') return this.t('dashboard.individual_progress.direction_improving')
      if (direction === 'slipping') return this.t('dashboard.individual_progress.direction_slipping')
      return this.t('dashboard.individual_progress.direction_steady')
    },
    flaggedLabel(item) {
      return this.pluralCount('dashboard.individual_progress.flagged_count', Number(item?.flagged_checks || 0))
    },
    download(type, format) {
      this.$emit('download', { type, format, range: this.windowId })
    },
  },
}
</script>
