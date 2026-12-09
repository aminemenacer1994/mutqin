<template>
  <section class="individual-progress" data-testid="individual-progress-page" :aria-busy="loading ? 'true' : 'false'">
    <IndividualMobileProgress
      v-if="mobileLayout"
      :loading="loading"
      :error="error"
      :payload="payload"
      :view="mobileView"
      :window-id="windowId"
      @retry="load"
      @open-view="openMobileView"
      @back="backMobileView"
      @set-window="setWindow"
      @open-attempt="$emit('open-attempt', $event)"
      @download="openDownloadReport"
      @upgrade="onProgressUpgrade"
    />
    <TeacherPageHeader
      v-if="!mobileLayout"
      :title="t('dashboard.jump_progress')"
      :subtitle="t('dashboard.individual_progress.progress_subtitle')"
    />

    <WorkspaceFilterTabs
      v-if="!mobileLayout"
      class="individual-progress__sections"
      :label="t('dashboard.progress_sections_label')"
      :items="tabs"
      :model-value="tab"
      @update:model-value="setTab"
    />

    <TeacherWorkspaceSkeleton v-if="!mobileLayout && loading && !payload" variant="metrics" :aria-label="t('dashboard.progress_loading')" />
    <TeacherEmpty
      v-else-if="!mobileLayout && error"
      variant="error"
      :title="t('dashboard.progress_error')"
      :action-label="t('dashboard.retry')"
      @action="load"
    />

    <div v-else-if="!mobileLayout && payload" class="individual-progress__stack">
      <!-- Learning -->
      <section v-show="tab === 'learning'" class="individual-progress__panel individual-progress__learning" :aria-label="t('dashboard.individual_progress.tab_learning')">
        <div class="individual-progress__learning-grid">
          <section class="individual-progress__learning-track individual-progress__learning-track--memorisation" :aria-label="t('dashboard.individual_progress.switcher_memorisation')">
            <header class="individual-progress__track-head">
              <span class="individual-progress__track-icon" aria-hidden="true"><i class="bi bi-book"></i></span>
              <div>
                <h3>{{ t('dashboard.individual_progress.switcher_memorisation') }}</h3>
                <p>{{ t('dashboard.individual_progress.memorisation_hint') }}</p>
              </div>
            </header>
            <section v-if="memorisation.surahs && memorisation.surahs.length" class="individual-progress__track-body">
              <ul class="individual-progress__list">
                <li v-for="surah in memorisation.surahs" :key="surah.surah_number" class="individual-progress__surah">
                  <span class="individual-progress__surah-copy">
                    <strong lang="ar" dir="rtl">{{ surah.surah_name_ar }}</strong>
                    <span>{{ surah.surah_name }} · {{ surah.memorised }}<template v-if="surah.total">/{{ surah.total }}</template></span>
                  </span>
                  <span class="individual-progress__meter" :aria-label="surah.surah_name" role="meter" :aria-valuenow="surah.percent || 0" aria-valuemin="0" aria-valuemax="100"><span :style="{ width: `${surah.percent || 0}%` }"></span></span>
                  <a class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm" :href="surahActionHref(surah)">{{ t('dashboard.individual_progress.practise_range') }}</a>
                </li>
              </ul>
            </section>
            <div v-else class="individual-progress__track-empty">
              <span class="individual-progress__eyebrow">{{ t('dashboard.individual_progress.next_title') }}</span>
              <strong class="individual-progress__resume-title">{{ resumePassage ? resumePassage.label : t('dashboard.individual_progress.empty_memorise') }}</strong>
              <p>{{ hasMemorisationRecord && !memorisation.confirmed ? t('dashboard.individual_progress.confirmed_waiting') : t('dashboard.individual_progress.empty_memorise_body') }}</p>
            </div>
            <a class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm individual-progress__track-cta" :href="memorisation.continue_href || memorisation.start_href">{{ showMemorisationContinue ? t('dashboard.individual_progress.continue') : t('dashboard.individual_progress.empty_memorise') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
          </section>

          <section class="individual-progress__learning-track individual-progress__learning-track--revision" :aria-label="t('dashboard.individual_progress.switcher_revision')">
            <header class="individual-progress__track-head">
              <span class="individual-progress__track-icon" aria-hidden="true"><i class="bi bi-arrow-repeat"></i></span>
              <div>
                <h3>{{ t('dashboard.individual_progress.switcher_revision') }}</h3>
                <p>{{ revision.last_revised_at ? `${lastRevisedLabel}: ${formatWhen(revision.last_revised_at)}` : t('dashboard.individual_progress.never_revised') }}</p>
              </div>
            </header>
            <section v-if="revision.recommendations && revision.recommendations.length" class="individual-progress__track-body">
              <ul class="individual-progress__list">
                <li v-for="item in revision.recommendations" :key="`${item.label}-${item.status}`" class="individual-progress__activity">
                  <span class="individual-progress__activity-main"><strong>{{ item.label }}</strong><span class="individual-progress__status" :class="statusClass(item.status)">{{ statusLabel(item.status) }}</span></span>
                  <a class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm" :href="item.href">{{ t('dashboard.individual_progress.revise') }}</a>
                </li>
              </ul>
            </section>
            <section v-else-if="revision.ranges && revision.ranges.length" class="individual-progress__track-body">
              <ul class="individual-progress__list">
                <li v-for="item in revision.ranges" :key="`${item.surah_number}-${item.from}-${item.status}`" class="individual-progress__activity">
                  <span class="individual-progress__activity-main"><strong lang="ar" dir="rtl">{{ item.surah_name_ar }}</strong><span>{{ item.label }}</span><span class="individual-progress__status" :class="statusClass(item.status)">{{ statusLabel(item.status) }}</span></span>
                  <a class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm" :href="item.href">{{ t('dashboard.individual_progress.revise') }}</a>
                </li>
              </ul>
            </section>
            <p v-else class="individual-progress__track-empty">{{ hasRevisionRecord ? t('dashboard.individual_progress.recommendations_empty') : t('dashboard.individual_progress.revision_hint') }}</p>
            <a v-if="!(revision.recommendations || []).length && !(revision.ranges || []).length" class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm individual-progress__track-cta" :href="revision.start_href">{{ t('dashboard.individual_progress.revise') }}</a>
          </section>
        </div>

        <div class="individual-progress__stats individual-progress__stats--three individual-progress__learning-stats">
          <article class="individual-progress__stat individual-progress__stat--compact is-accent">
            <span class="individual-progress__stat-icon" aria-hidden="true"><i class="bi bi-book"></i></span>
            <p class="individual-progress__stat-value">{{ memorisation.confirmed }}</p>
            <p class="individual-progress__stat-label">{{ t('dashboard.individual_progress.ayahs_memorised') }}</p>
          </article>
          <article class="individual-progress__stat individual-progress__stat--compact is-success">
            <span class="individual-progress__stat-icon" aria-hidden="true"><i class="bi bi-arrow-repeat"></i></span>
            <p class="individual-progress__stat-value">{{ revision.unique_ayahs }}</p>
            <p class="individual-progress__stat-label">{{ t('dashboard.individual_progress.ayahs_revised') }}</p>
          </article>
          <article class="individual-progress__stat individual-progress__stat--compact is-warning">
            <span class="individual-progress__stat-icon" aria-hidden="true"><i class="bi bi-activity"></i></span>
            <p class="individual-progress__stat-value">{{ revision.sessions }}</p>
            <p class="individual-progress__stat-label">{{ t('dashboard.individual_progress.revision_sessions') }}</p>
          </article>
        </div>

        <p class="individual-progress__note individual-progress__learning-context">{{ t('dashboard.individual_progress.learning_totals_hint') }}</p>
        <section v-if="learningHistory.length" class="individual-progress__learning-recent">
          <div class="individual-progress__section-heading"><h3 class="individual-progress__subhead">{{ t('dashboard.individual_progress.learning_history') }}</h3><span class="individual-progress__section-caption">{{ t('dashboard.individual_progress.recent_activity_hint') }}</span></div>
          <ul class="individual-progress__list">
            <li v-for="(item, index) in learningHistory.slice(0, 6)" :key="`${item.kindLabel}-${item.label}-${index}`" class="individual-progress__activity">
              <span class="individual-progress__kind">{{ item.kindLabel }}</span>
              <span class="individual-progress__activity-main"><strong>{{ item.label }}</strong><time v-if="item.at" :datetime="item.at">{{ formatWhen(item.at) }}</time></span>
              <a v-if="item.href" class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm" :href="item.href">{{ item.kind === 'revise' ? t('dashboard.individual_progress.revise') : t('dashboard.individual_progress.practise_range') }}</a>
            </li>
          </ul>
        </section>
      </section>

      <!-- Weak Ayahs -->
      <section v-show="tab === 'recitation'" class="individual-progress__panel" :aria-label="t('dashboard.individual_progress.tab_recitation')">
        <header class="individual-progress__panel-head">
          <div>
            <h2 class="individual-progress__subhead">{{ t('dashboard.individual_progress.weak_ayahs_title') }}</h2>
            <p class="individual-progress__note">{{ t('dashboard.individual_progress.weak_ayahs_subtitle') }}</p>
          </div>
          <div v-if="ai.completed" class="ip-chips" :aria-label="t('dashboard.individual_progress.wording_match')">
            <span class="ip-chip is-accent">{{ t('dashboard.individual_progress.checks') }}: {{ ai.completed }}</span>
            <span class="ip-chip">{{ t('dashboard.individual_progress.wording_average') }}: {{ wordingText(ai.average) }}</span>
          </div>
          <a v-if="groupedWeakItems.length || (weak.resolved || []).length" class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm" :href="ai.start_href">{{ t('dashboard.individual_progress.retest') }}</a>
        </header>
        <p class="individual-progress__note individual-progress__recitation-note"><i class="bi bi-info-circle" aria-hidden="true"></i> {{ t('memorisation.amd.disclaimerShort') }}</p>
        <div v-if="weakInsightsLocked" class="individual-progress__upgrade-callout">
          <p class="individual-progress__note">{{ t('dashboard.individual_progress.weak_locked') }}</p>
          <button type="button" class="individual-progress__text-action" @click="requestPremiumUpgrade('weak_ayah_insights')">{{ t('dashboard.individual_progress.upgrade') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
        </div>
        <div v-if="!weakInsightsLocked && weak.mode === 'repeated'" class="weak-ayah-summary" :aria-label="t('dashboard.individual_progress.weak_ayahs_summary')">
          <div><strong>{{ weakSummary.revisit }}</strong><span>{{ t('dashboard.individual_progress.weak_ayahs_revisit') }}</span></div>
          <div><strong>{{ weakSummary.recurring }}</strong><span>{{ t('dashboard.individual_progress.weak_ayahs_recurring') }}</span></div>
          <div><strong>{{ weakSummary.improved }}</strong><span>{{ t('dashboard.individual_progress.weak_ayahs_improved') }}</span></div>
        </div>
        <div v-if="groupedWeakItems.length" class="weak-ayah-filters" role="group" :aria-label="t('dashboard.individual_progress.weak_ayahs_filter')">
          <button v-for="filter in ['all', 'needs_revision', 'improving']" :key="filter" type="button" :aria-pressed="weakFilter === filter" :class="{ 'is-active': weakFilter === filter }" @click="weakFilter = filter">{{ t(`dashboard.individual_progress.weak_filter_${filter}`) }}</button>
        </div>
        <section v-if="!weakInsightsLocked && weak.mode === 'repeated' && !weak.items.length" class="individual-progress__recitation-start">
          <span class="individual-progress__recitation-symbol" aria-hidden="true"><i class="bi bi-check2-circle"></i></span>
          <p class="individual-progress__note">{{ t('dashboard.individual_progress.weak_ayahs_empty') }}</p>
        </section>
        <ol v-if="groupedWeakItems.length" class="ip-path">
          <li v-for="(item, index) in groupedWeakItems" :key="`${item.surah_number}-${item.from}`" class="ip-path__step">
            <div class="ip-path__main">
              <div class="ip-path__copy">
                <div class="ip-path__title">
                  <span class="ip-path__index" aria-hidden="true">{{ String(index + 1).padStart(2, '0') }}</span>
                  <strong>{{ item.label }}</strong>
                  <span class="individual-progress__status" :class="statusClass(item.status)">{{ statusLabel(item.status) }}</span>
                </div>
                <p class="weak-ayah-meta">
                  <span>{{ flaggedLabel(item) }}</span>
                  <span v-if="item.latest_accuracy != null">{{ t('dashboard.individual_progress.latest_outcome', { n: item.latest_accuracy }) }}</span>
                  <time v-if="item.last_identified_at" :datetime="item.last_identified_at">{{ formatWhen(item.last_identified_at) }}</time>
                </p>
              </div>
              <p v-if="ayahLine(item).words.length" class="dash-ayah individual-progress__arabic ip-path__arabic" lang="ar" dir="rtl">
                <span v-for="(word, wordIndex) in ayahLine(item).words" :key="wordIndex" class="dash-word" :class="`is-${word.state}`">
                  <span class="dash-word__text">{{ word.text }}</span>
                </span>
              </p>
              <ol class="ip-path__actions ip-path__actions--streamlined">
                <li><a class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm" :href="item.href_retest">{{ t('dashboard.individual_progress.practise_again') }}</a></li>
                <li><a class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm" :href="item.href_revise">{{ t('dashboard.individual_progress.listen_and_practise') }}</a></li>
                <li v-if="item.attempt_id" class="ip-path__actions-results"><button type="button" class="individual-progress__text-action" @click="$emit('open-attempt', item.attempt_id)">{{ t('dashboard.individual_progress.view_results') }}</button></li>
              </ol>
            </div>
          </li>
        </ol>
        <section v-if="weak.resolved && weak.resolved.length" class="individual-progress__block">
          <h2 class="individual-progress__subhead">{{ t('dashboard.individual_progress.no_longer_flagged') }}</h2>
          <ul class="individual-progress__list">
            <li v-for="(item, index) in weak.resolved" :key="`resolved-${item.label}-${index}`">
              <span>{{ item.label }} <span class="individual-progress__status is-recent">{{ t('dashboard.individual_progress.status_resolved') }}</span></span>
            </li>
          </ul>
        </section>
      </section>

      <!-- Insights -->
      <section v-show="tab === 'insights'" class="individual-progress__panel" :aria-label="t('dashboard.individual_progress.tab_insights')">
        <div class="individual-progress__panel individual-progress__analytics">
          <div class="individual-progress__panel-head individual-progress__analytics-head">
            <h2 class="individual-progress__subhead">{{ t('dashboard.individual_progress.analytics_basic_title') }}</h2>
            <div class="dash-range-toggle" role="group" :aria-label="t('dashboard.individual_progress.window_label')">
              <button
                v-for="item in windows"
                :key="item.id"
                type="button"
                class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm"
                :class="{ 'is-active': windowId === item.id }"
                :aria-pressed="windowId === item.id ? 'true' : 'false'"
                @click="setWindow(item.id)"
              >{{ item.label }}</button>
            </div>
            <button type="button" class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm" @click="openDownloadReport"><i class="bi bi-download" aria-hidden="true"></i> {{ t('dashboard.individual_progress.download_report') }}</button>
          </div>
          <div class="individual-progress__stats individual-progress__stats--three">
            <article class="individual-progress__stat individual-progress__stat--compact is-accent">
            <span class="individual-progress__stat-icon" aria-hidden="true"><i class="bi bi-book"></i></span>
              <p class="individual-progress__stat-value">{{ overview.memorised }}</p>
              <p class="individual-progress__stat-label">{{ t('dashboard.individual_progress.ayahs_memorised') }}</p>
            </article>
            <article class="individual-progress__stat individual-progress__stat--compact is-success">
            <span class="individual-progress__stat-icon" aria-hidden="true"><i class="bi bi-arrow-repeat"></i></span>
              <p class="individual-progress__stat-value">{{ overview.revised }}</p>
              <p class="individual-progress__stat-label">{{ t('dashboard.individual_progress.ayahs_revised') }}</p>
            </article>
            <article class="individual-progress__stat individual-progress__stat--compact is-warning">
            <span class="individual-progress__stat-icon" aria-hidden="true"><i class="bi bi-activity"></i></span>
              <p class="individual-progress__stat-value">{{ showOverviewWording ? overviewWordingText : '—' }}</p>
              <p class="individual-progress__stat-label">{{ t('dashboard.individual_progress.wording_match') }}</p>
            </article>
          </div>
          <div class="individual-progress__insight-grid">
          <section class="individual-progress__insight-card" :aria-label="t('dashboard.individual_progress.chart_title')">
            <h3 class="individual-progress__subhead">{{ t('dashboard.individual_progress.chart_title') }}</h3>
            <div v-if="!overview.chart || !overview.chart.sufficient" class="individual-progress__insight-empty">
              <span class="individual-progress__empty-symbol" aria-hidden="true"><i class="bi bi-bar-chart"></i></span>
              <p class="individual-progress__note">{{ t('dashboard.individual_progress.chart_empty') }}</p>
              <a class="individual-progress__text-action" :href="memorisation.continue_href || memorisation.start_href">{{ t('dashboard.individual_progress.practise_range') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </div>
            <ProgressAnalyticsCharts
              v-else
              :buckets="overview.chart.buckets"
              :practice-label="t('dashboard.individual_progress.chart_title')"
            />
          </section>

          <section class="ip-gate individual-progress__insight-card" :class="{ 'is-locked': !advancedAnalyticsOpen }">
            <header class="ip-gate__head">
              <span class="ip-gate__mark" aria-hidden="true"><i class="bi" :class="advancedAnalyticsOpen ? 'bi-graph-up' : 'bi-lock'"></i></span>
              <div>
                <h2 class="individual-progress__subhead">{{ t('dashboard.individual_progress.analytics_advanced_title') }}</h2>
                <p class="ip-gate__plan">{{ t('dashboard.individual_progress.premium_label') }}</p>
              </div>
            </header>
            <template v-if="advancedAnalyticsOpen">
              <div v-if="!(ai.trends || []).length" class="individual-progress__insight-empty">
                <span class="individual-progress__empty-symbol" aria-hidden="true"><i class="bi bi-soundwave"></i></span>
                <p class="individual-progress__note">{{ t('dashboard.individual_progress.trends_empty') }}</p>
                <a class="individual-progress__text-action" :href="ai.start_href">{{ ai.completed ? t('dashboard.individual_progress.retest') : t('dashboard.individual_progress.empty_ai') }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
              </div>
              <ProgressAnalyticsCharts
                :advanced="true"
                :window-id="windowId"
                :practice-label="t('dashboard.advanced_analytics.chart_practice_title')"
              />
              <ul v-if="ai.trends && ai.trends.length" class="individual-progress__list">
                <li v-for="item in ai.trends" :key="`${item.label}-${item.model_version}`" class="individual-progress__activity">
                  <span class="individual-progress__activity-main">
                    <strong>{{ item.label }}</strong>
                    <span>{{ trendLabel(item.direction) }}</span>
                  </span>
                  <span class="individual-progress__score">{{ wordingText(item.latest) }}</span>
                </li>
              </ul>
            </template>
            <template v-else>
              <p class="individual-progress__note">{{ t('dashboard.individual_progress.advanced_locked_body') }}</p>
              <button type="button" class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm ip-gate__action" @click="requestAnalyticsUpgrade">{{ t('dashboard.individual_progress.upgrade') }}</button>
            </template>
          </section>
          </div>
        </div>
      </section>
    </div>

    <div
      v-if="downloadModalOpen"
      class="individual-progress__modal-backdrop"
      role="presentation"
      @click.self="downloadModalOpen = false"
    >
      <form
        ref="reportDialog"
        class="individual-progress__modal"
        role="dialog"
        aria-modal="true"
        :aria-label="t('dashboard.individual_progress.download_report')"
        @submit.prevent="downloadReport"
        @keydown="onReportKeydown"
      >
        <h2 class="individual-progress__subhead">{{ t('dashboard.individual_progress.download_report') }}</h2>
        <label class="individual-progress__note" for="individual-report-type">{{ t('dashboard.individual_progress.download_report_type') }}</label>
        <select id="individual-report-type" v-model="downloadDraft.type" class="form-select">
          <option value="basic_analytics">{{ t('dashboard.individual_progress.download_report_basic') }}</option>
          <option value="advanced_analytics">{{ t('dashboard.individual_progress.download_report_advanced') }}</option>
          <option value="complete_progress">{{ t('dashboard.individual_progress.download_report_progress') }}</option>
        </select>
        <label class="individual-progress__note" for="individual-report-range">{{ t('dashboard.individual_progress.download_report_range') }}</label>
        <select id="individual-report-range" v-model="downloadDraft.range" class="form-select">
          <option v-for="item in windows" :key="item.id" :value="item.id">{{ item.label }}</option>
        </select>
        <label class="individual-progress__note" for="individual-report-format">{{ t('dashboard.individual_progress.download_report_format') }}</label>
        <select id="individual-report-format" v-model="downloadDraft.format" class="form-select">
          <option value="pdf">PDF</option>
          <option value="csv" :disabled="downloadDraft.type !== 'advanced_analytics'">CSV</option>
        </select>
        <div v-if="downloadError" class="ip-gate is-locked" role="alert">
          <header class="ip-gate__head">
            <span class="ip-gate__mark" aria-hidden="true"><i class="bi bi-lock-fill"></i></span>
            <div>
              <h3 class="individual-progress__subhead">{{ downloadLocked ? t('dashboard.individual_progress.download_report_locked_title') : t('dashboard.individual_progress.download_report_error') }}</h3>
            </div>
          </header>
          <p class="individual-progress__export-lock-body">{{ downloadError }}</p>
        </div>
        <div class="individual-progress__actions">
          <button type="button" class="btn dash-btn dash-btn--ghost dash-btn--sm btn-outline-secondary btn-sm" @click="downloadModalOpen = false">
            {{ t('common.close') }}
          </button>
          <button
            v-if="downloadLocked"
            type="button"
            class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm"
            @click="requestPremiumUpgrade('report_export')"
          >
            {{ t('dashboard.individual_progress.download_report_upgrade') }}
          </button>
          <button v-else type="submit" class="btn dash-btn dash-btn--primary dash-btn--sm btn-primary btn-sm" :disabled="downloadBusy">
            {{ downloadBusy ? t('common.loading') : t('dashboard.individual_progress.download_report_action') }}
          </button>
        </div>
      </form>
    </div>
  </section>
</template>

<script>
import TeacherPageHeader from '../teacher/TeacherPageHeader.vue'
import WorkspaceFilterTabs from '../shared/WorkspaceFilterTabs.vue'
import TeacherEmpty from '../teacher/TeacherEmpty.vue'
import TeacherWorkspaceSkeleton from '../teacher/TeacherWorkspaceSkeleton.vue'
import IndividualMobileProgress from './IndividualMobileProgress.vue'
import ProgressAnalyticsCharts from './ProgressAnalyticsCharts.vue'
import { learningApi } from '../../scripts/api/learning.js'
import { paintReferenceWords } from '../../scripts/dashboard/progressView.js'
import { i18nMixin } from '../../mixins/i18nMixin'

const EMPTY = {
  overview: { memorised: 0, revised: 0, wording_match: null, chart: null, next: null, recent: [] },
  memorisation: { confirmed: 0, surahs_practised: 0, duration_seconds: null, surahs: [], unfinished: [], recent: [], start_href: '/memorisation?setup=1&goal=memorise', continue_href: '' },
  revision: { unique_ayahs: 0, sessions: 0, recommendations: null, ranges: [], history: [], start_href: '/memorisation?setup=1&goal=revise' },
  ai: { completed: 0, average: null, best: null, trends: null, results: [], start_href: '/memorisation?setup=1&goal=test' },
  weak: { items: [], resolved: [], mode: 'latest_check' },
  access: { upgrade_prompt: false, trends: false },
  rules: {},
}

export default {
  name: 'IndividualProgressPage',
  mixins: [i18nMixin],
  components: { TeacherPageHeader, WorkspaceFilterTabs, TeacherEmpty, TeacherWorkspaceSkeleton, IndividualMobileProgress, ProgressAnalyticsCharts },
  props: {
    pricingUrl: { type: String, default: '' },
    refreshToken: { type: Number, default: 0 },
    initialTab: { type: String, default: 'overview' },
  },
  emits: ['open-attempt', 'download-report'],
  data() {
    return {
      tab: 'learning',
      sectionChosen: false,
      learningMode: 'memorisation',
      recitationMode: 'results',
      windowId: 'month',
      loading: false,
      error: false,
      payload: null,
      selectedSurah: 0,
      requestId: 0,
      downloadModalOpen: false,
      downloadBusy: false,
      downloadError: '',
      downloadLocked: false,
      downloadDraft: {
        type: 'basic_analytics',
        range: 'month',
        format: 'pdf',
      },
      weakFilter: 'all',
      mobileLayout: typeof window !== 'undefined' && typeof window.matchMedia === 'function' && window.matchMedia('(max-width: 991.98px)').matches,
      mobileView: 'hub',
      mobileMedia: null,
    }
  },
  computed: {
    tabs() {
      return [
        { key: 'learning', label: this.t('dashboard.individual_progress.tab_learning') },
        { key: 'recitation', label: this.t('dashboard.individual_progress.tab_recitation') },
        { key: 'insights', label: this.t('dashboard.individual_progress.tab_insights') },
      ]
    },
    windows() {
      return [
        { id: 'week', label: this.t('dashboard.individual_progress.window_week') },
        { id: 'month', label: this.t('dashboard.individual_progress.window_month') },
        { id: 'all', label: this.t('dashboard.individual_progress.window_all') },
      ]
    },
    overview() { return this.payload?.overview || EMPTY.overview },
    memorisation() { return this.payload?.memorisation || EMPTY.memorisation },
    hasMemorisationRecord() {
      const memorisation = this.memorisation
      return Boolean(memorisation.confirmed || memorisation.surahs_practised || (memorisation.unfinished || []).length)
    },
    hasRevisionRecord() {
      return Boolean(this.revision.sessions || this.revision.unique_ayahs)
    },
    advancedAnalyticsOpen() {
      return this.payload?.access?.trends === true || this.payload?.access?.analytics === 'advanced'
    },
    showMemorisationContinue() {
      const memorisation = this.memorisation
      const hasPractice = Boolean(memorisation.confirmed || memorisation.surahs_practised || (memorisation.unfinished || []).length)
      return Boolean(memorisation.continue_href) && hasPractice
    },
    showRevisionRanges() {
      const ranges = this.revision.ranges || []
      const recommendations = this.revision.recommendations
      return ranges.length > 0 && !(recommendations && recommendations.length)
    },
    lastRevisedLabel() {
      return String(this.t('dashboard.individual_progress.last_revised', { date: '' })).replace(/\s+/g, ' ').trim()
    },
    revision() { return this.payload?.revision || EMPTY.revision },
    ai() { return this.payload?.ai || EMPTY.ai },
    weak() { return this.payload?.weak || EMPTY.weak },
    access() { return this.payload?.access || EMPTY.access },
    weakInsightsLocked() {
      return this.access.upgrade_prompt === true
        && this.access.weak_area_analysis !== true
        && this.weak.mode !== 'repeated'
    },
    resumePassage() {
      return (this.memorisation.unfinished || [])[0] || (this.memorisation.recent || [])[0] || null
    },
    recentBySurahName() {
      const map = {}
      for (const item of this.memorisation.recent || []) {
        const name = String(item.label || '').split('·')[0].trim()
        if (name && !map[name]) map[name] = item
      }
      return map
    },
    learningHistory() {
      const memorised = (this.memorisation.recent || []).map((item) => ({
        ...item,
        kind: 'memorise',
        kindLabel: this.t('dashboard.individual_progress.kind_memorise'),
        stamp: Date.parse(item.at || '') || 0,
      }))
      const revised = (this.revision.history || []).map((item) => ({
        ...item,
        kind: 'revise',
        kindLabel: this.t('dashboard.individual_progress.kind_revise'),
        stamp: Date.parse(item.at || '') || 0,
      }))
      return [...memorised, ...revised].sort((a, b) => b.stamp - a.stamp)
    },
    overviewRecent() {
      const items = this.overview.recent || []
      return items.slice(0, 3)
    },
    showOverviewWording() {
      return this.wordingNumber(this.overview.wording_match) != null
    },
    overviewWordingText() {
      return `${this.wordingNumber(this.overview.wording_match)}%`
    },
    hasUncertainOnly() {
      const items = this.groupedWeakItems
      return items.length > 0 && items.every((item) => item.uncertain_only)
    },
    groupedWeakItems() {
      const rows = this.weak.items || []
      if (this.weakFilter === 'needs_revision') return rows.filter((item) => item.status === 'needs_practice' || item.persistent)
      if (this.weakFilter === 'improving') return rows.filter((item) => item.status === 'improving')
      return rows
    },
    weakSummary() {
      const rows = this.weak.items || []
      return {
        revisit: rows.length,
        recurring: rows.filter((item) => item.persistent).length,
        improved: (this.weak.resolved || []).length + rows.filter((item) => item.status === 'improving').length,
      }
    },
    chartMax() {
      const buckets = this.overview.chart?.buckets || []
      return Math.max(1, ...buckets.map((bar) => Number(bar.value || 0)))
    },
  },
  watch: {
    downloadModalOpen(open) {
      if (open) {
        this._reportTrigger = document.activeElement
        this.$nextTick(() => this.$refs.reportDialog?.querySelector('select')?.focus())
      } else {
        this.$nextTick(() => { if (this._reportTrigger?.isConnected) this._reportTrigger.focus() })
      }
    },
    refreshToken() {
      this.load()
    },
    initialTab(value) {
      this.applyInitialTab(value)
    },
    'downloadDraft.type'() {
      this.clearReportLockIfAllowed()
    },
    'downloadDraft.format'() {
      this.clearReportLockIfAllowed()
    },
  },
  mounted() {
    this.applyInitialTab(this.initialTab)
    this.windowId = this.windowFromLocation()
    this.bindMobileLayout()
    this.mobileView = this.mobileViewFor(this.initialTab)
    this.load()
    if (typeof window !== 'undefined') window.addEventListener('popstate', this.onMobileProgressPop)
  },
  beforeUnmount() {
    this.mobileMedia?.removeEventListener?.('change', this.syncMobileLayout)
    if (typeof window !== 'undefined') window.removeEventListener('popstate', this.onMobileProgressPop)
  },
  methods: {
    onReportKeydown(event) {
      if (event.key === 'Escape') {
        event.preventDefault()
        this.downloadModalOpen = false
        return
      }
      if (event.key !== 'Tab') return
      const controls = [...this.$refs.reportDialog.querySelectorAll('select, button, a[href], [tabindex="0"]')].filter(el => !el.disabled && el.getClientRects().length)
      const first = controls[0]
      const last = controls[controls.length - 1]
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last?.focus()
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first?.focus()
      }
    },
    setTab(value) {
      this.tab = value
      this.sectionChosen = true
    },
    applyInitialTab(value) {
      const key = String(value || '').trim().toLowerCase()
      this.sectionChosen = Boolean(key) && key !== 'overview'
      this.tab = this.normalizeTab(key || 'overview')
    },
    normalizeTab(value) {
      const key = String(value || 'overview').trim().toLowerCase()
      const map = {
        overview: 'learning',
        memorisation: 'learning',
        revision: 'learning',
        learning: 'learning',
        ai: 'recitation',
        'ai-recite': 'recitation',
        weak: 'recitation',
        'weak-areas': 'recitation',
        recitation: 'recitation',
        achievements: 'insights',
        analytics: 'insights',
        insights: 'insights',
      }
      if (key === 'memorisation') this.learningMode = 'memorisation'
      else if (key === 'revision') this.learningMode = 'revision'
      if (key === 'ai' || key === 'ai-recite') this.recitationMode = 'results'
      else if (key === 'weak' || key === 'weak-areas') this.recitationMode = 'needs_practice'
      return map[key] || 'learning'
    },
    openDownloadReport(preset = null) {
      const requested = preset && typeof preset === 'object' ? preset : {}
      const advanced = this.payload?.access?.analytics === 'advanced' || this.payload?.access?.trends === true
      const allowed = ['basic_analytics', 'advanced_analytics', 'complete_progress']
      const type = allowed.includes(requested.type) ? requested.type : (advanced ? 'advanced_analytics' : 'basic_analytics')
      this.downloadDraft = {
        type,
        range: requested.range || this.windowId || 'month',
        format: type === 'advanced_analytics' ? (requested.format || 'pdf') : 'pdf',
      }
      this.downloadError = ''
      this.downloadLocked = false
      this.downloadModalOpen = true
      this.$emit('download-report')
    },
    reportExportAllowed() {
      const reports = typeof window !== 'undefined' ? window.mutqinEntitlements?.features?.reports : null
      if (!reports || typeof reports !== 'object') return true
      const type = this.downloadDraft?.type
      const format = this.downloadDraft?.format
      if (type === 'basic_analytics') return reports.basic_pdf === true
      if (type === 'advanced_analytics') return format === 'csv' ? reports.csv === true : reports.advanced_pdf === true
      if (type === 'complete_progress') return reports.complete_progress === true
      return true
    },
    showReportUpgrade() {
      this.downloadLocked = true
      this.downloadError = this.t('dashboard.individual_progress.download_report_locked')
      this.requestPremiumUpgrade('report_export')
    },
    clearReportLockIfAllowed() {
      if (!this.downloadLocked || !this.reportExportAllowed()) return
      this.downloadLocked = false
      this.downloadError = ''
    },
    analyticsRangeKey(range) {
      if (range === 'week') return '7'
      if (range === 'all') return 'all'
      return '30'
    },
    async downloadAdvancedPdfWithCharts() {
      try {
        const report = await learningApi.getAdvancedAnalytics({
          range: this.analyticsRangeKey(this.downloadDraft.range),
        })
        if (!report) return false
        const { buildAdvancedAnalyticsView } = await import('../../scripts/advancedAnalytics/buildReportView.js')
        const { exportAdvancedAnalyticsPdf } = await import('../../scripts/advancedAnalytics/exportPdf.js')
        const view = buildAdvancedAnalyticsView(report, this.t.bind(this), { forPrint: true })
        if (!view || view.isEmpty) return false
        await exportAdvancedAnalyticsPdf(view, this.t.bind(this))
        return true
      } catch (_) {
        return false
      }
    },
    async downloadReport() {
      if (this.downloadBusy) return
      this.downloadError = ''
      this.downloadLocked = false
      if (!this.reportExportAllowed()) {
        this.showReportUpgrade()
        return
      }
      this.downloadBusy = true
      try {
        if (this.downloadDraft.type === 'advanced_analytics' && this.downloadDraft.format === 'pdf') {
          const charted = await this.downloadAdvancedPdfWithCharts()
          if (charted) {
            this.downloadModalOpen = false
            return
          }
        }
        const response = await learningApi.exportIndividualReport({ ...this.downloadDraft })
        const blob = await this.normalizeExportBlob(response)
        const disposition = String(response?.headers?.['content-disposition'] || '')
        const matched = disposition.match(/filename=\"?([^\";]+)\"?/i)
        const extension = this.downloadDraft.format === 'csv' ? 'csv' : 'pdf'
        const filename = matched?.[1] || `mutqin-report.${extension}`
        const url = URL.createObjectURL(blob)
        const link = document.createElement('a')
        link.href = url
        link.download = filename
        link.rel = 'noopener'
        document.body.appendChild(link)
        link.click()
        link.remove()
        window.setTimeout(() => URL.revokeObjectURL(url), 1000)
        this.downloadModalOpen = false
      } catch (error) {
        const status = Number(error?.response?.status || 0)
        if (status === 403) {
          this.showReportUpgrade()
        } else {
          this.downloadLocked = false
          this.downloadError = this.t('dashboard.individual_progress.download_report_error')
        }
      } finally {
        this.downloadBusy = false
      }
    },
    async normalizeExportBlob(response) {
      const blob = response?.data instanceof Blob ? response.data : new Blob([response?.data || ''])
      const headerType = String(response?.headers?.['content-type'] || '').toLowerCase()
      const blobType = String(blob.type || '').toLowerCase()
      const type = blobType || headerType
      if (type.includes('json') || (type.includes('text/') && !type.includes('csv'))) {
        let message = ''
        try {
          const body = JSON.parse(await blob.text())
          message = String(body?.message || body?.error || '')
        } catch (_) {
          message = ''
        }
        const error = new Error(message || 'export_failed')
        error.response = response
        throw error
      }
      if (blob.size < 32) {
        const error = new Error('export_empty')
        error.response = response
        throw error
      }
      return blob
    },
    windowFromLocation() {
      if (typeof window === 'undefined') return 'month'
      const value = new URLSearchParams(window.location.search).get('window')
      return value === 'week' || value === 'all' ? value : 'month'
    },
    async setWindow(id) {
      this.windowId = id
      if (typeof window !== 'undefined' && window.history) {
        const url = new URL(window.location.href)
        url.searchParams.set('tab', 'progress')
        url.searchParams.set('window', id)
        window.history.replaceState(window.history.state, '', `${url.pathname}${url.search}${url.hash}`)
      }
      await this.load()
    },
    async load() {
      const requestId = ++this.requestId
      this.loading = true
      this.error = false
      try {
        const payload = await learningApi.getIndividualProgress(this.windowId)
        if (requestId !== this.requestId) return
        this.payload = payload
      } catch (_) {
        if (requestId !== this.requestId) return
        this.error = true
      } finally {
        if (requestId === this.requestId) this.loading = false
      }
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
    kindLabel(kind) {
      if (kind === 'revise') return this.t('dashboard.individual_progress.kind_revise')
      if (kind === 'test') return this.t('dashboard.individual_progress.kind_test')
      return this.t('dashboard.individual_progress.kind_memorise')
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
        no_longer_flagged: 'no_longer_flagged',
      }
      const key = keys[status] || 'needs_practice'
      return this.t(`dashboard.individual_progress.${key}`)
    },
    statusClass(status) {
      if (status === 'recently_revised' || status === 'improving' || status === 'resolved' || status === 'no_longer_flagged') return 'is-recent'
      if (status === 'needs_attention' || status === 'recurring' || status === 'needs_practice') return 'is-attention'
      if (status === 'ready_to_revisit') return 'is-ready'
      return 'is-none'
    },
    trendLabel(direction) {
      if (direction === 'improving') return this.t('dashboard.individual_progress.direction_improving')
      if (direction === 'slipping') return this.t('dashboard.individual_progress.direction_slipping')
      return this.t('dashboard.individual_progress.direction_steady')
    },
    practiceReason(item) {
      const parts = [this.flaggedLabel(item)]
      if (item?.last_identified_at) {
        const when = this.formatWhen(item.last_identified_at)
        if (when) parts.push(when)
      }
      const match = this.wordingNumber(item?.latest_accuracy)
      if (match != null) parts.push(this.t('dashboard.individual_progress.latest_outcome', { n: match }))
      return parts.filter(Boolean).join(' · ')
    },
    surahActionHref(surah) {
      const recent = this.recentBySurahName[surah?.surah_name]
      if (recent?.href) return recent.href
      const range = (surah?.ranges || [])[0]
      if (range) return this.practiceHref('memorise', range)
      return this.memorisation.continue_href || this.memorisation.start_href
    },
    practiceHref(goal, range) {
      const base = String(this.memorisationBase())
      const params = new URLSearchParams({
        goal,
        surah: String(range.surah_number),
        from: String(range.from),
        to: String(range.to || range.from),
        return: 'dashboard',
        return_tab: 'progress',
      })
      return `${base}?${params.toString()}`
    },
    memorisationBase() {
      const href = this.memorisation.start_href || '/memorisation'
      return String(href).split('?')[0] || '/memorisation'
    },
    ayahLine(item) {
      return paintReferenceWords(item?.reference_text || '', item?.words || [], item?.from || 0)
    },
    flaggedLabel(item) {
      return this.pluralCount('dashboard.individual_progress.flagged_count', Number(item?.flagged_checks || 0))
    },
    bindMobileLayout() {
      if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') return
      this.mobileMedia = window.matchMedia('(max-width: 991.98px)')
      this.mobileLayout = this.mobileMedia.matches
      this.mobileMedia.addEventListener('change', this.syncMobileLayout)
    },
    syncMobileLayout() {
      const next = this.mobileMedia?.matches === true
      this.mobileLayout = next
      if (next) this.mobileView = this.sectionChosen ? this.mobileViewFromTab(this.tab) : 'hub'
    },
    mobileViewFor(raw) {
      const key = String(raw || '').trim().toLowerCase()
      if (!key || key === 'overview') return 'hub'
      return this.mobileViewFromTab(this.normalizeTab(key))
    },
    mobileViewFromTab(tab) {
      if (tab === 'learning') return 'learning'
      if (tab === 'recitation') return 'recitation'
      if (tab === 'insights') return 'analytics'
      return 'hub'
    },
    openMobileView(view) {
      const allowed = ['learning', 'recitation', 'analytics']
      if (!allowed.includes(view)) return
      if (view === this.mobileView) return
      this.sectionChosen = true
      this.mobileView = view
      this.tab = view === 'analytics' ? 'insights' : view
      if (typeof window === 'undefined' || !window.history) return
      const historyMethod = window.history.state?.individualProgressDetail ? 'replaceState' : 'pushState'
      window.history[historyMethod]({
        ...(window.history.state || {}),
        studentDashboardPane: 'progress',
        individualProgressDetail: view,
      }, '', window.location.href)
    },
    backMobileView() {
      if (!this.mobileLayout) return
      if (typeof window !== 'undefined' && window.history?.state?.individualProgressDetail) {
        window.history.back()
        return
      }
      this.mobileView = 'hub'
      this.tab = 'learning'
      this.sectionChosen = false
    },
    onMobileProgressPop() {
      if (!this.mobileLayout) return
      const detail = window.history?.state?.individualProgressDetail
      const allowed = ['learning', 'recitation', 'analytics']
      this.mobileView = allowed.includes(detail) ? detail : 'hub'
      this.sectionChosen = this.mobileView !== 'hub'
      this.tab = this.mobileView === 'analytics' ? 'insights' : (this.mobileView === 'hub' ? 'learning' : this.mobileView)
    },
    requestAnalyticsUpgrade() {
      this.requestPremiumUpgrade('advanced_analytics')
    },
    onProgressUpgrade(feature) {
      this.requestPremiumUpgrade(typeof feature === 'string' ? feature : 'advanced_analytics')
    },
    requestPremiumUpgrade(feature) {
      if (typeof window === 'undefined') return
      const aliases = { analytics: 'advanced_analytics', weak_ayah: 'weak_ayah_insights' }
      const resolved = aliases[feature] || feature || 'plan_required'
      const minTier = resolved === 'offline_downloads' || resolved === 'achievements' ? 'premium_plus' : 'premium'
      window.dispatchEvent(new CustomEvent('mutqin:upgrade-required', {
        detail: { feature: resolved, minTier, force: true },
      }))
    },
  },
}
</script>

<style src="../../views/individual-progress.css"></style>
