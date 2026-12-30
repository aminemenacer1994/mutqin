<template>
  <section
    class="progress-workspace"
    :class="{ 'is-section-view': tab !== 'learning' }"
    data-testid="individual-progress-page"
    :aria-busy="loading"
  >
    <nav class="pw-exit" :aria-label="w('back_to_memorisation')">
      <a class="pw-back" :href="memorisationHomeHref" data-testid="progress-back-memorisation">
        <i class="bi bi-chevron-left" aria-hidden="true"></i>
        <span>{{ w('back_to_memorisation') }}</span>
      </a>
      <p v-if="tab !== 'learning'" class="pw-exit__title">{{ activeTabLabel }}</p>
    </nav>
    <header v-if="tab === 'learning'" class="pw-heading pw-heading--export-only">
      <button class="pw-button pw-button--quiet pw-export" type="button" :aria-label="w('export_pdf')" :disabled="downloadBusy || !payload" @click="$emit('download')">
        <i class="bi" :class="downloadBusy ? 'bi-hourglass-split' : 'bi-download'" aria-hidden="true"></i>
        <span class="pw-sr-only">{{ downloadBusy ? t('common.loading') : w('export_pdf') }}</span>
      </button>
    </header>
    <p v-if="downloadError" class="pw-message pw-message--error" role="alert">{{ downloadError }}</p>
    <nav class="pw-navigation" :aria-label="t('dashboard.progress_sections_label')">
      <button v-for="item in tabs" :key="item.id" type="button" :class="{ 'is-selected': tab === item.id }" :aria-current="tab === item.id ? 'page' : undefined" @click="$emit('set-tab', item.id)">
        <i class="bi" :class="item.icon" aria-hidden="true"></i>
        <span>{{ item.label }}</span>
        <span v-if="item.id === 'recitation' && weakItems.length" class="pw-nav-count">{{ formatNumber(weakItems.length) }}</span>
      </button>
      <a v-if="canViewPrivateBeta" class="pw-navigation-link" :href="privateBetaUrl">Beta Analytics</a>
    </nav>
    <div v-if="loading && !payload" class="pw-loading" role="status">
      <span></span>
      <p>{{ t('dashboard.progress_loading') }}</p>
    </div>
    <div v-else-if="error && !payload" class="pw-empty pw-panel" role="alert">
      <i class="bi bi-cloud-slash" aria-hidden="true"></i>
      <h2>{{ t('dashboard.progress_error') }}</h2>
      <button class="pw-button" type="button" @click="$emit('retry')">{{ t('dashboard.retry') }}</button>
    </div>
    <template v-else-if="payload">
      <p v-if="error" class="pw-message pw-message--error" role="alert">{{ t('dashboard.progress_error') }} <button type="button" @click="$emit('retry')">{{ t('dashboard.retry') }}</button>
      </p>
      <div v-if="tab === 'learning'" class="pw-page">
        <section class="pw-summary" :aria-label="p('tab_overview')">
          <header class="pw-summary-heading">
            <h2>{{ p('tab_overview') }}</h2>
            <span><i class="bi bi-clock-history" aria-hidden="true"></i>{{ p('window_all') }}</span>
          </header>
          <dl class="pw-summary-grid">
            <div v-for="metric in learningMetrics" :key="metric.id" class="pw-total">
              <span class="pw-metric-icon" :class="`pw-metric-icon--${metric.tone}`"><i class="bi" :class="metric.icon" aria-hidden="true"></i></span>
              <dt>{{ metric.label }}</dt>
              <dd><strong>{{ formatNumber(metric.value) }}</strong></dd>
            </div>
          </dl>
        </section>
        <section class="pw-retention" :aria-label="w('todays_focus')">
          <div class="pw-retention__stat">
            <span>{{ w('streak') }}</span>
            <strong>{{ formatNumber(retention.streak_days || 0) }}</strong>
          </div>
          <div class="pw-retention__stat">
            <span>{{ w('todays_focus') }}</span>
            <strong>{{ retention.todays_focus?.detail || w('retention_empty') }}</strong>
          </div>
          <div class="pw-retention__stat">
            <span>{{ w('upcoming_review') }}</span>
            <strong>{{ retention.upcoming_review?.label || retention.upcoming_review?.surah_name || '—' }}</strong>
          </div>
          <div class="pw-retention__stat">
            <span>{{ w('incomplete_session') }}</span>
            <strong>{{ retention.incomplete_session?.label || retention.incomplete_session?.surah_name || '—' }}</strong>
          </div>
        </section>
        <nav class="pw-shortcuts" :aria-label="w('next_practice')">
          <a v-if="retention.incomplete_session?.href" class="pw-text-button" :href="retention.incomplete_session.href">{{ w('resume_unfinished') }}</a>
          <a class="pw-text-button" :href="retention.saved_href || '/memorisation?panel=saved'">{{ w('open_saved') }}</a>
          <a class="pw-text-button" :href="retention.ai_recite_href || ai.start_href">{{ w('ai_recite') }}</a>
          <a class="pw-text-button" :href="retention.progressive_hiding_href || '/memorisation?setup=1&technique=blur&goal=memorise'">{{ w('progressive_hiding') }}</a>
          <a class="pw-text-button" :href="retention.hifz_plan_href || '/memorisation?panel=hifz'">{{ w('hifz_plan') }}</a>
        </nav>
        <section class="pw-hero" :aria-label="w('next_practice')">
          <div class="pw-hero__main">
            <span class="pw-hero__eyebrow">
              <i class="bi bi-bookmark-check" aria-hidden="true"></i>{{ w('next_practice') }}</span>
            <h2>{{ resumePassage?.label || p('empty_memorise') }}</h2>
            <p>{{ resumePassage ? p('memorisation_hint') : w('start_hint') }}</p>
          </div>
          <div class="pw-hero__actions">
              <a class="pw-button pw-button--light" :href="memorisation.continue_href || memorisation.start_href">{{ resumePassage ? w('continue_practice') : p('empty_memorise') }}<i class="bi bi-arrow-right" aria-hidden="true"></i>
              </a>
              <a class="pw-hero__link" :href="memorisation.start_href">{{ w('choose_passage') }}</a>
          </div>
        </section>
        <div class="pw-learning-grid">
          <section class="pw-panel pw-library">
            <header class="pw-panel-heading">
              <div>
                <h2>
                  <i class="bi bi-journal-bookmark" aria-hidden="true"></i>
                  <span>{{ w('your_surahs') }}</span>
                </h2>
                <p>{{ w('library_count', { n: formatNumber(surahs.length) }) }}</p>
              </div>
              <a class="pw-icon-button" :href="memorisation.start_href" :aria-label="w('choose_passage')">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
              </a>
            </header>
            <div class="pw-library-controls">
              <label class="pw-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input v-model="surahQuery" type="search" :placeholder="w('search_surahs')" :aria-label="w('search_surahs')" />
              </label>
              <div class="pw-filters" role="group" :aria-label="w('filter_surahs')">
                <button
                  v-for="filter in libraryFilters"
                  :key="filter.id"
                  type="button"
                  :class="{ 'is-selected': libraryFilter === filter.id }"
                  :aria-pressed="libraryFilter === filter.id"
                  @click="libraryFilter = filter.id"
                >
                  {{ filter.label }}
                  <span>{{ formatNumber(filter.count) }}</span>
                </button>
              </div>
            </div>
            <ul v-if="filteredSurahs.length" class="pw-surahs">
              <li v-for="surah in filteredSurahs" :key="surah.surah_number" class="pw-surah">
                <span class="pw-surah__number">{{ String(surah.surah_number).padStart(2, '0') }}</span>
                <div class="pw-surah__name">
                  <div class="pw-surah__titles">
                    <strong>{{ surah.surah_name }}</strong>
                    <span class="pw-surah__arabic" lang="ar" dir="rtl">{{ surah.surah_name_ar }}</span>
                  </div>
                  <span>{{ w('ayah_count', { done: formatNumber(surah.memorised || 0), total: surah.total ? formatNumber(surah.total) : '—' }) }}</span>
                  <span class="pw-surah__track" aria-hidden="true"><span :style="{ width: `${surahPercent(surah)}%` }"></span></span>
                </div>
                <span class="pw-badge" :class="progressClass(surah)">
                  <i v-if="isComplete(surah)" class="bi bi-check2" aria-hidden="true"></i>{{ isComplete(surah) ? w('complete') : wording(surahPercent(surah)) }}</span>
                <a class="pw-row-action" :href="surahHref(surah)" :aria-label="`${p('practise_range')} ${surah.surah_name}`">{{ p('practise_range') }}<i class="bi bi-arrow-right" aria-hidden="true"></i>
                </a>
              </li>
            </ul>
            <div v-else class="pw-empty">
              <i class="bi bi-search" aria-hidden="true"></i>
              <h3>{{ surahs.length ? w('no_matches') : w('library_empty') }}</h3>
              <button v-if="surahs.length" class="pw-text-button" type="button" @click="surahQuery = ''; libraryFilter = 'all'">{{ w('clear_filters') }}</button>
              <a v-else class="pw-button" :href="memorisation.start_href">{{ p('empty_memorise') }}</a>
            </div>
            <footer v-if="surahs.length" class="pw-panel-note">
              <i class="bi bi-info-circle" aria-hidden="true"></i>{{ p('learning_totals_hint') }}</footer>
          </section>
          <aside class="pw-learning-side">
            <section class="pw-panel pw-revision">
              <header class="pw-panel-heading">
                <div>
                  <h2>
                    <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                    <span>{{ p('recommendations') }}</span>
                  </h2>
                  <p>{{ w('revision_hint') }}</p>
                </div>
                <span class="pw-count">{{ formatNumber(revisionQueue.length) }}</span>
              </header>
              <ol v-if="revisionQueue.length" class="pw-queue">
                <li v-for="(item, index) in revisionQueue.slice(0, showAllRevision ? revisionQueue.length : 3)" :key="`${item.surah_number}-${item.from}-${index}`">
                  <span class="pw-queue__index">{{ formatNumber(index + 1) }}</span>
                  <div>
                    <strong>{{ item.label }}</strong>
                    <span>{{ revisionReason(item) }}</span>
                  </div>
                  <a class="pw-icon-button" :href="item.href || revision.start_href" :aria-label="`${p('revise')} ${item.label}`">
                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                  </a>
                </li>
              </ol>
              <div v-else class="pw-empty pw-empty--small">
                <p>{{ p('recommendations_empty') }}</p>
                <a class="pw-row-action" :href="revision.start_href">{{ p('revise') }}<i class="bi bi-arrow-right" aria-hidden="true"></i>
                </a>
              </div>
              <button v-if="revisionQueue.length > 3" type="button" class="pw-panel-link" :aria-expanded="showAllRevision" @click="showAllRevision = !showAllRevision">{{ showAllRevision ? w('show_less') : w('view_all') }}<i class="bi" :class="showAllRevision ? 'bi-chevron-up' : 'bi-chevron-down'" aria-hidden="true"></i>
              </button>
            </section>
            <section class="pw-panel pw-recent">
              <header class="pw-panel-heading">
                <h2>
                  <i class="bi bi-clock-history" aria-hidden="true"></i>
                  <span>{{ p('recent_title') }}</span>
                </h2>
              </header>
              <ul v-if="history.length" class="pw-timeline">
                <li v-for="(item, index) in history.slice(0, showAllHistory ? history.length : 3)" :key="`${item.kind}-${item.at}-${index}`">
                  <span class="pw-timeline__dot" :class="{ 'pw-timeline__dot--revision': item.kind === 'revise' }">
                  </span>
                  <div>
                    <strong>{{ item.label }}</strong>
                    <span>{{ p(item.kind === 'revise' ? 'kind_revise' : 'kind_memorise') }} · {{ formatDate(item.at) }}</span>
                  </div>
                  <a v-if="item.href" class="pw-icon-button" :href="item.href" :aria-label="`${p('practise_range')} ${item.label}`">
                    <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
                  </a>
                </li>
              </ul>
              <p v-else class="pw-empty">{{ p('recent_empty') }}</p>
              <button v-if="history.length > 3" type="button" class="pw-panel-link" :aria-expanded="showAllHistory" @click="showAllHistory = !showAllHistory">{{ showAllHistory ? w('show_less') : w('view_all') }}<i class="bi" :class="showAllHistory ? 'bi-chevron-up' : 'bi-chevron-down'" aria-hidden="true"></i>
              </button>
            </section>
          </aside>
        </div>
      </div>
      <div v-else-if="tab === 'recitation'" class="pw-page">
        <section class="pw-panel pw-focus">
          <header class="pw-section-intro">
            <div>
              <span class="pw-kicker">{{ p('tab_recitation') }}</span>
              <h2>{{ w('focus_title') }}</h2>
              <p>{{ w('focus_hint') }}</p>
            </div>
            <a class="pw-button" :href="ai.start_href">
              <i class="bi bi-mic" aria-hidden="true"></i>{{ w('start_check') }}</a>
          </header>
          <p v-if="weakLocked" class="pw-empty">{{ p('weak_locked') }} <a class="pw-text-button" href="/pricing">{{ t('dashboard.advanced_analytics.upgrade_cta') }}</a></p>
          <template v-else>
          <div class="pw-focus-metrics" role="group" :aria-label="p('weak_ayahs_filter')">
            <button v-for="filter in focusFilters" :key="filter.id" type="button" :class="['pw-focus-metric', `pw-focus-metric--${filter.tone}`, { 'is-selected': focusFilter === filter.id }]" :aria-pressed="focusFilter === filter.id" @click="focusFilter = filter.id">
              <i class="bi" :class="filter.icon" aria-hidden="true"></i>
              <strong>{{ formatNumber(filter.count) }}</strong>
              <span>{{ filter.label }}</span>
            </button>
          </div>
          <div class="pw-list-heading">
            <h3>{{ focusFilters.find(f => f.id === focusFilter)?.label }}</h3>
            <span>{{ w('ayahs_count', { n: filteredFocus.length }) }}</span>
          </div>
          <ul v-if="filteredFocus.length" class="pw-focus-list">
            <li v-for="(item, index) in filteredFocus" :key="`${item.surah_number}-${item.from}-${index}`">
              <div class="pw-focus-row">
                <span class="pw-focus-row__mark" :class="{ 'is-improved': isImproved(item) }">
                  <i class="bi" :class="isImproved(item) ? 'bi-check2' : 'bi-crosshair'" aria-hidden="true"></i>
                </span>
                <div class="pw-focus-row__copy">
                  <strong>{{ item.label }}</strong>
                  <span>{{ isImproved(item) ? p('status_resolved') : pluralCount('dashboard.individual_progress.flagged_count', Number(item.flagged_checks || 0)) }}<template v-if="item.last_identified_at"> · {{ formatDate(item.last_identified_at) }}</template>
                  </span>
                </div>
                <a class="pw-button pw-button--soft" :href="item.href_revise || revision.start_href">{{ p('practise_range') }}<i class="bi bi-arrow-right" aria-hidden="true"></i>
                </a>
              </div>
              <details v-if="item.attempt_id || ayahText(item)" class="pw-focus-detail">
                <summary>{{ p('view_results') }}<i class="bi bi-chevron-down" aria-hidden="true"></i>
                </summary>
                <p v-if="ayahText(item)" class="pw-ayah" lang="ar" dir="rtl">{{ ayahText(item) }}</p>
                <div class="pw-detail-actions">
                  <button v-if="item.attempt_id" type="button" class="pw-text-button" @click="$emit('open-attempt', item.attempt_id)">{{ w('open_check') }}<i class="bi bi-arrow-up-right" aria-hidden="true"></i>
                  </button>
                </div>
              </details>
            </li>
          </ul>
          <div v-else class="pw-empty">
            <i class="bi bi-check2-circle" aria-hidden="true"></i>
            <h3>{{ focusFilter === 'all' ? w('focus_empty') : w('no_matches') }}</h3>
            <p>{{ focusFilter === 'all' ? p('weak_prompt') : w('filter_empty') }}</p>
            <button v-if="focusFilter !== 'all'" type="button" class="pw-text-button" @click="focusFilter = 'all'">{{ w('clear_filters') }}</button>
          </div>
          </template>
          <footer class="pw-panel-note">
            <i class="bi bi-info-circle" aria-hidden="true"></i>{{ t('memorisation.amd.disclaimerShort') }}</footer>
        </section>
      </div>
      <div v-else class="pw-page">
        <section class="pw-panel pw-insights">
          <header class="pw-section-intro">
            <div>
              <span class="pw-kicker">{{ p('tab_insights') }}</span>
              <h2>{{ w('insights_title') }}</h2>
              <p>{{ w('insights_hint') }}</p>
            </div>
            <div class="pw-period" role="group" :aria-label="p('window_label')">
              <button v-for="item in periods" :key="item.id" type="button" :class="{ 'is-selected': windowId === item.id }" :aria-pressed="windowId === item.id" @click="$emit('set-window', item.id)">{{ item.label }}</button>
            </div>
          </header>
          <div class="pw-insight-metrics">
            <div>
              <span class="pw-metric-icon">
                <i class="bi bi-book" aria-hidden="true"></i>
              </span>
              <strong>{{ formatNumber(overview.memorised || 0) }}</strong>
              <span>{{ w('memorised_ayahs') }}</span>
            </div>
            <div>
              <span class="pw-metric-icon pw-metric-icon--green">
                <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
              </span>
              <strong>{{ formatNumber(overview.revised || 0) }}</strong>
              <span>{{ p('ayahs_revised') }}</span>
            </div>
            <div>
              <span class="pw-metric-icon pw-metric-icon--blue">
                <i class="bi bi-soundwave" aria-hidden="true"></i>
              </span>
              <strong>{{ wording(overview.wording_match) }}</strong>
              <span>{{ overview.wording_match_kind === 'average' ? p('wording_average') : p('latest_score') }}</span>
            </div>
          </div>
          <div class="pw-insights-body" :class="{ 'is-refreshing': loading }">
            <ProgressAnalyticsCharts v-if="hasAdvanced" :advanced="true" :window-id="windowId" :practice-label="p('chart_title')" />
            <section v-else class="pw-basic-chart">
              <h3>{{ p('chart_title') }}</h3>
              <p class="pw-empty">{{ p('analytics_advanced_locked') }}</p>
              <a class="pw-text-button" href="/pricing">{{ t('dashboard.advanced_analytics.upgrade_cta') }}</a>
            </section>
          </div>
          <footer class="pw-panel-note">
            <i class="bi bi-info-circle" aria-hidden="true"></i>{{ w('insights_note') }}</footer>
        </section>
        <section class="pw-panel pw-checks">
          <header class="pw-panel-heading">
            <div>
              <h2>
                <i class="bi bi-mic" aria-hidden="true"></i>{{ p('results') }}</h2>
              <p>{{ w('checks_hint') }}</p>
            </div>
            <a class="pw-row-action" :href="ai.start_href">{{ w('start_check') }}<i class="bi bi-arrow-right" aria-hidden="true"></i>
            </a>
          </header>
          <div class="pw-history-filters">
            <label>
              <span>{{ t('dashboard.activity_filter_surah') }}</span>
              <input
                type="number"
                min="1"
                max="114"
                inputmode="numeric"
                :value="historySurah"
                :aria-label="t('dashboard.activity_filter_surah')"
                @change="setHistorySurah($event.target.value)"
              >
            </label>
            <label>
              <span>{{ t('dashboard.activity_from') }}</span>
              <input
                type="date"
                :value="historyFrom"
                :aria-label="t('dashboard.activity_from')"
                @change="setHistoryFrom($event.target.value)"
              >
            </label>
            <label>
              <span>{{ t('dashboard.activity_to') }}</span>
              <input
                type="date"
                :value="historyTo"
                :aria-label="t('dashboard.activity_to')"
                @change="setHistoryTo($event.target.value)"
              >
            </label>
          </div>
          <p v-if="historyLoading" class="pw-empty" role="status">{{ t('dashboard.loading') }}</p>
          <div v-else-if="historyError" class="pw-empty" role="alert">
            <p>{{ t('dashboard.progress_error') }}</p>
            <button class="pw-text-button" type="button" @click="loadAssessmentHistory">{{ t('dashboard.retry') }}</button>
          </div>
          <ul v-else-if="assessmentHistory.length" class="pw-check-list">
            <li v-for="item in assessmentHistory" :key="item.id">
              <span class="pw-score" :class="scoreClass({ scored: item.accuracy != null, accuracy: item.accuracy })">{{ item.accuracy != null ? wording(item.accuracy) : '—' }}</span>
              <div>
                <strong>{{ assessmentLabel(item) }}</strong>
                <span>{{ formatDate(item.created_at || item.completed_at) }}</span>
              </div>
              <button class="pw-row-action" type="button" @click="openHistoryItem(item)">{{ p('view_results') }}<i class="bi bi-arrow-up-right" aria-hidden="true"></i>
              </button>
            </li>
          </ul>
          <div v-else class="pw-empty">
            <p>{{ historyFiltersActive ? w('filter_empty') : p('empty_ai_body') }}</p>
          </div>
          <div v-if="historyLastPage > 1" class="pw-history-pager">
            <button class="pw-text-button" type="button" :disabled="historyPage <= 1 || historyLoading" @click="setHistoryPage(historyPage - 1)">{{ t('memorisation.player.previous') }}</button>
            <span>{{ w('history_page', { page: historyPage, pages: historyLastPage }) }}</span>
            <button class="pw-text-button" type="button" :disabled="historyPage >= historyLastPage || historyLoading" @click="setHistoryPage(historyPage + 1)">{{ t('memorisation.player.next') }}</button>
          </div>
        </section>
      </div>
    </template>
  </section>
</template>

<script>
import ProgressAnalyticsCharts from './ProgressAnalyticsCharts.vue'
import { groupWeakItems } from '../../scripts/dashboard/individualWeakAreas.js'
import { learningApi } from '../../scripts/api/learning.js'
import { i18nMixin } from '../../mixins/i18nMixin'

export default {
  name: 'ProgressWorkspace',
  components: { ProgressAnalyticsCharts },
  mixins: [i18nMixin],
  props: {
    payload: { type: Object, default: null },
    tab: { type: String, default: 'learning' },
    windowId: { type: String, default: 'month' },
    loading: Boolean, error: Boolean, downloadBusy: Boolean,
    downloadError: { type: String, default: '' },
    privateBetaUrl: { type: String, default: '/admin/teacher-beta' },
    canViewPrivateBeta: Boolean,
  },
  emits: ['set-tab', 'set-window', 'retry', 'download', 'open-attempt', 'open-assessment'],
  data() {
    return {
      surahQuery: '',
      libraryFilter: 'all',
      focusFilter: 'all',
      showAllHistory: false,
      showAllRevision: false,
      showAllChecks: false,
      historySurah: '',
      historyFrom: '',
      historyTo: '',
      historyPage: 1,
      historyLastPage: 1,
      historyLoading: false,
      historyError: false,
      historyRequest: 0,
      assessmentHistory: [],
    }
  },
  watch: {
    tab: {
      immediate: true,
      handler(value) {
        if (value === 'insights') this.loadAssessmentHistory()
      },
    },
  },
  computed: {
    memorisation() { return this.payload?.memorisation || {} },
    revision() { return this.payload?.revision || {} },
    ai() { return this.payload?.ai || {} },
    overview() { return this.payload?.overview || {} },
    retention() { return this.payload?.retention || {} },
    surahs() { return this.memorisation.surahs || [] },
    completedSurahs() { return this.surahs.filter(this.isComplete).length },
    numberFormatter() { return new Intl.NumberFormat(this.formatterLocale || undefined, { maximumFractionDigits: 0 }) },
    percentFormatter() { return new Intl.NumberFormat(this.formatterLocale || undefined, { style: 'percent', maximumFractionDigits: 0 }) },
    learningMetrics() {
      return [
        { id: 'memorised', label: this.w('memorised_ayahs'), value: this.memorisation.confirmed || 0, icon: 'bi-book', tone: 'green' },
        { id: 'completed', label: this.w('completed_surahs'), value: this.completedSurahs, icon: 'bi-check2-circle', tone: 'amber' },
        { id: 'revised', label: this.p('ayahs_revised'), value: this.revision.unique_ayahs || 0, icon: 'bi-arrow-repeat', tone: 'blue' },
      ]
    },
    resumePassage() { return this.memorisation.unfinished?.[0] || this.memorisation.recent?.[0] || null },
    tabs() { return [{ id: 'learning', icon: 'bi-journal-bookmark', label: this.p('tab_learning') }, { id: 'recitation', icon: 'bi-crosshair', label: this.p('tab_recitation') }, { id: 'insights', icon: 'bi-bar-chart-line', label: this.p('tab_insights') }] },
    activeTabLabel() { return this.tabs.find(item => item.id === this.tab)?.label || this.p('tab_learning') },
    memorisationHomeHref() {
      const resume = String(this.memorisation.continue_href || '').trim()
      if (resume && !/[?&]setup=1(?:&|$)/.test(resume)) return resume
      return String(this.memorisation.start_href || '/memorisation').split('?')[0]
    },
    periods() { return ['week', 'month', 'all'].map(id => ({ id, label: this.p(`window_${id}`) })) },
    libraryFilters() { return [{ id: 'all', label: this.p('weak_filter_all'), count: this.surahs.length }, { id: 'progress', label: this.w('in_progress'), count: this.surahs.length - this.completedSurahs }, { id: 'complete', label: this.w('complete'), count: this.completedSurahs }] },
    filteredSurahs() {
      const query = this.normalise(this.surahQuery)
      return this.surahs.filter(surah => {
        const state = this.libraryFilter === 'all' || (this.libraryFilter === 'complete' ? this.isComplete(surah) : !this.isComplete(surah))
        return state && this.normalise(`${surah.surah_number} ${surah.surah_name} ${surah.surah_name_ar}`).includes(query)
      })
    },
    revisionQueue() { return this.revision.recommendations?.length ? this.revision.recommendations : (this.revision.ranges || []) },
    history() { return [...(this.memorisation.recent || []).map(row => ({ ...row, kind: 'memorise' })), ...(this.revision.history || []).map(row => ({ ...row, kind: 'revise' }))].sort((a, b) => (Date.parse(b.at) || 0) - (Date.parse(a.at) || 0)) },
    weakItems() { return groupWeakItems(this.payload?.weak?.items || []) },
    improvedItems() { return groupWeakItems([...(this.payload?.weak?.resolved || []).map(item => ({ ...item, status: 'resolved' })), ...this.weakItems.filter(this.isImproved)]) },
    recurringItems() { return this.weakItems.filter(item => item.persistent || Number(item.flagged_checks) >= 2) },
    focusFilters() { return [{ id: 'all', count: this.weakItems.length, label: this.p('weak_ayahs_revisit'), icon: 'bi-crosshair', tone: 'amber' }, { id: 'recurring', count: this.recurringItems.length, label: this.p('weak_ayahs_recurring'), icon: 'bi-arrow-repeat', tone: 'rose' }, { id: 'improved', count: this.improvedItems.length, label: this.p('weak_ayahs_improved'), icon: 'bi-check2-circle', tone: 'green' }] },
    filteredFocus() { return this.focusFilter === 'improved' ? this.improvedItems : this.focusFilter === 'recurring' ? this.recurringItems : this.weakItems },
    hasAdvanced() { return this.payload?.access?.analytics === 'advanced' || this.payload?.access?.trends === true },
    weakLocked() { return this.payload?.weak?.mode === 'locked' || this.payload?.access?.weak_area_analysis === false },
    historyFiltersActive() { return Boolean(this.historySurah || this.historyFrom || this.historyTo) },
  },
  methods: {
    async loadAssessmentHistory() {
      const requestId = ++this.historyRequest
      this.historyLoading = true
      this.historyError = false
      try {
        const page = await learningApi.getAssessmentHistory({
          per_page: 10,
          page: this.historyPage,
          surah_number: this.historySurah || undefined,
          from: this.historyFrom || undefined,
          to: this.historyTo || undefined,
        })
        if (requestId !== this.historyRequest) return
        this.assessmentHistory = Array.isArray(page?.data) ? page.data : []
        this.historyLastPage = Math.max(1, Number(page?.last_page) || 1)
        this.historyPage = Math.max(1, Number(page?.current_page) || this.historyPage)
      } catch (_) {
        if (requestId !== this.historyRequest) return
        this.historyError = true
        this.assessmentHistory = []
      } finally {
        if (requestId === this.historyRequest) this.historyLoading = false
      }
    },
    setHistorySurah(value) {
      const surah = Number(value)
      this.historySurah = Number.isInteger(surah) && surah >= 1 && surah <= 114 ? String(surah) : ''
      this.historyPage = 1
      this.loadAssessmentHistory()
    },
    setHistoryFrom(value) {
      this.historyFrom = String(value || '')
      this.historyPage = 1
      this.loadAssessmentHistory()
    },
    setHistoryTo(value) {
      this.historyTo = String(value || '')
      this.historyPage = 1
      this.loadAssessmentHistory()
    },
    setHistoryPage(page) {
      this.historyPage = Math.max(1, Number(page) || 1)
      this.loadAssessmentHistory()
    },
    assessmentLabel(item) {
      const surah = item?.surah_name || (item?.surah_number ? `${this.t('dashboard.activity_filter_surah')} ${item.surah_number}` : this.p('results'))
      const start = Number(item?.start_ayah || 0)
      const end = Number(item?.end_ayah || start)
      return start > 0 ? `${surah} · ${start}${end > start ? `–${end}` : ''}` : surah
    },
    openHistoryItem(item) {
      const attemptId = Number(item?.attempt_id || 0)
      if (attemptId > 0) {
        this.$emit('open-attempt', attemptId)
        return
      }
      const assessmentId = Number(item?.id || 0)
      if (assessmentId > 0) this.$emit('open-assessment', assessmentId)
    },
    p(key, params) { return this.t(`dashboard.individual_progress.${key}`, params) },
    w(key, params) { return this.t(`dashboard.individual_progress.workspace.${key}`, params) },
    normalise(value) { return String(value || '').normalize('NFD').replace(/[\u0300-\u036f\u064B-\u065F\u0670]/g, '').toLocaleLowerCase().trim() },
    formatNumber(value) { return this.numberFormatter.format(Number(value) || 0) },
    surahPercent(surah) { return this.isComplete(surah) ? 100 : Math.min(100, Math.max(0, Number(surah.percent) || 0)) },
    progressClass(surah) { return this.isComplete(surah) ? 'pw-badge--green' : 'pw-badge--neutral' },
    isComplete(surah) { return Number(surah.total) > 0 && Number(surah.memorised) >= Number(surah.total) },
    isImproved(item) { return ['improving', 'recently_improved', 'resolved', 'no_longer_flagged'].includes(item.status) },
    ayahText(item) { return String(item.reference_text || '').trim() },
    wording(value) { return value === null || value === undefined || value === '' || !Number.isFinite(Number(value)) ? '—' : this.percentFormatter.format(Number(value) / 100) },
    scoreClass(item) { if (!item.scored || item.accuracy == null) return ''; return Number(item.accuracy) >= 85 ? 'is-high' : Number(item.accuracy) >= 60 ? 'is-medium' : 'is-low' },
    formatDate(value) { const date = new Date(value); return !value || Number.isNaN(date.getTime()) ? '—' : date.toLocaleDateString(this.formatterLocale || undefined, { day: 'numeric', month: 'short' }) },
    revisionReason(item) { return item.last_revised_at ? this.p('last_revised', { date: this.formatDate(item.last_revised_at) }) : this.p(item.status === 'needs_attention' ? 'status_attention' : 'never_revised') },
    surahHref(surah) {
      const range = surah.ranges?.[0]
      const params = new URLSearchParams({ goal: 'memorise', surah: String(surah.surah_number), from: String(range?.from || 1), to: String(range?.to || range?.from || 1), return: 'dashboard', return_tab: 'progress' })
      return `${String(this.memorisation.start_href || '/memorisation').split('?')[0]}?${params}`
    },
  },
}
</script>
<style src="../../views/progress-workspace.css"></style>
