<template>
  <main
    id="mainContent"
    class="admin-console"
    :class="{ 'has-bulkbar': selectedIds.length > 0 || selectedFeedbackIds.length > 0 }"
    tabindex="-1"
    @keydown="onConsoleKeydown"
  >
    <div class="admin-console__shell">
      <div v-if="bootLoading" class="admin-console__state" role="status">
        <div class="admin-spinner" aria-hidden="true"></div>
        <span>{{ t('admin.loading') }}</span>
      </div>

      <NetworkFallback
        v-else-if="bootError"
        class="admin-console__state admin-console__state--error"
        page
        :kind="failureKind"
        home-href="/"
        @retry="boot(true)"
      />

      <NetworkFallback
        v-else-if="!data"
        class="admin-console__state"
        page
        kind="failure"
        :title="t('common.status.shellLoadFailedTitle')"
        :description="t('common.status.shellLoadFailedDesc')"
        home-href="/"
        @retry="boot(true)"
      />

      <template v-else>
        <header class="admin-console__top admin-reveal" style="--admin-delay: 0ms">
          <div class="admin-console__brand">
            <p class="admin-eyebrow">
              <i class="bi bi-speedometer2" aria-hidden="true"></i>
              {{ t('admin.eyebrow') }}
            </p>
            <h1>{{ t('admin.greeting', { name: greetingName }) }}</h1>
            <div class="admin-rule" aria-hidden="true"></div>
            <p class="admin-supporting">{{ t('admin.supporting_message') }}</p>
          </div>
          <div class="admin-console__top-actions">
            <nav class="admin-console__analytics-tabs" aria-label="Admin analytics">
              <a class="admin-btn admin-btn--ghost admin-btn--sm" href="/admin/beta-teachers">Beta teachers</a>
              <a class="admin-btn admin-btn--ghost admin-btn--sm" :href="growthUrl">Growth</a>
              <a v-if="canViewPrivateBeta && privateBetaUrl" class="admin-btn admin-btn--ghost admin-btn--sm" :href="privateBetaUrl">Beta Analytics</a>
            </nav>
            <div class="admin-range" role="group" :aria-label="t('admin.days_range')">
              <button
                type="button"
                class="admin-btn admin-btn--ghost admin-btn--sm"
                :class="{ 'is-active': chartDays === 7 }"
                @click="setChartDays(7)"
              >
                {{ t('admin.days_7') }}
              </button>
              <button
                type="button"
                class="admin-btn admin-btn--ghost admin-btn--sm"
                :class="{ 'is-active': chartDays === 30 }"
                @click="setChartDays(30)"
              >
                {{ t('admin.days_30') }}
              </button>
            </div>
            <DashIconButton
              :label="t('admin.refresh')"
              :disabled="refreshing"
              button-class="admin-icon-btn"
              @click="refreshAll"
            >
              <i class="bi bi-arrow-clockwise" :class="{ 'is-spinning': refreshing }" aria-hidden="true"></i>
            </DashIconButton>
          </div>
          <div class="admin-kpis" :aria-label="t('admin.snapshot_title')">
            <AccessibleTooltip
              v-for="(metric, index) in snapshotCards"
              :key="metric.key"
              :text="metric.tooltip || ''"
              :disabled="!metric.tooltip"
            >
            <button
              type="button"
              class="admin-kpi admin-reveal"
              :class="metric.toneClass"
              :style="{ '--admin-delay': `${60 + index * 40}ms` }"
              :aria-label="adminKpiAriaLabel(metric)"
              @click="onKpiClick(metric)"
            >
              <span class="admin-kpi__icon" aria-hidden="true">
                <i :class="metric.icon" aria-hidden="true"></i>
              </span>
              <span class="admin-kpi__label">{{ metric.label }}</span>
              <strong class="admin-kpi__value">{{ metric.value == null ? '—' : metric.value }}</strong>
              <span v-if="metric.error" class="admin-kpi__error">{{ metric.errorMessage || t('admin.retry') }}</span>
              <em v-if="metric.trendLabel" class="admin-kpi__trend" :data-dir="metric.trendDir || 'flat'">
                <i
                  v-if="metric.trendDir === 'up' || metric.trendDir === 'down'"
                  class="bi"
                  :class="metric.trendDir === 'up' ? 'bi-arrow-up-short' : 'bi-arrow-down-short'"
                  aria-hidden="true"
                ></i>
                {{ metric.trendLabel }}
              </em>
            </button>
            </AccessibleTooltip>
          </div>
          <p v-if="waitingStorageMismatchMessage" class="admin-banner admin-banner--warn" role="alert">
            {{ waitingStorageMismatchMessage }}
          </p>
          <section class="admin-subscriptions" :aria-label="t('admin.subscription_overview')">
            <header class="admin-subscriptions__head">
              <h2>{{ t('admin.subscription_overview') }}</h2>
              <p>{{ t('admin.subscription_overview_hint') }}</p>
            </header>
            <p v-if="subscriptionOverviewError" class="admin-empty" role="alert">{{ t('admin.subscription_overview_error') }}</p>
            <div v-else class="admin-subscriptions__grid">
              <article v-for="card in subscriptionCards" :key="card.key" class="admin-subscriptions__card">
                <span>{{ card.label }}</span>
                <strong>{{ card.value }}</strong>
              </article>
            </div>
          </section>
        </header>

        <!-- DIRECTORY -->
        <section ref="usersSection" class="admin-users admin-reveal" style="--admin-delay: 120ms" :aria-label="directoryHeading.title">
          <header class="admin-users__header">
            <div class="admin-users__title-block">
              <p class="admin-eyebrow">{{ directoryHeading.kicker }}</p>
              <div class="admin-users__title-row">
                <span class="admin-users__title-icon" aria-hidden="true">
                  <i class="bi" :class="directoryHeading.icon" aria-hidden="true"></i>
                </span>
                <h2 class="admin-users__title">{{ directoryHeading.title }}</h2>
                <span class="admin-users__count">{{ directoryHeading.count }}</span>
              </div>
              <p class="admin-users__subtitle">{{ directoryHeading.subtitle }}</p>
              <div class="admin-directory-tabs" role="tablist" :aria-label="t('admin.directory_tabs')">
                <button
                  type="button"
                  role="tab"
                  class="admin-directory-tab"
                  :class="{ 'is-active': directoryTab === 'learners' }"
                  :aria-selected="directoryTab === 'learners' ? 'true' : 'false'"
                  @click="setDirectoryTab('learners')"
                >
                  {{ t('admin.tab_learners') }}
                </button>
                <button
                  type="button"
                  role="tab"
                  class="admin-directory-tab"
                  :class="{ 'is-active': directoryTab === 'feedback' }"
                  :aria-selected="directoryTab === 'feedback' ? 'true' : 'false'"
                  @click="setDirectoryTab('feedback')"
                >
                  {{ t('admin.tab_feedback') }}
                  <span v-if="feedbackOpenCount > 0" class="admin-directory-tab__badge">{{ feedbackOpenCount }}</span>
                </button>
                <button
                  type="button"
                  role="tab"
                  class="admin-directory-tab"
                  :class="{ 'is-active': directoryTab === 'waiting' }"
                  :aria-selected="directoryTab === 'waiting' ? 'true' : 'false'"
                  @click="setDirectoryTab('waiting')"
                >
                  {{ t('admin.tab_waiting_list') }}
                  <span v-if="waitingArchivedSnapshot > 0" class="admin-directory-tab__badge">{{ waitingArchivedSnapshot }}</span>
                </button>
              </div>
            </div>
            <div v-if="directoryTab === 'learners'" class="admin-users__actions mobile-actions">
              <button type="button" class="admin-btn admin-btn--primary admin-users__action" @click="openCreateModal">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                <span>{{ t('admin.add_user') }}</span>
              </button>
              <button type="button" class="admin-btn admin-btn--ghost admin-users__action" @click="exportVisibleUsersCsv">
                <i class="bi bi-download" aria-hidden="true"></i>
                <span>{{ t('admin.export_csv') }}</span>
              </button>
            </div>
          </header>

          <template v-if="directoryTab === 'learners'">
          <div class="admin-toolbar">
            <div class="admin-toolbar__row">
              <div class="admin-toolbar__search-wrap">
                <i class="bi bi-search admin-toolbar__search-icon" aria-hidden="true"></i>
                <input
                  ref="searchInput"
                  v-model.trim="filters.q"
                  type="search"
                  class="admin-toolbar__search"
                  :placeholder="t('admin.users_search')"
                  @input="onSearchInput"
                >
              </div>
              <div class="admin-toolbar__controls">
                <select
                  v-model="filters.plan"
                  class="admin-toolbar__select"
                  :aria-label="t('admin.filter_plan')"
                  @change="onFilterChange"
                >
                  <option value="">{{ t('admin.filter_plan_all') }}</option>
                  <option value="free">{{ t('admin.tier_free') }}</option>
                  <option value="premium">{{ t('admin.tier_premium') }}</option>
                  <option value="pro">{{ t('admin.tier_premium_plus') }}</option>
                  <option value="trial">{{ t('admin.sub_trialing') }}</option>
                  <option value="complimentary">{{ t('admin.subscription_complimentary') }}</option>
                  <option value="cancelled">{{ t('admin.sub_canceled') }}</option>
                  <option value="past_due">{{ t('admin.sub_past_due') }}</option>
                </select>
                <select
                  v-model="filters.account"
                  class="admin-toolbar__select"
                  :aria-label="t('admin.filter_account')"
                  @change="onFilterChange"
                >
                  <option value="all">{{ t('admin.filter_account_all') }}</option>
                  <option value="active">{{ t('admin.filter_account_active') }}</option>
                  <option value="deleted">{{ t('admin.filter_account_deleted') }}</option>
                </select>
                <select
                  v-model="filters.activity"
                  class="admin-toolbar__select admin-toolbar__select--active"
                  :aria-label="t('admin.filter_last_active')"
                  @change="onFilterChange"
                >
                  <option value="">{{ t('admin.filter_all_time') }}</option>
                  <option value="today">{{ t('admin.filter_active_today') }}</option>
                  <option value="active_7d">{{ t('admin.filter_active_7d') }}</option>
                  <option value="active_30d">{{ t('admin.filter_active_30d') }}</option>
                  <option value="inactive_30d">{{ t('admin.filter_inactive_30d') }}</option>
                  <option value="never">{{ t('admin.filter_never') }}</option>
                </select>
                <select
                  v-model="filters.progress"
                  class="admin-toolbar__select admin-toolbar__select--progress"
                  :aria-label="t('admin.filter_progress_all')"
                  @change="onFilterChange"
                >
                  <option value="">{{ t('admin.filter_progress_all') }}</option>
                  <option value="has">{{ t('admin.filter_progress_has') }}</option>
                  <option value="none">{{ t('admin.filter_progress_none') }}</option>
                </select>
              <select
                v-model="sortKey"
                class="admin-toolbar__select admin-toolbar__select--sort"
                :aria-label="t('admin.sort_created')"
                @change="onFilterChange"
              >
                <option value="created">{{ t('admin.sort_created') }}</option>
                <option value="last_active">{{ t('admin.sort_last_active') }}</option>
                <option value="sessions">{{ t('admin.sort_sessions') }}</option>
                <option value="memorised">{{ t('admin.sort_memorised') }}</option>
                <option value="learning">{{ t('admin.sort_learning') }}</option>
              </select>
                <button
                  type="button"
                  class="admin-toolbar__sort-dir"
                  :aria-pressed="sortDir === 'asc' ? 'true' : 'false'"
                  :aria-label="sortDir === 'asc' ? t('admin.sort_asc') : t('admin.sort_desc')"
                  @click="toggleSortDir"
                >
                  <i
                    class="bi"
                    :class="sortDir === 'asc' ? 'bi-sort-up' : 'bi-sort-down'"
                    aria-hidden="true"
                  ></i>
                  <span>{{ sortDir === 'asc' ? t('admin.sort_asc') : t('admin.sort_desc') }}</span>
                </button>
                <button
                  v-if="activeFilterCount > 0"
                  type="button"
                  class="admin-filter-badge"
                  @click="clearFilters"
                >
                  <span>{{ t('admin.filters_active_count', { n: activeFilterCount }) }}</span>
                  <i class="bi bi-x" aria-hidden="true"></i>
                </button>
              </div>
            </div>
            <p class="admin-results-count">
              <template v-if="filtersActive">
                {{ t('admin.showing_x_of_y_filtered', { shown: users.length, total: usersTotal }) }}
              </template>
              <template v-else>
                {{ t('admin.showing_x_of_y', { shown: users.length, total: usersTotal }) }}
              </template>
            </p>
          </div>

          <RegisteredUserBroadcastEmail v-if="canManageRegisteredUserBroadcastEmail" />

          <p v-if="usersLoading" class="admin-empty">{{ t('admin.drawer_loading') }}</p>
          <p v-else-if="usersError" class="admin-empty" role="alert">{{ t('admin.drawer_load_error') }}</p>
          <div v-else-if="!users.length" class="admin-users-empty" role="status">
            <i
              class="bi admin-users-empty__icon"
              :class="filtersActive ? 'bi-search' : 'bi-people'"
              aria-hidden="true"
            ></i>
            <p class="admin-users-empty__title">
              {{ filtersActive ? t('admin.users_empty_search') : t('admin.learners_empty') }}
            </p>
            <button
              v-if="filtersActive"
              type="button"
              class="admin-btn admin-btn--ghost admin-btn--sm"
              @click="clearFilters"
            >
              {{ t('admin.clear_filters') }}
            </button>
          </div>
          <div v-else class="admin-users-list">
            <ul class="admin-user-cards" role="list" :aria-label="t('admin.users_title')">
              <li
                v-for="row in users"
                :key="`card-${row.id}`"
                class="admin-user-card"
                :class="{
                  'is-selected': selectedUserId === row.id,
                  'is-expanded': isCardExpanded(row.id),
                  'is-deleted': isDeleted(row),
                }"
              >
                <div class="admin-user-card__row">
                  <label class="admin-user-card__check" @click.stop>
                    <input
                      type="checkbox"
                      :checked="selectedIds.includes(row.id)"
                      :aria-label="row.name || t('admin.unnamed')"
                      @change="toggleSelect(row.id)"
                    >
                  </label>
                  <button
                    type="button"
                    class="admin-user-card__main"
                    :aria-expanded="isCardExpanded(row.id) ? 'true' : 'false'"
                    :aria-controls="`admin-user-card-details-${row.id}`"
                    :aria-label="isCardExpanded(row.id) ? t('admin.card_collapse') : t('admin.card_expand')"
                    @click="toggleCardExpand(row.id)"
                  >
                    <div class="admin-user-card__top">
                      <div class="admin-user-card__who">
                        <div class="admin-table__who-line">
                          <strong :title="row.name || t('admin.unnamed')">{{ row.name || t('admin.unnamed') }}</strong>
                          <span v-if="isDeleted(row)" class="admin-deleted-badge">{{ t('admin.status_deleted') }}</span>
                        </div>
                        <span class="admin-user-card__email" :class="{ 'is-deleted': isDeleted(row) }" :title="row.email">{{ row.email }}</span>
                      </div>
                      <i
                        class="bi bi-chevron-down admin-user-card__chevron"
                        aria-hidden="true"
                      ></i>
                    </div>
                    <div class="admin-user-card__pills">
                      <span
                        class="admin-user-card__pill"
                        :class="{ 'is-empty': !Number(row.sessions_completed) }"
                      >
                        {{ sessionsPill(row) }}
                      </span>
                    </div>
                    <div class="admin-user-card__footer">
                      <span
                        class="admin-user-card__active"
                        :class="{ 'is-empty': !row.last_activity_at }"
                        :title="row.last_activity_at ? (formatDateShort(row.last_activity_at) || undefined) : undefined"
                      >
                        {{ lastActivePill(row) }}
                      </span>
                    </div>
                  </button>
                </div>
                <div
                  :id="`admin-user-card-details-${row.id}`"
                  class="admin-user-card__details"
                >
                  <div class="admin-user-card__details-inner">
                    <div class="admin-user-card__metrics">
                      <div class="admin-user-card__metric" :class="{ 'is-empty': !Number(row.memorised_ayahs) }">
                        <span>{{ t('admin.col_memorised') }}</span>
                        <strong>{{ memorisedLabel(row.memorised_ayahs) }}</strong>
                      </div>
                      <div class="admin-user-card__metric" :class="{ 'is-empty': !Number(row.learning_ayahs) }">
                        <span>{{ t('admin.col_learning') }}</span>
                        <strong>{{ learningLabel(row.learning_ayahs) }}</strong>
                      </div>
                    </div>
                    <button
                      type="button"
                      class="admin-btn admin-btn--ghost admin-btn--sm admin-user-card__open"
                      @click="selectUser(row.id)"
                    >
                      {{ t('admin.card_view_details') }}
                    </button>
                  </div>
                </div>
              </li>
            </ul>

            <div class="admin-table-shell">
              <div class="admin-table-wrap" role="listbox" :aria-label="t('admin.users_title')">
                <table class="admin-table">
                  <colgroup>
                    <col class="admin-col-check">
                    <col class="admin-col-learner">
                    <col class="admin-col-num admin-col-memorised">
                    <col class="admin-col-num admin-col-sessions">
                    <col class="admin-col-num admin-col-learning">
                    <col class="admin-col-date">
                    <col class="admin-col-actions">
                  </colgroup>
                  <thead>
                    <tr>
                      <th class="admin-table__check">
                        <input
                          type="checkbox"
                          :checked="allVisibleSelected"
                          :aria-label="t('admin.select_all')"
                          @change="toggleSelectAll"
                        >
                      </th>
                      <th class="admin-table__learner">{{ t('admin.col_learner') }}</th>
                      <th>
                        <button type="button" class="admin-th-sort" :class="{ 'is-active': sortKey === 'memorised' }" @click="setSort('memorised')">
                          {{ t('admin.col_memorised') }}
                        </button>
                      </th>
                      <th>
                        <button type="button" class="admin-th-sort" :class="{ 'is-active': sortKey === 'sessions' }" @click="setSort('sessions')">
                          {{ t('admin.col_sessions') }}
                        </button>
                      </th>
                      <th>
                        <button type="button" class="admin-th-sort" :class="{ 'is-active': sortKey === 'learning' }" @click="setSort('learning')">
                          {{ t('admin.col_learning') }}
                        </button>
                      </th>
                      <th>
                        <button type="button" class="admin-th-sort" :class="{ 'is-active': sortKey === 'last_active' }" @click="setSort('last_active')">
                          {{ t('admin.col_active') }}
                        </button>
                      </th>
                      <th class="admin-table__actions"></th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr
                      v-for="row in users"
                      :key="row.id"
                      :class="{ 'is-selected': selectedUserId === row.id, 'has-menu-open': rowMenuId === row.id, 'is-deleted': isDeleted(row) }"
                      tabindex="0"
                      @click="selectUser(row.id)"
                      @keydown.enter.prevent="selectUser(row.id)"
                    >
                      <td class="admin-table__check" @click.stop>
                        <input
                          type="checkbox"
                          :checked="selectedIds.includes(row.id)"
                          @change="toggleSelect(row.id)"
                        >
                      </td>
                      <td class="admin-table__learner">
                        <div class="admin-table__who">
                          <div class="admin-table__who-line">
                            <strong :title="row.name || t('admin.unnamed')">{{ row.name || t('admin.unnamed') }}</strong>
                            <span v-if="isDeleted(row)" class="admin-deleted-badge">{{ t('admin.status_deleted') }}</span>
                          </div>
                          <span class="admin-table__email" :class="{ 'is-deleted': isDeleted(row) }" :title="row.email">{{ row.email }}</span>
                        </div>
                      </td>
                      <td class="admin-num admin-num--memorised" :class="{ 'is-empty': !Number(row.memorised_ayahs) }">
                        {{ memorisedLabel(row.memorised_ayahs) }}
                      </td>
                      <td class="admin-num admin-num--sessions" :class="{ 'is-empty': !Number(row.sessions_completed) }">
                        {{ sessionsLabel(row.sessions_completed) }}
                      </td>
                      <td class="admin-num admin-num--learning" :class="{ 'is-empty': !Number(row.learning_ayahs) }">
                        {{ learningLabel(row.learning_ayahs) }}
                      </td>
                      <td class="admin-num admin-num--active" :class="{ 'is-empty': !row.last_activity_at }">
                        <span :title="row.last_activity_at ? (formatDateShort(row.last_activity_at) || undefined) : undefined">
                          {{ lastActiveLabel(row.last_activity_at) }}
                        </span>
                      </td>
                        <td class="admin-table__actions" @click.stop>
                          <div class="admin-row-menu" :class="{ 'is-open': rowMenuId === row.id }">
                            <button
                              type="button"
                              class="admin-row-menu__btn"
                              :aria-label="t('admin.row_actions')"
                              :aria-expanded="rowMenuId === row.id ? 'true' : 'false'"
                              @click="toggleRowMenu(row.id, $event)"
                            >
                              <span aria-hidden="true">⋮</span>
                            </button>
                          </div>
                        </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <div v-if="usersTotal > 0" class="admin-pagination">
            <div class="admin-pagination__controls">
              <button
                type="button"
                class="admin-btn admin-btn--ghost admin-btn--sm"
                :disabled="usersPage <= 1 || usersLoading"
                @click="goToPage(usersPage - 1)"
              >
                {{ t('admin.pagination_prev') }}
              </button>
              <button
                v-for="page in pageNumbers"
                :key="page"
                type="button"
                class="admin-btn admin-btn--ghost admin-btn--sm admin-pagination__page"
                :class="{ 'is-active': page === usersPage }"
                :disabled="usersLoading"
                @click="goToPage(page)"
              >
                {{ page }}
              </button>
              <button
                type="button"
                class="admin-btn admin-btn--ghost admin-btn--sm"
                :disabled="usersPage >= usersTotalPages || usersLoading"
                @click="goToPage(usersPage + 1)"
              >
                {{ t('admin.pagination_next') }}
              </button>
            </div>
          </div>
          </template>

          <template v-else-if="directoryTab === 'feedback'">
            <div class="admin-toolbar">
              <div class="admin-toolbar__row">
                <div class="admin-toolbar__search-wrap">
                  <i class="bi bi-search admin-toolbar__search-icon" aria-hidden="true"></i>
                  <input
                    v-model.trim="feedbackFilters.q"
                    type="search"
                    class="admin-toolbar__search"
                    :placeholder="t('admin.feedback_search')"
                    @input="onFeedbackSearchInput"
                  >
                </div>
                <div class="admin-toolbar__controls">
                  <select
                    v-model="feedbackFilters.status"
                    class="admin-toolbar__select"
                    :aria-label="t('admin.feedback.filterStatus')"
                    @change="onFeedbackFilterChange"
                  >
                    <option value="">{{ t('admin.feedback.allStatuses') }}</option>
                    <option v-for="status in feedbackStatuses" :key="status" :value="status">
                      {{ feedbackStatusLabel(status) }}
                    </option>
                  </select>
                  <select
                    v-model="feedbackFilters.type"
                    class="admin-toolbar__select"
                    :aria-label="t('admin.feedback.filterType')"
                    @change="onFeedbackFilterChange"
                  >
                    <option value="">{{ t('admin.feedback.allTypes') }}</option>
                    <option v-for="type in feedbackTypes" :key="type" :value="type">
                      {{ feedbackTypeLabel(type) }}
                    </option>
                  </select>
                </div>
              </div>
              <p class="admin-results-count">
                {{ t('admin.showing_x_of_y', { shown: feedbackItems.length, total: feedbackTotal }) }}
              </p>
            </div>

            <p v-if="feedbackLoading" class="admin-empty">{{ t('admin.drawer_loading') }}</p>
            <p v-else-if="feedbackError" class="admin-empty" role="alert">{{ feedbackError }}</p>
            <div v-else-if="!feedbackItems.length" class="admin-users-empty" role="status">
              <i class="bi bi-chat-left admin-users-empty__icon" aria-hidden="true"></i>
              <p class="admin-users-empty__title">{{ t('admin.feedback.empty') }}</p>
            </div>
            <div v-else class="admin-users-list">
              <ul class="admin-user-cards" role="list" :aria-label="t('admin.feedback_title')">
                <li
                  v-for="row in feedbackItems"
                  :key="`fb-card-${row.id}`"
                  class="admin-user-card admin-feedback-mobile-card"
                  :class="{ 'is-selected': selectedFeedbackIds.includes(row.id) }"
                >
                  <div class="admin-user-card__row">
                    <label class="admin-user-card__check" @click.stop>
                      <input
                        type="checkbox"
                        :checked="selectedFeedbackIds.includes(row.id)"
                        :aria-label="row.user?.name || t('admin.unnamed')"
                        @change="toggleFeedbackSelect(row.id)"
                      >
                    </label>
                    <button
                      type="button"
                      class="admin-user-card__main"
                      @click="openFeedbackDetail(row.id)"
                    >
                      <div class="admin-user-card__top">
                        <div class="admin-user-card__who">
                          <strong>{{ row.user?.name || t('admin.unnamed') }}</strong>
                          <span class="admin-user-card__email">{{ row.user?.email || '' }}</span>
                        </div>
                        <span class="admin-feedback-status" :data-status="row.status">
                          {{ feedbackStatusLabel(row.status) }}
                        </span>
                      </div>
                      <p class="admin-feedback-mobile-card__preview">{{ row.message_preview }}</p>
                      <div class="admin-user-card__footer">
                        <span class="admin-feedback-type" :data-type="row.type">{{ feedbackTypeLabel(row.type) }}</span>
                        <span class="admin-user-card__active">{{ formatDateShort(row.created_at) || '—' }}</span>
                      </div>
                    </button>
                  </div>
                </li>
              </ul>

              <div class="admin-table-shell">
                <div class="admin-table-wrap" role="listbox" :aria-label="t('admin.feedback_title')">
                  <table class="admin-table admin-feedback-table">
                    <colgroup>
                      <col class="admin-col-check">
                      <col class="admin-col-learner">
                      <col class="admin-col-fb-type">
                      <col class="admin-col-fb-preview">
                      <col class="admin-col-date">
                      <col class="admin-col-status">
                      <col class="admin-col-actions">
                    </colgroup>
                    <thead>
                      <tr>
                        <th class="admin-table__check">
                          <input
                            type="checkbox"
                            :checked="allVisibleFeedbackSelected"
                            :aria-label="t('admin.select_all')"
                            @change="toggleSelectAllFeedback"
                          >
                        </th>
                        <th class="admin-table__learner">{{ t('admin.feedback.colUser') }}</th>
                        <th>{{ t('admin.feedback.colType') }}</th>
                        <th>{{ t('admin.feedback.colPreview') }}</th>
                        <th>{{ t('admin.feedback.colDate') }}</th>
                        <th class="admin-table__status" :title="t('admin.feedback.colStatus')">
                          <span class="visually-hidden">{{ t('admin.feedback.colStatus') }}</span>
                        </th>
                        <th class="admin-table__actions"></th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="row in feedbackItems"
                        :key="row.id"
                        :class="{
                          'is-selected': selectedFeedbackIds.includes(row.id),
                          'has-menu-open': feedbackMenuId === row.id,
                        }"
                        tabindex="0"
                        @click="openFeedbackDetail(row.id)"
                        @keydown.enter.prevent="openFeedbackDetail(row.id)"
                      >
                        <td class="admin-table__check" @click.stop>
                          <input
                            type="checkbox"
                            :checked="selectedFeedbackIds.includes(row.id)"
                            @change="toggleFeedbackSelect(row.id)"
                          >
                        </td>
                        <td class="admin-table__learner">
                          <div class="admin-table__who">
                            <strong :title="row.user?.name || t('admin.unnamed')">
                              {{ row.user?.name || t('admin.unnamed') }}
                            </strong>
                            <span class="admin-table__email" :title="row.user?.email || ''">
                              {{ row.user?.email || '' }}
                            </span>
                          </div>
                        </td>
                        <td>
                          <span class="admin-feedback-type" :data-type="row.type">
                            {{ feedbackTypeLabel(row.type) }}
                          </span>
                        </td>
                        <td>
                          <span class="admin-feedback-preview-text" :title="row.message_preview">
                            {{ row.message_preview }}
                          </span>
                        </td>
                        <td class="admin-num">
                          {{ formatDateShort(row.created_at) || '—' }}
                        </td>
                        <td class="admin-table__status">
                          <i
                            class="admin-status-dot"
                            :data-feedback-status="row.status"
                            :title="feedbackStatusLabel(row.status)"
                            :aria-label="feedbackStatusLabel(row.status)"
                          ></i>
                        </td>
                        <td class="admin-table__actions" @click.stop>
                          <div class="admin-row-menu" :class="{ 'is-open': feedbackMenuId === row.id }">
                            <button
                              type="button"
                              class="admin-row-menu__btn"
                              :aria-label="t('admin.row_actions')"
                              :aria-expanded="feedbackMenuId === row.id ? 'true' : 'false'"
                              @click="toggleFeedbackMenu(row.id, $event)"
                            >
                              <span aria-hidden="true">⋮</span>
                            </button>
                          </div>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
            <div v-if="feedbackTotalPages > 1" class="admin-pagination">
              <div class="admin-pagination__controls">
                <button
                  type="button"
                  class="admin-btn admin-btn--ghost admin-btn--sm"
                  :disabled="feedbackPage <= 1 || feedbackLoading"
                  @click="loadFeedback(feedbackPage - 1)"
                >
                  {{ t('admin.pagination_prev') }}
                </button>
                <button
                  v-for="page in feedbackPageNumbers"
                  :key="`fb-p-${page}`"
                  type="button"
                  class="admin-btn admin-btn--ghost admin-btn--sm admin-pagination__page"
                  :class="{ 'is-active': page === feedbackPage }"
                  :disabled="feedbackLoading"
                  @click="loadFeedback(page)"
                >
                  {{ page }}
                </button>
                <button
                  type="button"
                  class="admin-btn admin-btn--ghost admin-btn--sm"
                  :disabled="feedbackPage >= feedbackTotalPages || feedbackLoading"
                  @click="loadFeedback(feedbackPage + 1)"
                >
                  {{ t('admin.pagination_next') }}
                </button>
              </div>
            </div>
          </template>

          <template v-else-if="directoryTab === 'waiting'">
            <WaitingListAnalytics ref="waitingAnalytics" :show-launch-email="canManageWaitlistLaunchEmail" />
            <div v-if="waitingArchivedBanner" class="admin-banner" role="status">
              <p>{{ waitingArchivedBanner }}</p>
              <div class="admin-banner__actions">
                <button type="button" class="admin-btn admin-btn--primary admin-btn--sm" @click="showArchivedWaiting">
                  {{ t('admin.waiting_list.showArchived') }}
                </button>
                <button
                  type="button"
                  class="admin-btn admin-btn--ghost admin-btn--sm"
                  :disabled="waitingRestoreBusy"
                  @click="askRestoreAllArchivedFromBanner"
                >
                  {{ t('admin.waiting_list.restoreAllArchived') }}
                </button>
              </div>
            </div>
            <div v-else-if="waitingStorageMismatchMessage" class="admin-banner" role="alert">
              <p>{{ waitingStorageMismatchMessage }}</p>
              <div v-if="waitingCanSyncAlternate" class="admin-banner__actions">
                <button
                  type="button"
                  class="admin-btn admin-btn--primary admin-btn--sm"
                  :disabled="waitingSyncBusy"
                  @click="askSyncAlternateWaiting"
                >
                  {{ waitingSyncAlternateLabel }}
                </button>
              </div>
            </div>
            <p v-else-if="waitingEmptyDiagnostic" class="admin-banner admin-banner--muted" role="status">
              {{ waitingEmptyDiagnostic }}
              <span class="admin-banner__hint">{{ t('admin.waiting_list.importCsvHint') }}</span>
            </p>
            <input
              ref="waitingListImportInput"
              type="file"
              accept=".csv,text/csv"
              class="visually-hidden"
              @change="onWaitingListImportChange"
            >
            <div class="admin-toolbar">
              <div class="admin-toolbar__row">
                <div class="admin-toolbar__search-wrap">
                  <i class="bi bi-search admin-toolbar__search-icon" aria-hidden="true"></i>
                  <input
                    v-model.trim="waitingFilters.q"
                    type="search"
                    class="admin-toolbar__search"
                    :placeholder="t('admin.waiting_list_search')"
                    @input="onWaitingSearchInput"
                  >
                </div>
                <label class="admin-toolbar__search">
                  <input v-model="waitingFilters.archived" type="checkbox" @change="loadWaitingList(1)">
                  {{ t('admin.waiting_list.showArchived') }}
                </label>
                <button
                  v-if="waitingFilters.archived && waitingTotal > 0"
                  type="button"
                  class="admin-btn admin-btn--ghost admin-btn--sm"
                  :disabled="waitingRestoreBusy"
                  @click="askRestoreAllArchived"
                >
                  {{ t('admin.waiting_list.restoreAllArchived') }}
                </button>
                <button type="button" class="admin-btn admin-btn--ghost admin-btn--sm" @click="exportWaitingList">
                  {{ t('admin.waiting_list.exportCsv') }}
                </button>
                <button
                  type="button"
                  class="admin-btn admin-btn--ghost admin-btn--sm"
                  :disabled="waitingImportBusy"
                  @click="pickWaitingListImport"
                >
                  {{ waitingImportBusy ? t('admin.waiting_list.importCsvBusy') : t('admin.waiting_list.importCsv') }}
                </button>
              </div>
              <p v-if="!waitingLoading && !waitingError && waitingTotal != null" class="admin-results-count">
                {{ t('admin.waiting_list_showing', { shown: waitingItems.length, total: waitingTotal }) }}
              </p>
            </div>

            <p v-if="waitingLoading" class="admin-empty">{{ t('admin.drawer_loading') }}</p>
            <div v-else-if="waitingError && !waitingStorageMismatchMessage" class="admin-empty" role="alert">
              <p>{{ waitingError }}</p>
              <button type="button" class="admin-btn admin-btn--ghost admin-btn--sm" @click="loadWaitingList(waitingPage || 1)">
                {{ t('admin.retry') }}
              </button>
            </div>
            <div v-else-if="!waitingItems.length" class="admin-users-empty" role="status">
              <i class="bi bi-hourglass admin-users-empty__icon" aria-hidden="true"></i>
              <p class="admin-users-empty__title">
                {{ waitingFilters.q ? t('admin.waiting_list.emptySearch') : t('admin.waiting_list.empty') }}
              </p>
            </div>
            <div v-else class="admin-users-list">
              <ul class="admin-user-cards" role="list" :aria-label="t('admin.waiting_list_title')">
                <li
                  v-for="row in waitingItems"
                  :key="`wl-card-${row.id}`"
                  class="admin-user-card"
                  :class="{ 'is-selected': selectedWaitingIds.includes(row.id) }"
                >
                  <div class="admin-user-card__row">
                    <label class="admin-user-card__check" @click.stop>
                      <input
                        type="checkbox"
                        :checked="selectedWaitingIds.includes(row.id)"
                        :aria-label="row.name || t('admin.unnamed')"
                        @change="toggleWaitingSelect(row.id)"
                      >
                    </label>
                    <button
                      type="button"
                      class="admin-user-card__main"
                      @click="openWaitingDetail(row.id)"
                    >
                      <div class="admin-user-card__top">
                        <div class="admin-user-card__who">
                          <strong>{{ row.name || t('admin.unnamed') }}</strong>
                          <span v-if="row.status" class="admin-user-card__active">{{ t('admin.waiting_list.' + row.status) }}</span>
                          <span class="admin-user-card__email">{{ row.email }}</span>
                        </div>
                        <span class="admin-user-card__active">#{{ row.id }}</span>
                      </div>
                      <div class="admin-user-card__footer">
                        <span class="admin-user-card__active">{{ formatWaitingJoinedAt(row) || '—' }}</span>
                      </div>
                    </button>
                    <div class="admin-table__inline-actions admin-user-card__actions">
                      <button
                        type="button"
                        class="admin-btn admin-btn--ghost admin-btn--sm"
                        @click="openWaitingDetail(row.id)"
                      >
                        {{ t('admin.waiting_list.view') }}
                      </button>
                      <button
                        v-if="waitingFilters.archived || row.status === 'archived'"
                        type="button"
                        class="admin-btn admin-btn--ghost admin-btn--sm"
                        :disabled="waitingRestoreBusy"
                        @click="restoreWaitingRow(row)"
                      >
                        {{ t('admin.waiting_list.restore') }}
                      </button>
                      <button
                        v-else
                        type="button"
                        class="admin-btn admin-btn--ghost admin-btn--sm"
                        @click="openWaitingEdit(row.id)"
                      >
                        {{ t('admin.waiting_list.edit') }}
                      </button>
                    </div>
                  </div>
                </li>
              </ul>

              <div class="admin-table-shell">
                <div class="admin-table-wrap" role="listbox" :aria-label="t('admin.waiting_list_title')">
                  <table class="admin-table admin-waiting-table">
                    <colgroup>
                      <col class="admin-col-check">
                      <col class="admin-col-id">
                      <col class="admin-col-wl-name">
                      <col class="admin-col-wl-email">
                      <col class="admin-col-date">
                      <col class="admin-col-wl-actions">
                    </colgroup>
                    <thead>
                      <tr>
                        <th class="admin-table__check">
                          <input
                            type="checkbox"
                            :checked="allVisibleWaitingSelected"
                            :aria-label="t('admin.select_all')"
                            @change="toggleSelectAllWaiting"
                          >
                        </th>
                        <th>{{ t('admin.waiting_list.colId') }}</th>
                        <th>{{ t('admin.waiting_list.colName') }}</th>
                        <th>{{ t('admin.waiting_list.colEmail') }}</th>
                        <th>{{ t('admin.waiting_list.colDate') }}</th>
                        <th class="admin-table__actions"></th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr
                        v-for="row in waitingItems"
                        :key="row.id"
                        :class="{ 'is-selected': selectedWaitingIds.includes(row.id) }"
                      >
                        <td class="admin-table__check">
                          <input
                            type="checkbox"
                            :checked="selectedWaitingIds.includes(row.id)"
                            :aria-label="row.name || t('admin.unnamed')"
                            @change="toggleWaitingSelect(row.id)"
                          >
                        </td>
                        <td class="admin-num">{{ row.id }}</td>
                        <td>
                          <strong :title="row.name">{{ row.name || t('admin.unnamed') }}</strong>
                        </td>
                        <td>
                          <span class="admin-table__email" :title="row.email">{{ row.email }}</span>
                        </td>
                        <td class="admin-num">{{ formatWaitingJoinedAt(row) || '—' }}</td>
                        <td class="admin-table__actions">
                          <div class="admin-table__inline-actions">
                            <button
                              type="button"
                              class="admin-btn admin-btn--ghost admin-btn--sm"
                              @click="openWaitingDetail(row.id)"
                            >
                              {{ t('admin.waiting_list.view') }}
                            </button>
                            <button
                              v-if="waitingFilters.archived || row.status === 'archived'"
                              type="button"
                              class="admin-btn admin-btn--ghost admin-btn--sm"
                              :disabled="waitingRestoreBusy"
                              @click="restoreWaitingRow(row)"
                            >
                              {{ t('admin.waiting_list.restore') }}
                            </button>
                            <button
                              v-else
                              type="button"
                              class="admin-btn admin-btn--ghost admin-btn--sm"
                              @click="openWaitingEdit(row.id)"
                            >
                              {{ t('admin.waiting_list.edit') }}
                            </button>
                          </div>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
            <div v-if="waitingTotalPages > 1" class="admin-pagination">
              <div class="admin-pagination__controls">
                <button
                  type="button"
                  class="admin-btn admin-btn--ghost admin-btn--sm"
                  :disabled="waitingPage <= 1 || waitingLoading"
                  @click="loadWaitingList(waitingPage - 1)"
                >
                  {{ t('admin.pagination_prev') }}
                </button>
                <button
                  v-for="page in waitingPageNumbers"
                  :key="`wl-p-${page}`"
                  type="button"
                  class="admin-btn admin-btn--ghost admin-btn--sm admin-pagination__page"
                  :class="{ 'is-active': page === waitingPage }"
                  :disabled="waitingLoading"
                  @click="loadWaitingList(page)"
                >
                  {{ page }}
                </button>
                <button
                  type="button"
                  class="admin-btn admin-btn--ghost admin-btn--sm"
                  :disabled="waitingPage >= waitingTotalPages || waitingLoading"
                  @click="loadWaitingList(waitingPage + 1)"
                >
                  {{ t('admin.pagination_next') }}
                </button>
              </div>
            </div>
          </template>
        </section>
      </template>
    </div>

    <!-- User drawer (teleported to escape layout stacking) -->
    <Teleport to="body">
      <div
        v-if="drawerOpen && selectedUserId"
        class="admin-drawer-root"
        role="dialog"
        aria-modal="true"
        :aria-label="t('admin.drawer_user_title')"
        tabindex="-1"
        @keydown="onAdminModalKeydown($event, { containerRef: 'adminDrawerPanel', open: drawerOpen, onClose: closeDrawer })"
      >
        <div class="admin-drawer__backdrop" aria-hidden="true"></div>
        <aside ref="adminDrawerPanel" class="admin-drawer" tabindex="-1">
          <header class="admin-drawer__head">
            <div class="admin-drawer__identity">
              <span class="admin-avatar" aria-hidden="true">{{ userInitials(detail?.user?.name || selectedListRow?.name) }}</span>
              <div class="admin-drawer__titles">
                <div class="admin-inline-field" :class="{ 'is-dirty': editFieldDirty('name') }">
                  <label class="admin-inline-field__label">
                    <span class="visually-hidden">{{ t('admin.field_name') }}</span>
                    <input
                      v-model.trim="editForm.name"
                      type="text"
                      maxlength="120"
                      class="admin-inline-field__input admin-inline-field__input--name"
                      @blur="onEditBlur"
                    >
                    <i class="bi bi-pencil admin-inline-field__icon" aria-hidden="true"></i>
                  </label>
                </div>
                <div class="admin-inline-field" :class="{ 'is-dirty': editFieldDirty('email') }">
                  <label class="admin-inline-field__label">
                    <span class="visually-hidden">{{ t('admin.field_email') }}</span>
                    <input
                      v-model.trim="editForm.email"
                      type="email"
                      maxlength="255"
                      class="admin-inline-field__input admin-inline-field__input--email"
                      @blur="onEditBlur"
                    >
                    <i class="bi bi-pencil admin-inline-field__icon" aria-hidden="true"></i>
                  </label>
                </div>
                <div class="admin-drawer__meta">
                  <span class="admin-drawer__status-label">{{ activityStatusLabel(detail?.user || selectedListRow || {}) }}</span>
                  <button
                    v-if="editFormDirty"
                    type="button"
                    class="admin-btn admin-btn--primary admin-btn--sm"
                    :disabled="formSaving"
                    @click="saveUser"
                  >
                    {{ formSaving ? t('admin.saving') : t('admin.save_user') }}
                  </button>
                </div>
                <p v-if="formError" class="admin-form__error" role="alert">{{ formError }}</p>
              </div>
            </div>
            <button type="button" class="admin-icon-btn admin-drawer__close" :aria-label="t('admin.drawer_close')" @click="closeDrawer">
              <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
          </header>

          <div class="admin-drawer__scroll">
            <p v-if="detailLoading" class="admin-empty">{{ t('admin.drawer_loading') }}</p>
            <p v-else-if="detailError" class="admin-empty" role="alert">{{ t('admin.drawer_load_error') }}</p>
            <div v-else-if="detail" class="admin-drawer__body">
              <section class="admin-drawer-section">
                <div class="admin-drawer__quick" role="group" :aria-label="t('admin.row_actions')">
                  <button type="button" class="admin-quick-btn" @click="askResetPassword(detail.user || selectedListRow)">
                    <i class="bi bi-key" aria-hidden="true"></i>
                    <span>{{ t('admin.action_reset_password') }}</span>
                  </button>
                  <a class="admin-quick-btn" :href="`mailto:${detail.user?.email || selectedListRow?.email || ''}`">
                    <i class="bi bi-envelope" aria-hidden="true"></i>
                    <span>{{ t('admin.action_send_email') }}</span>
                  </a>
                </div>
                <div class="admin-drawer__quick admin-drawer__quick--danger" role="group" :aria-label="t('admin.danger_zone')">
                  <template v-if="isDeleted(detail.user || selectedListRow)">
                    <button
                      type="button"
                      class="admin-quick-btn"
                      :disabled="restoringUser"
                      @click="confirmRestoreUser(detail.user || selectedListRow)"
                    >
                      <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                      <span>{{ t('admin.action_restore') }}</span>
                    </button>
                    <button
                      type="button"
                      class="admin-quick-btn admin-quick-btn--danger"
                      :disabled="deletingUser || isSelfSelected"
                      @click="openForceDeleteModal"
                    >
                      <i class="bi bi-trash-fill" aria-hidden="true"></i>
                      <span>{{ t('admin.permanent_delete_user') }}</span>
                    </button>
                  </template>
                  <template v-else>
                    <button
                      type="button"
                      class="admin-quick-btn admin-quick-btn--danger"
                      :disabled="isSelfSelected || (detail.user || selectedListRow)?.subscription_status === 'canceled'"
                      @click="askDeactivate(detail.user || selectedListRow)"
                    >
                      <i class="bi bi-pause-circle" aria-hidden="true"></i>
                      <span>{{ t('admin.action_deactivate') }}</span>
                    </button>
                    <button
                      type="button"
                      class="admin-quick-btn admin-quick-btn--danger"
                      :disabled="deletingUser || isSelfSelected"
                      @click="openDeleteModal"
                    >
                      <i class="bi bi-trash" aria-hidden="true"></i>
                      <span>{{ t('admin.delete_account') }}</span>
                    </button>
                  </template>
                </div>
              </section>

              <section class="admin-drawer-section">
                <div class="admin-statstrip">
                  <div
                    v-for="stat in detailStats"
                    :key="stat.key"
                    class="admin-statstrip__item"
                    :class="{ 'is-empty': stat.empty }"
                  >
                    <strong>{{ stat.value }}</strong>
                    <span>{{ stat.label }}</span>
                  </div>
                </div>
              </section>

              <section class="admin-drawer-section" :aria-label="t('admin.subscription_section')">
                <div class="admin-drawer-section__head">
                  <h3 class="admin-drawer-section__title">{{ t('admin.subscription_section') }}</h3>
                </div>
                <p v-if="subscriptionLoading" class="admin-muted">{{ t('admin.drawer_loading') }}</p>
                <template v-else-if="subscriptionDetail">
                  <dl class="admin-kv-list">
                    <div>
                      <dt>{{ t('admin.subscription_plan') }}</dt>
                      <dd>{{ subscriptionDetail.plan_name }}</dd>
                    </div>
                    <div>
                      <dt>{{ t('admin.subscription_billing_status') }}</dt>
                      <dd>{{ subscriptionLabel(subscriptionDetail.billing_status) }}</dd>
                    </div>
                    <div>
                      <dt>{{ t('admin.subscription_paid_plan') }}</dt>
                      <dd>{{ subscriptionDetail.paid_plan || t('admin.sub_none') }}</dd>
                    </div>
                    <div>
                      <dt>{{ t('admin.subscription_complimentary') }}</dt>
                      <dd>
                        {{
                          subscriptionDetail.complimentary?.active
                            ? `${planName(subscriptionDetail.complimentary.tier)} · ${formatDateShort(subscriptionDetail.complimentary.until)}`
                            : t('admin.sub_none')
                        }}
                      </dd>
                    </div>
                    <div v-if="subscriptionDetail.usage?.ai_checks">
                      <dt>{{ t('admin.subscription_ai_usage') }}</dt>
                      <dd>
                        {{ subscriptionDetail.usage.ai_checks.used }}
                        <template v-if="subscriptionDetail.usage.ai_checks.limit != null"> / {{ subscriptionDetail.usage.ai_checks.limit }}</template>
                      </dd>
                    </div>
                  </dl>
                  <p class="admin-muted">{{ t('admin.subscription_separate_note') }}</p>
                  <div class="admin-subscription-form">
                    <label class="admin-inline-field">
                      <span class="admin-inline-field__label-text">{{ t('admin.field_subscription_tier') }}</span>
                      <select v-model="subscriptionForm.tier">
                        <option value="premium">{{ t('admin.tier_premium') }}</option>
                        <option value="pro">{{ t('admin.tier_premium_plus') }}</option>
                      </select>
                    </label>
                    <label class="admin-inline-field">
                      <span class="admin-inline-field__label-text">{{ t('admin.subscription_expiry') }}</span>
                      <input v-model="subscriptionForm.until" type="date" :min="subscriptionMinDate">
                    </label>
                  </div>
                  <div v-if="subscriptionForm.pending" class="admin-subscription-confirm" role="alert">
                    <p>{{ subscriptionConfirmText }}</p>
                    <button type="button" class="admin-btn admin-btn--sm" :disabled="subscriptionBusy" @click="confirmSubscriptionAction">
                      {{ t('admin.subscription_confirm') }}
                    </button>
                    <button type="button" class="admin-btn admin-btn--ghost admin-btn--sm" @click="subscriptionForm.pending = ''">
                      {{ t('admin.cancel') }}
                    </button>
                  </div>
                  <div v-else class="admin-drawer__quick">
                    <button type="button" class="admin-quick-btn" :disabled="subscriptionBusy" @click="askSubscription('grant')">
                      {{ t('admin.subscription_grant') }}
                    </button>
                    <button type="button" class="admin-quick-btn" :disabled="subscriptionBusy || !subscriptionDetail.complimentary?.active" @click="askSubscription('expiry')">
                      {{ t('admin.subscription_update_expiry') }}
                    </button>
                    <button type="button" class="admin-quick-btn admin-quick-btn--danger" :disabled="subscriptionBusy || !subscriptionDetail.complimentary?.tier" @click="askSubscription('revoke')">
                      {{ t('admin.subscription_revoke') }}
                    </button>
                    <button type="button" class="admin-quick-btn" :disabled="subscriptionBusy" @click="askSubscription('reset')">
                      {{ t('admin.subscription_reset') }}
                    </button>
                  </div>
                  <p v-if="subscriptionError" class="admin-form__error" role="alert">{{ subscriptionError }}</p>
                  <ul v-if="subscriptionDetail.history?.length" class="admin-session-list">
                    <li v-for="row in subscriptionDetail.history" :key="row.id">
                      <span>{{ subscriptionActionLabel(row.action) }}</span>
                      <time>{{ formatDateShort(row.created_at) }}</time>
                    </li>
                  </ul>
                </template>
              </section>

              <section v-if="canViewUserAiReciteUsage && detail.ai_recite_usage" class="admin-drawer-section">
                <div class="admin-drawer-section__head">
                  <h3 class="admin-drawer-section__title">{{ t('admin.ai_recite_usage_title') }}</h3>
                </div>
                <p class="admin-muted">{{ t('admin.ai_recite_usage_lead') }}</p>
                <dl class="admin-kv-list">
                  <div>
                    <dt>{{ t('admin.ai_recite_usage_voice_checks') }}</dt>
                    <dd>{{ detail.ai_recite_usage.voice_checks_used }}</dd>
                  </div>
                  <div>
                    <dt>{{ t('admin.ai_recite_usage_scored') }}</dt>
                    <dd>{{ detail.ai_recite_usage.scored_checks }}</dd>
                  </div>
                  <div>
                    <dt>{{ t('admin.ai_recite_usage_limit') }}</dt>
                    <dd>
                      {{
                        detail.ai_recite_usage.voice_checks_limit == null
                          ? t('admin.ai_recite_usage_unlimited')
                          : detail.ai_recite_usage.voice_checks_limit
                      }}
                    </dd>
                  </div>
                  <div v-if="detail.ai_recite_usage.voice_checks_limit != null">
                    <dt>{{ t('admin.ai_recite_usage_remaining') }}</dt>
                    <dd>{{ detail.ai_recite_usage.voice_checks_remaining }}</dd>
                  </div>
                </dl>
                <label class="admin-inline-field admin-inline-field--block">
                  <span class="admin-inline-field__label-text">{{ t('admin.ai_recite_limit_field') }}</span>
                  <input
                    v-model.trim="aiReciteLimitDraft"
                    type="number"
                    min="1"
                    inputmode="numeric"
                    class="admin-inline-field__input"
                    :placeholder="t('admin.ai_recite_limit_placeholder')"
                  >
                </label>
                <p class="admin-muted">{{ t('admin.ai_recite_limit_hint') }}</p>
                <button
                  type="button"
                  class="admin-btn admin-btn--sm"
                  :disabled="aiReciteLimitSaving"
                  @click="saveAiReciteLimit"
                >
                  {{ aiReciteLimitSaving ? t('admin.saving') : t('admin.ai_recite_limit_save') }}
                </button>
                <p v-if="aiReciteLimitError" class="admin-form__error" role="alert">{{ aiReciteLimitError }}</p>
              </section>

              <section class="admin-drawer-section">
                <div class="admin-drawer-section__head">
                  <h3 class="admin-drawer-section__title">{{ t('admin.user_surahs') }}</h3>
                </div>
                <p v-if="!detail.surah_progress?.length" class="admin-muted">{{ t('admin.user_surahs_empty_soft') }}</p>
                <ul v-else class="admin-surah-list">
                  <li
                    v-for="row in detail.surah_progress"
                    :key="row.surah_number"
                    class="admin-surah-card"
                    :class="{ 'is-open': expandedSurah === row.surah_number }"
                  >
                    <button
                      type="button"
                      class="admin-surah-card__main"
                      :aria-expanded="expandedSurah === row.surah_number ? 'true' : 'false'"
                      :aria-label="expandedSurah === row.surah_number ? t('admin.user_surah_collapse') : t('admin.user_surah_expand')"
                      @click="toggleSurahExpand(row.surah_number)"
                    >
                      <div class="admin-surah-card__top">
                        <span class="admin-surah-card__name">{{ row.surah_name }}</span>
                        <span class="admin-surah-card__meta">
                          {{ t('admin.user_surah_fraction', { practised: row.practised, total: row.total_ayahs }) }}
                          · {{ t('admin.user_surah_percent', { n: row.percent }) }}
                        </span>
                        <i
                          class="bi bi-chevron-down admin-surah-card__chevron"
                          aria-hidden="true"
                        ></i>
                      </div>
                      <div
                        class="admin-surah-progress__track"
                        role="progressbar"
                        :aria-valuenow="row.percent"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        :aria-label="row.surah_name"
                      >
                        <div
                          class="admin-surah-progress__fill"
                          :class="{ 'is-zero': !row.percent }"
                          :style="{ width: surahBarWidth(row) }"
                        ></div>
                      </div>
                    </button>
                    <div v-if="expandedSurah === row.surah_number" class="admin-surah-card__details">
                      <div class="admin-surah-card__stats">
                        <span>{{ t('admin.user_surah_memorised', { n: Number(row.memorised || 0) }) }}</span>
                        <span>{{ t('admin.user_surah_learning', { n: Number(row.in_progress || 0) }) }}</span>
                      </div>
                      <a
                        class="admin-surah-card__action"
                        :href="surahPracticeHref(row)"
                        target="_blank"
                        rel="noopener noreferrer"
                        @click.stop
                      >
                        <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                        <span>{{ t('admin.user_surah_open') }}</span>
                      </a>
                    </div>
                  </li>
                </ul>
              </section>

              <section class="admin-drawer-section admin-drawer-section--last">
                <div class="admin-drawer-section__head">
                  <h3 class="admin-drawer-section__title">{{ t('admin.user_activity') }}</h3>
                  <p class="admin-drawer-section__hint">{{ t('admin.user_activity_hint') }}</p>
                </div>
                <p v-if="!detailRecentActivity.length" class="admin-muted">{{ t('admin.user_activity_empty') }}</p>
                <ul v-else class="admin-session-list">
                  <li v-for="row in detailRecentActivity" :key="row.key">
                    <a
                      class="admin-activity-card"
                      :href="activityHref(row)"
                      target="_blank"
                      rel="noopener noreferrer"
                      :aria-label="activityActionLabel(row)"
                    >
                      <div class="admin-activity-card__body">
                        <div class="admin-session-list__line1">
                          <span
                            class="admin-session-list__kind"
                            :class="{ 'admin-session-list__kind--ai': row.kind === 'ai' }"
                          >
                            {{ row.kind === 'ai' ? t('admin.activity_type_ai') : t('admin.activity_type_session') }}
                          </span>
                          <span class="admin-activity-card__title">
                            {{ row.surah_name || '—' }}
                            <template v-if="formatItemRange(row)"> {{ formatItemRange(row) }}</template>
                          </span>
                        </div>
                        <div class="admin-session-list__line2">
                          <template v-if="row.kind === 'session'">
                            <span class="admin-outcome" :data-outcome="sessionOutcomeKey(row)">{{ sessionOutcomeLabel(row) }}</span>
                          </template>
                          <span
                            v-else-if="row.accuracy_percent != null"
                            class="admin-outcome"
                            :class="accuracyToneClass(row.accuracy_percent)"
                          >{{ t('admin.accuracy', { n: Number(row.accuracy_percent) }) }}</span>
                          <time>{{ formatDateShort(row.occurred_at) || formatRelative(row.occurred_at) }}</time>
                        </div>
                      </div>
                      <span class="admin-activity-card__cta">
                        <span>{{ activityActionLabel(row) }}</span>
                        <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                      </span>
                    </a>
                  </li>
                </ul>
              </section>
            </div>
          </div>
        </aside>
      </div>
    </Teleport>

    <!-- Create modal -->
    <div
      v-if="createOpen"
      class="admin-modal-root"
      role="dialog"
      aria-modal="true"
      :aria-label="t('admin.drawer_create_title')"
      tabindex="-1"
      @keydown="onAdminModalKeydown($event, { containerRef: 'createModalPanel', open: createOpen, onClose: closeCreateModal })"
    >
      <div class="admin-modal__backdrop" aria-hidden="true"></div>
      <div ref="createModalPanel" class="admin-modal">
        <header class="admin-modal__head">
          <h2>{{ t('admin.drawer_create_title') }}</h2>
          <button type="button" class="admin-icon-btn" :aria-label="t('admin.drawer_close')" @click="createOpen = false">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </header>
        <form class="admin-form" @submit.prevent="createUser">
          <label>
            <span>{{ t('admin.field_name') }}</span>
            <input v-model.trim="createForm.name" type="text" required maxlength="120">
          </label>
          <label>
            <span>{{ t('admin.field_email') }}</span>
            <input v-model.trim="createForm.email" type="email" required maxlength="255">
          </label>
          <label>
            <span>{{ t('admin.field_subscription_tier') }}</span>
            <select v-model="createForm.subscription_tier">
              <option v-for="tier in tierOptions" :key="tier" :value="tier">
                {{ tierLabel(tier) }}
              </option>
            </select>
          </label>
          <label v-if="createForm.subscription_tier === 'premium' || createForm.subscription_tier === 'pro'">
            <span>{{ t('admin.subscription_expiry') }}</span>
            <input v-model="createForm.complimentary_until" type="date" :min="subscriptionMinDate" required>
            <span class="admin-muted">{{ t('admin.subscription_separate_note') }}</span>
          </label>
          <label>
            <span>{{ t('admin.add_user_note') }}</span>
            <textarea v-model.trim="createForm.note" rows="3" maxlength="500"></textarea>
          </label>
          <p v-if="createError" class="admin-form__error" role="alert">{{ createError }}</p>
          <div class="admin-form__actions">
            <button type="button" class="admin-btn admin-btn--ghost" @click="createOpen = false">{{ t('admin.cancel') }}</button>
            <button type="submit" class="admin-btn admin-btn--primary" :disabled="createSaving">
              {{ createSaving ? t('admin.saving') : t('admin.create_user') }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <div
      v-if="bulkEmailOpen"
      class="admin-modal-root"
      role="dialog"
      aria-modal="true"
      :aria-label="t('admin.bulk_email_title')"
      tabindex="-1"
      @keydown="onAdminModalKeydown($event, { containerRef: 'bulkEmailModalPanel', open: bulkEmailOpen, onClose: closeBulkEmailModal })"
    >
      <div class="admin-modal__backdrop" aria-hidden="true" @click="closeBulkEmailModal"></div>
      <div ref="bulkEmailModalPanel" class="admin-modal">
        <header class="admin-modal__head">
          <h2>{{ t('admin.bulk_email_title') }}</h2>
        </header>
        <p class="admin-muted">{{ t('admin.bulk_email_body', { count: bulkEmailEligible }) }}</p>
        <label>
          <span>{{ t('admin.bulk_email_confirm_input') }}</span>
          <input v-model="bulkEmailConfirmInput" type="number" min="0" inputmode="numeric">
        </label>
        <p v-if="bulkEmailError" class="admin-form__error" role="alert">{{ bulkEmailError }}</p>
        <div class="admin-form__actions">
          <button type="button" class="admin-btn admin-btn--ghost" @click="closeBulkEmailModal">{{ t('admin.cancel') }}</button>
          <button type="button" class="admin-btn admin-btn--primary" :disabled="bulkEmailBusy" @click="confirmBulkEmail">
            {{ bulkEmailBusy ? t('admin.registered_users.broadcast_sending') : t('admin.bulk_email_send') }}
          </button>
        </div>
      </div>
    </div>

    <!-- Delete confirm modal -->
    <div
      v-if="deleteOpen"
      class="admin-modal-root"
      role="dialog"
      aria-modal="true"
      :aria-label="deleteModalTitle"
      tabindex="-1"
      @keydown="onAdminModalKeydown($event, { containerRef: 'deleteModalPanel', open: deleteOpen, onClose: closeDeleteModal })"
    >
      <div class="admin-modal__backdrop" aria-hidden="true"></div>
      <div ref="deleteModalPanel" class="admin-modal admin-modal--delete">
        <header class="admin-modal__head">
          <h2>{{ deleteModalTitle }}</h2>
          <button type="button" class="admin-icon-btn" :aria-label="t('admin.drawer_close')" @click="closeDeleteModal">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </header>
        <p v-if="deleteMode === 'force'" class="admin-form__error">{{ t('admin.permanent_delete_user_warning') }}</p>
        <p class="admin-muted">{{ deleteModalPrompt }}</p>
        <label>
          <span>{{ t('admin.delete_type_name', { name: deleteTargetName }) }}</span>
          <input v-model.trim="deleteConfirmName" type="text" autocomplete="off">
        </label>
        <p v-if="formError" class="admin-form__error" role="alert">{{ formError }}</p>
        <div class="admin-form__actions">
          <button type="button" class="admin-btn admin-btn--ghost" @click="closeDeleteModal">{{ t('admin.cancel') }}</button>
          <button
            type="button"
            class="admin-btn admin-btn--danger"
            :disabled="deletingUser || !deleteConfirmReady"
            @click="confirmDeleteUser"
          >
            {{ deletingUser ? t('admin.saving') : deleteModalSubmitLabel }}
          </button>
        </div>
      </div>
    </div>

    <!-- Floating bulk actions (fixed; kept in console for theme tokens) -->
    <Transition name="admin-bulkbar" mode="out-in">
      <div
        v-if="directoryTab === 'learners' && selectedIds.length"
        key="learners-bulk"
        class="admin-bulkbar-float"
        role="toolbar"
        :aria-label="t('admin.bulk_selected', { n: selectedIds.length })"
      >
        <div class="admin-bulkbar-float__inner">
          <div class="admin-bulkbar-float__header">
            <span class="admin-bulkbar-float__count">
              {{ t('admin.bulk_selected', { n: selectedIds.length }) }}
            </span>
            <button
              type="button"
              class="admin-bulkbar-float__close"
              :aria-label="t('admin.bulk_dismiss')"
              @click="selectedIds = []"
            >
              <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
          </div>
          <p
            v-if="!learnersBulkDeletedView"
            class="admin-bulkbar-float__hint"
          >
            {{ t('admin.bulk_permanent_delete_hint') }}
          </p>
          <div class="admin-bulkbar-float__actions">
            <template v-if="learnersBulkDeletedView">
              <button
                type="button"
                class="admin-btn admin-btn--danger admin-btn--sm admin-bulkbar-float__btn admin-bulkbar-float__btn--primary-danger"
                data-testid="admin-bulk-permanent-delete"
                :disabled="bulkBusy"
                @click="bulkPermanentDelete"
              >
                {{ t('admin.bulk_permanent_delete') }}
              </button>
              <button
                type="button"
                class="admin-btn admin-btn--sm admin-bulkbar-float__btn"
                :disabled="bulkBusy"
                @click="exportSelectedCsv"
              >
                {{ t('admin.bulk_export_selected') }}
              </button>
            </template>
            <template v-else>
              <button
                type="button"
                class="admin-btn admin-btn--sm admin-bulkbar-float__btn"
                :disabled="bulkBusy"
                @click="bulkSendEmail"
              >
                {{ t('admin.bulk_message_selected') }}
              </button>
              <div class="admin-bulkbar-float__sub">
                <select
                  v-model="bulkStatus"
                  class="admin-toolbar__select admin-bulkbar-float__select"
                  :aria-label="t('admin.bulk_change_subscription')"
                >
                  <option v-for="status in subscriptionOptions" :key="status" :value="status">
                    {{ subscriptionLabel(status) }}
                  </option>
                </select>
                <button
                  type="button"
                  class="admin-btn admin-btn--sm admin-bulkbar-float__btn"
                  :disabled="bulkBusy"
                  @click="runBulkStatus"
                >
                  {{ t('admin.bulk_change_subscription') }}
                </button>
              </div>
              <button
                type="button"
                class="admin-btn admin-btn--danger admin-btn--sm admin-bulkbar-float__btn"
                :disabled="bulkBusy"
                @click="bulkDeactivate"
              >
                {{ t('admin.bulk_deactivate_short') }}
              </button>
              <button
                type="button"
                class="admin-btn admin-btn--danger admin-btn--sm admin-bulkbar-float__btn"
                data-testid="admin-bulk-soft-delete"
                :disabled="bulkBusy"
                @click="bulkSoftDeleteUsers"
              >
                {{ t('admin.bulk_delete_short') }}
              </button>
              <button
                type="button"
                class="admin-btn admin-btn--sm admin-bulkbar-float__btn"
                :disabled="bulkBusy"
                @click="exportSelectedCsv"
              >
                {{ t('admin.bulk_export_selected') }}
              </button>
            </template>
          </div>
        </div>
      </div>
      <div
        v-else-if="directoryTab === 'feedback' && selectedFeedbackIds.length"
        key="feedback-bulk"
        class="admin-bulkbar-float"
        role="toolbar"
        :aria-label="t('admin.bulk_selected', { n: selectedFeedbackIds.length })"
      >
        <div class="admin-bulkbar-float__inner">
          <div class="admin-bulkbar-float__header">
            <span class="admin-bulkbar-float__count">
              {{ t('admin.bulk_selected', { n: selectedFeedbackIds.length }) }}
            </span>
            <button
              type="button"
              class="admin-bulkbar-float__close"
              :aria-label="t('admin.bulk_dismiss')"
              @click="selectedFeedbackIds = []"
            >
              <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
          </div>
          <div class="admin-bulkbar-float__actions">
            <button
              type="button"
              class="admin-btn admin-btn--danger admin-btn--sm admin-bulkbar-float__btn admin-bulkbar-float__btn--primary-danger"
              :disabled="bulkBusy || !!feedbackDeletingId"
              @click="askBulkDeleteFeedback"
            >
              {{ t('admin.feedback.bulkDelete') }}
            </button>
          </div>
        </div>
      </div>
      <div
        v-else-if="directoryTab === 'waiting' && selectedWaitingIds.length"
        key="waiting-bulk"
        class="admin-bulkbar-float"
        role="toolbar"
        :aria-label="t('admin.bulk_selected', { n: selectedWaitingIds.length })"
      >
        <div class="admin-bulkbar-float__inner">
          <div class="admin-bulkbar-float__header">
            <span class="admin-bulkbar-float__count">
              {{ t('admin.bulk_selected', { n: selectedWaitingIds.length }) }}
            </span>
            <button
              type="button"
              class="admin-bulkbar-float__close"
              :aria-label="t('admin.bulk_dismiss')"
              @click="selectedWaitingIds = []"
            >
              <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
          </div>
          <div class="admin-bulkbar-float__actions">
            <button
              type="button"
              class="admin-btn admin-btn--danger admin-btn--sm admin-bulkbar-float__btn admin-bulkbar-float__btn--primary-danger"
              :disabled="bulkBusy || !!waitingDeletingId"
              @click="askBulkDeleteWaiting"
            >
              {{ t('admin.waiting_list.bulkDelete') }}
            </button>
          </div>
        </div>
      </div>
    </Transition>

    <!-- Feedback detail modal (inherits admin-console theme tokens) -->
    <div
      v-if="feedbackDetail"
      class="admin-modal-root"
      role="dialog"
      aria-modal="true"
      :aria-label="t('admin.feedback.detailTitle')"
      tabindex="-1"
      @keydown="onAdminModalKeydown($event, { containerRef: 'feedbackDetailModalPanel', open: !!feedbackDetail, onClose: closeFeedbackDetail })"
    >
      <div class="admin-modal__backdrop" aria-hidden="true"></div>
      <div ref="feedbackDetailModalPanel" class="admin-modal admin-modal--feedback">
        <header class="admin-modal__head">
          <div class="admin-modal__head-copy">
            <h2>{{ t('admin.feedback.detailTitle') }} #{{ feedbackDetail.id }}</h2>
            <p class="admin-muted">
              {{ feedbackTypeLabel(feedbackDetail.type) }}
              · {{ feedbackDetail.user?.name || feedbackDetail.user?.email || t('admin.unnamed') }}
            </p>
          </div>
          <button type="button" class="admin-icon-btn" :aria-label="t('common.close')" @click="closeFeedbackDetail">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </header>

        <div class="admin-feedback-detail">
          <p class="admin-feedback-detail__message">{{ feedbackDetail.message }}</p>

          <dl class="admin-feedback-detail__meta">
            <div>
              <dt>{{ t('admin.feedback.colArea') }}</dt>
              <dd>{{ feedbackDetail.route || '—' }}</dd>
            </div>
            <div>
              <dt>{{ t('admin.feedback.colDevice') }}</dt>
              <dd>{{ feedbackDetail.device || '—' }}</dd>
            </div>
            <div>
              <dt>{{ t('admin.feedback.theme') }}</dt>
              <dd>{{ feedbackDetail.theme || '—' }}</dd>
            </div>
            <div>
              <dt>{{ t('admin.feedback.colDate') }}</dt>
              <dd>{{ formatDateShort(feedbackDetail.created_at) || '—' }}</dd>
            </div>
          </dl>

          <form class="admin-form" @submit.prevent="saveFeedbackDetail">
            <label>
              <span>{{ t('admin.feedback.status') }}</span>
              <select v-model="feedbackDetailForm.status">
                <option v-for="status in feedbackStatuses" :key="status" :value="status">
                  {{ feedbackStatusLabel(status) }}
                </option>
              </select>
            </label>
            <label>
              <span>{{ t('admin.feedback.adminNote') }}</span>
              <textarea v-model="feedbackDetailForm.admin_note" rows="3"></textarea>
            </label>
            <p v-if="feedbackDetailError" class="admin-form__error" role="alert">{{ feedbackDetailError }}</p>
            <div class="admin-form__actions admin-form__actions--split">
              <button
                type="button"
                class="admin-btn admin-btn--danger"
                :disabled="feedbackDeletingId === feedbackDetail.id || confirmBusy"
                @click="askDeleteFeedback(feedbackDetail, true)"
              >
                {{ t('admin.feedback.delete') }}
              </button>
              <div class="admin-form__actions-end">
                <button type="button" class="admin-btn admin-btn--ghost" @click="closeFeedbackDetail">
                  {{ t('common.close') }}
                </button>
                <button type="submit" class="admin-btn admin-btn--primary" :disabled="feedbackDetailSaving">
                  {{ feedbackDetailSaving ? t('admin.feedback.saving') : t('admin.feedback.save') }}
                </button>
              </div>
            </div>
          </form>
        </div>
      </div>
    </div>

    <div
      v-if="waitingDetail"
      class="admin-modal-root"
      role="dialog"
      aria-modal="true"
      :aria-label="t('admin.waiting_list.detailTitle')"
      tabindex="-1"
      @keydown="onAdminModalKeydown($event, { containerRef: 'waitingDetailModalPanel', open: !!waitingDetail, onClose: closeWaitingDetail })"
    >
      <div class="admin-modal__backdrop" aria-hidden="true"></div>
      <div ref="waitingDetailModalPanel" class="admin-modal admin-modal--waiting-list">
        <header class="admin-modal__head">
          <div class="admin-modal__head-copy">
            <h2>{{ t('admin.waiting_list.detailTitle') }} #{{ waitingDetail.id }}</h2>
            <p class="admin-muted">{{ waitingDetail.name || t('admin.unnamed') }}</p>
          </div>
          <button type="button" class="admin-icon-btn" :aria-label="t('common.close')" @click="closeWaitingDetail">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </header>
        <div class="admin-feedback-detail">
          <template v-if="waitingDetailMode === 'edit'">
            <form class="admin-form" @submit.prevent="saveWaitingDetail">
              <label>
                <span>{{ t('admin.waiting_list.colName') }}</span>
                <input v-model.trim="waitingEditForm.name" type="text" required maxlength="255">
              </label>
              <label>
                <span>{{ t('admin.waiting_list.colEmail') }}</span>
                <input v-model.trim="waitingEditForm.email" type="email" required maxlength="255">
              </label>
              <p class="admin-muted">
                {{ t('admin.waiting_list.colDate') }}: {{ formatWaitingJoinedAt(waitingDetail) || '—' }}
              </p>
              <p v-if="waitingDetailError" class="admin-form__error" role="alert">{{ waitingDetailError }}</p>
              <div class="admin-form__actions admin-form__actions--split">
                <button
                  type="button"
                  class="admin-btn admin-btn--danger"
                  :disabled="waitingDeletingId === waitingDetail.id || confirmBusy"
                  @click="askDeleteWaiting(waitingDetail, true)"
                >
                  {{ t('admin.waiting_list.delete') }}
                </button>
                <div class="admin-form__actions-end">
                  <button
                    type="button"
                    class="admin-btn admin-btn--ghost"
                    @click="waitingDetailMode = 'view'; hydrateWaitingEditForm(waitingDetail)"
                  >
                    {{ t('admin.cancel') }}
                  </button>
                  <button type="submit" class="admin-btn admin-btn--primary" :disabled="waitingDetailSaving">
                    {{ waitingDetailSaving ? t('admin.waiting_list.saving') : t('admin.waiting_list.save') }}
                  </button>
                </div>
              </div>
            </form>
          </template>
          <template v-else>
            <dl class="admin-feedback-detail__meta">
              <div>
                <dt>{{ t('admin.waiting_list.colId') }}</dt>
                <dd>{{ waitingDetail.id }}</dd>
              </div>
              <div>
                <dt>{{ t('admin.waiting_list.colName') }}</dt>
                <dd>{{ waitingDetail.name || t('admin.unnamed') }}</dd>
              </div>
              <div>
                <dt>{{ t('admin.waiting_list.colEmail') }}</dt>
                <dd>{{ waitingDetail.email }}</dd>
              </div>
              <div>
                <dt>{{ t('admin.waiting_list.colDate') }}</dt>
                <dd>{{ formatWaitingJoinedAt(waitingDetail) || '—' }}</dd>
              </div>
            </dl>
            <div class="waiting-analytics__details">
              <h3>Attribution</h3>
              <p v-if="!waitingDetail.attribution" class="admin-muted">Unknown / unattributed</p>
              <template v-else>
                <div v-for="touch in ['first', 'last']" :key="touch">
                  <h4>{{ touch === 'first' ? 'First touch' : 'Last touch' }}</h4>
                  <dl v-if="waitingDetail.attribution[touch]" class="admin-feedback-detail__meta">
                    <div v-for="(value, key) in waitingDetail.attribution[touch]" :key="key"><dt>{{ key.replace(/_/g, ' ') }}</dt><dd>{{ value }}</dd></div>
                  </dl>
                  <p v-else class="admin-muted">Unknown / unattributed</p>
                </div>
              </template>
            </div>
            <div class="admin-form__actions admin-form__actions--split">
              <button
                v-if="waitingDetail.status === 'archived'"
                type="button"
                class="admin-btn admin-btn--primary"
                :disabled="waitingRestoreBusy"
                @click="restoreWaitingRow(waitingDetail, true)"
              >
                {{ t('admin.waiting_list.restore') }}
              </button>
              <button
                v-else
                type="button"
                class="admin-btn admin-btn--danger"
                :disabled="waitingDeletingId === waitingDetail.id || confirmBusy"
                @click="askDeleteWaiting(waitingDetail, true)"
              >
                {{ t('admin.waiting_list.delete') }}
              </button>
              <div class="admin-form__actions-end">
                  <button
                    type="button"
                    class="admin-btn admin-btn--ghost"
                    @click="waitingDetailMode = 'edit'; hydrateWaitingEditForm(waitingDetail)"
                  >
                  {{ t('admin.waiting_list.edit') }}
                </button>
                <button type="button" class="admin-btn admin-btn--ghost" @click="closeWaitingDetail">
                  {{ t('common.close') }}
                </button>
              </div>
            </div>
          </template>
        </div>
      </div>
    </div>

    <!-- Action confirm modal (reset / deactivate / delete feedback) -->
    <div
      v-if="confirmOpen"
      class="admin-modal-root"
      role="dialog"
      aria-modal="true"
      :aria-label="confirmTitle"
      tabindex="-1"
      @keydown="onAdminModalKeydown($event, { containerRef: 'confirmModalPanel', open: confirmOpen, onClose: closeConfirmModal })"
    >
      <div class="admin-modal__backdrop" aria-hidden="true"></div>
      <div ref="confirmModalPanel" class="admin-modal">
        <header class="admin-modal__head">
          <h2>{{ confirmTitle }}</h2>
          <button type="button" class="admin-icon-btn" :aria-label="t('admin.drawer_close')" @click="closeConfirmModal">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </header>
        <p class="admin-muted">{{ confirmMessage }}</p>
        <div class="admin-form__actions">
          <button type="button" class="admin-btn admin-btn--ghost" @click="closeConfirmModal">{{ t('admin.cancel') }}</button>
          <button
            type="button"
            class="admin-btn"
            :class="confirmIsDanger ? 'admin-btn--danger' : 'admin-btn--primary'"
            :disabled="confirmBusy"
            @click="runConfirmAction"
          >
            {{ confirmBusy ? t('admin.saving') : confirmConfirmLabel }}
          </button>
        </div>
      </div>
    </div>

    <Teleport to="body">
      <div
        v-if="rowMenuId && rowMenuRow"
        class="admin-row-menu__panel admin-row-menu__panel--float"
        role="menu"
        :style="floatMenuStyle"
        @click.stop
      >
        <button type="button" role="menuitem" @click="askResetPassword(rowMenuRow)">
          {{ t('admin.action_reset_password') }}
        </button>
        <a role="menuitem" :href="`mailto:${rowMenuRow.email}`" @click="rowMenuId = null">
          {{ t('admin.action_send_email') }}
        </a>
        <button
          v-if="isDeleted(rowMenuRow)"
          type="button"
          role="menuitem"
          @click="confirmRestoreUser(rowMenuRow)"
        >
          {{ t('admin.action_restore') }}
        </button>
        <button
          v-if="isDeleted(rowMenuRow)"
          type="button"
          role="menuitem"
          class="is-danger"
          :disabled="Number(rowMenuRow.id) === ownerId"
          @click="openForceDeleteModalForRow(rowMenuRow)"
        >
          {{ t('admin.permanent_delete_user') }}
        </button>
        <button
          v-if="!isDeleted(rowMenuRow)"
          type="button"
          role="menuitem"
          class="is-danger"
          :disabled="Number(rowMenuRow.id) === ownerId || rowMenuRow.subscription_status === 'canceled'"
          @click="askDeactivate(rowMenuRow)"
        >
          {{ t('admin.action_deactivate') }}
        </button>
        <button type="button" role="menuitem" @click="viewAsLearner">
          {{ t('admin.action_view_as_learner') }}
        </button>
      </div>
      <div
        v-else-if="feedbackMenuId && feedbackMenuRow"
        class="admin-row-menu__panel admin-row-menu__panel--float"
        role="menu"
        :style="floatMenuStyle"
        @click.stop
      >
        <button
          type="button"
          role="menuitem"
          @click="openFeedbackDetail(feedbackMenuRow.id); feedbackMenuId = null"
        >
          {{ t('admin.feedback.view') }}
        </button>
        <button
          type="button"
          role="menuitem"
          class="is-danger"
          :disabled="feedbackDeletingId === feedbackMenuRow.id"
          @click="askDeleteFeedback(feedbackMenuRow)"
        >
          {{ t('admin.feedback.delete') }}
        </button>
      </div>
    </Teleport>
  </main>
</template>

<script>
import { adminApi } from '../scripts/api/admin'
import {
  FEEDBACK_LIVE_POLL_MS,
  FEEDBACK_SUBMITTED_EVENT,
  trackLatestFeedbackId,
} from '../scripts/admin/feedbackLiveSync'
import AccessibleTooltip from '../components/shared/AccessibleTooltip.vue'
import DashIconButton from '../components/shared/DashIconButton.vue'
import NetworkFallback from '../components/NetworkFallback.vue'
import WaitingListAnalytics from '../components/WaitingListAnalytics.vue'
import RegisteredUserBroadcastEmail from '../components/RegisteredUserBroadcastEmail.vue'
import { classifyRequestFailure, subscribeNetworkStatus } from '../utils/networkStatus'
import { messageFromRequestError, pushAppToast } from '../utils/appToast'
import { formatAppDate, unwrapLocale } from '../utils/i18nFormat'
import { handleModalKeydown } from '../utils/modalFocus.js'
import './AdminDashboard.css'

const emptyEdit = () => ({
  name: '',
  email: '',
  subscription_status: 'none',
})

const emptyCreate = () => ({
  name: '',
  email: '',
  subscription_tier: 'none',
  complimentary_until: '',
  note: '',
})

export default {
  name: 'AdminDashboard',
  components: { AccessibleTooltip, DashIconButton, NetworkFallback, WaitingListAnalytics, RegisteredUserBroadcastEmail },
  props: {
    auth: { type: Object, default: () => ({}) },
    initialData: { type: Object, default: null },
  },
  data() {
    const initial = this.sanitizePayload(this.initialData)
    return {
      data: initial,
      bootLoading: !initial,
      bootError: false,
      failureKind: 'failure',
      refreshing: false,
      chartDays: Number(initial?.meta?.chart_days) === 7 ? 7 : 30,
      users: [],
      usersTotal: 0,
      usersPage: 1,
      usersPerPage: 25,
      usersTotalPages: 1,
      usersLoading: false,
      usersError: false,
      usersRequestId: 0,
      searchTimer: null,
      filters: { q: '', activity: '', progress: '', account: 'all', plan: '' },
      subscriptionOverview: null,
      subscriptionOverviewError: false,
      subscriptionDetail: null,
      subscriptionLoading: false,
      subscriptionBusy: false,
      subscriptionError: '',
      subscriptionForm: { tier: 'premium', until: '', pending: '' },
      sortKey: 'created',
      sortDir: 'desc',
      directoryTab: 'learners',
      feedbackItems: [],
      feedbackTotal: 0,
      feedbackPage: 1,
      feedbackTotalPages: 1,
      feedbackLoading: false,
      feedbackError: '',
      feedbackFilters: { q: '', status: '', type: '' },
      feedbackSearchTimer: null,
      feedbackDetail: null,
      feedbackDetailForm: { status: 'new', admin_note: '' },
      feedbackDetailSaving: false,
      feedbackDetailError: '',
      feedbackDeletingId: null,
      feedbackMenuId: null,
      selectedFeedbackIds: [],
      floatMenuStyle: { top: '0px', left: '0px' },
      feedbackDeleteFromModal: false,
      feedbackSyncCursor: 0,
      feedbackLiveTimer: null,
      feedbackLiveInFlight: false,
      feedbackTypes: ['suggestion', 'bug', 'ai_recitation', 'design', 'other'],
      feedbackStatuses: ['new', 'reviewing', 'planned', 'resolved', 'closed'],
      waitingItems: [],
      waitingTotal: null,
      waitingPage: 1,
      waitingTotalPages: 1,
      waitingLoading: false,
      waitingError: '',
      waitingFilters: { q: '', archived: false },
      waitingArchivedTotal: null,
      waitingSearchTimer: null,
      waitingDetail: null,
      waitingDetailMode: 'view',
      waitingEditForm: { name: '', email: '' },
      waitingDetailSaving: false,
      waitingDetailError: '',
      waitingDeletingId: null,
      waitingRestoreBusy: false,
      waitingImportBusy: false,
      waitingSyncBusy: false,
      selectedWaitingIds: [],
      waitingDeleteFromModal: false,
      syncTimer: null,
      syncInFlight: false,
      rowMenuId: null,
      selectedUserId: null,
      selectedIds: [],
      bulkStatus: 'active',
      bulkBusy: false,
      detail: null,
      detailLoading: false,
      detailError: false,
      detailRequestId: 0,
      detailCache: {},
      expandedSurah: null,
      expandedCardIds: {},
      editForm: emptyEdit(),
      editFormBaseline: emptyEdit(),
      formSaving: false,
      formError: '',
      deletingUser: false,
      restoringUser: false,
      drawerOpen: false,
      createOpen: false,
      createForm: emptyCreate(),
      createSaving: false,
      createError: '',
      deleteOpen: false,
      bulkEmailTargetIds: [],
      bulkEmailOpen: false,
      bulkEmailConfirmInput: '',
      bulkEmailEligible: 0,
      bulkEmailBusy: false,
      bulkEmailError: '',
      aiReciteLimitDraft: '',
      aiReciteLimitSaving: false,
      aiReciteLimitError: '',
      deleteMode: 'soft',
      deleteConfirmName: '',
      confirmOpen: false,
      confirmKind: '',
      confirmRow: null,
      confirmBusy: false,
      subscriptionOptions: ['none', 'trialing', 'active', 'canceled', 'past_due'],
      tierOptions: ['none', 'free', 'premium', 'pro'],
    }
  },
  computed: {
    ownerId() {
      return Number(this.auth?.id || 0)
    },
    greetingName() {
      const name = String(this.auth?.name || this.data?.meta?.greeting_name || '').trim()
      return name || this.t('admin.dear_friend')
    },
    isSelfSelected() {
      return !!this.selectedUserId && Number(this.selectedUserId) === this.ownerId
    },
    contactInboxUrl() {
      return this.auth?.contact_inbox_url || this.data?.contacts?.view_all_href || '/admin/contact-messages'
    },
    growthUrl() {
      return this.auth?.growth_url || '/admin/growth'
    },
    canViewPrivateBeta() {
      return this.auth?.can_view_private_beta === true
    },
    privateBetaUrl() {
      return this.auth?.private_beta_url || ''
    },
    canManageWaitlistLaunchEmail() {
      return this.data?.meta?.capabilities?.waitlist_launch_email === true
    },
    canManageRegisteredUserBroadcastEmail() {
      return this.data?.meta?.capabilities?.registered_user_broadcast_email === true
    },
    canViewUserAiReciteUsage() {
      return this.data?.meta?.capabilities?.user_ai_recite_usage === true
    },
    waitingSnapshotCount() {
      const metric = this.data?.snapshot?.waiting_list_total
      if (metric?.available === false || metric?.value == null) return null
      return Number(metric.value)
    },
    waitingArchivedSnapshot() {
      return Number(this.data?.snapshot?.waiting_list_total?.archived || 0)
    },
    waitingArchivedCount() {
      const fromList = this.waitingArchivedTotal
      if (Number.isFinite(fromList) && fromList > 0) return Number(fromList)
      return this.waitingArchivedSnapshot
    },
    waitingArchivedBanner() {
      if (this.waitingFilters.archived || this.waitingArchivedCount <= 0) return ''
      return this.t('admin.waiting_list.archivedBanner', { n: this.waitingArchivedCount })
    },
    waitingEmptyDiagnostic() {
      if (this.waitingStorageMismatchMessage || this.waitingArchivedCount > 0) return ''
      if (this.waitingLoading || this.waitingError) return ''
      if (this.waitingTotal == null || this.waitingTotal > 0) return ''
      const db = this.data?.snapshot?.waiting_list_total?.database
        || this.data?.meta?.waiting_list_storage?.database
        || ''
      return this.t('admin.waiting_list.emptyDiagnostic', { database: db || '—' })
    },
    waitingStorageMeta() {
      return this.data?.meta?.waiting_list_storage || null
    },
    waitingStorageMismatchMessage() {
      const storage = this.waitingStorageMeta
      if (!storage?.misconfigured) return ''
      return this.t('admin.waiting_list.storage_mismatch', {
        count: Number(storage.alternate_count || 0),
        database: storage.alternate_database || '',
      })
    },
    waitingCanSyncAlternate() {
      return Boolean(this.waitingStorageMeta?.can_sync_alternate)
    },
    waitingSyncAlternateLabel() {
      const database = this.waitingStorageMeta?.alternate_database || 'alternate'
      return this.t('admin.waiting_list.syncAlternate', { database })
    },
    snapshotCards() {
      const snapshot = this.data?.snapshot || {}
      const waitingMetric = snapshot.waiting_list_total
      const waitingStorageError = waitingMetric?.storage_error
      const waitingValue = waitingMetric?.available === false || waitingMetric?.value == null
        ? null
        : Number(waitingMetric.value)
      const waitingLoadError = waitingStorageError === 'misconfigured'
        ? this.waitingStorageMismatchMessage
        : waitingStorageError === 'unavailable'
          ? this.t('admin.waiting_list.storage_unavailable')
          : null
      return [
        {
          key: 'users_total',
          label: this.t('admin.metric_users'),
          value: Number(snapshot.users_total?.value || 0),
          action: 'users',
          toneClass: 'admin-kpi--users',
          icon: 'bi bi-people-fill',
          trendLabel: this.formatTrend(snapshot.users_total),
          trendDir: this.trendDir(snapshot.users_total),
        },
        {
          key: 'feedback_open',
          label: this.t('admin.metric_feedback'),
          value: Number(snapshot.feedback_open?.value || 0),
          action: 'feedback',
          toneClass: 'admin-kpi--feedback',
          icon: 'bi bi-chat-left-text-fill',
          trendLabel: this.formatTrend(snapshot.feedback_open),
          trendDir: this.trendDir(snapshot.feedback_open),
        },
        {
          key: 'waiting_list_total',
          label: this.t('admin.metric_waiting_list'),
          value: Number.isFinite(waitingValue) ? waitingValue : null,
          error: Boolean(waitingLoadError) || waitingMetric?.available === false || !Number.isFinite(waitingValue),
          errorMessage: waitingLoadError,
          action: 'waiting',
          toneClass: 'admin-kpi--waiting',
          icon: 'bi bi-hourglass-split',
          trendLabel: waitingMetric?.available === false
            ? null
            : (waitingMetric?.archived > 0 && waitingValue === 0
              ? this.t('admin.waiting_list.archivedKpiHint', { n: Number(waitingMetric.archived) })
              : this.formatTrend(snapshot.waiting_list_total)),
          trendDir: waitingMetric?.available === false ? null : this.trendDir(snapshot.waiting_list_total),
        },
        {
          key: 'sessions_completed',
          label: this.t('admin.metric_sessions'),
          value: Number(snapshot.sessions_completed?.value || 0),
          action: 'users',
          toneClass: 'admin-kpi--sessions',
          icon: 'bi bi-journal-check',
          trendLabel: this.formatTrend(snapshot.sessions_completed),
          trendDir: this.trendDir(snapshot.sessions_completed),
        },
      ]
    },
    feedbackOpenCount() {
      return Number(this.data?.snapshot?.feedback_open?.value || 0)
    },
    directoryHeading() {
      if (this.directoryTab === 'feedback') {
        return {
          kicker: this.t('admin.feedback_kicker'),
          icon: 'bi-chat-left-text-fill',
          title: this.t('admin.feedback_title'),
          count: this.feedbackTotal,
          subtitle: this.t('admin.feedback_subtitle'),
        }
      }
      if (this.directoryTab === 'waiting') {
        return {
          kicker: this.t('admin.waiting_list_kicker'),
          icon: 'bi-hourglass-split',
          title: this.t('admin.waiting_list_title'),
          count: this.waitingTotal ?? this.waitingSnapshotCount,
          subtitle: this.t('admin.waiting_list_subtitle'),
        }
      }
      return {
        kicker: this.t('admin.learners_title'),
        icon: 'bi-people-fill',
        title: this.t('admin.users_title'),
        count: this.usersTotal,
        subtitle: this.t('admin.users_subtitle'),
      }
    },
    allVisibleSelected() {
      return this.users.length > 0 && this.users.every((row) => this.selectedIds.includes(row.id))
    },
    filtersActive() {
      return this.activeFilterCount > 0
    },
    activeFilterCount() {
      let count = 0
      if (this.filters.q) count += 1
      if (this.filters.plan) count += 1
      if (this.filters.account && this.filters.account !== 'all') count += 1
      if (this.filters.activity) count += 1
      if (this.filters.progress) count += 1
      if (this.sortKey !== 'created' || this.sortDir !== 'desc') count += 1
      return count
    },
    subscriptionCards() {
      return Array.isArray(this.subscriptionOverview?.cards) ? this.subscriptionOverview.cards : []
    },
    subscriptionMinDate() {
      return new Date().toISOString().slice(0, 10)
    },
    subscriptionConfirmText() {
      const pending = this.subscriptionForm.pending
      if (pending === 'revoke') return this.t('admin.subscription_confirm_revoke')
      if (pending === 'reset') return this.t('admin.subscription_confirm_reset')
      if (pending === 'expiry') return this.t('admin.subscription_confirm_expiry')
      return this.t('admin.subscription_confirm_grant')
    },
    selectedListRow() {
      if (!this.selectedUserId) return null
      return this.users.find((row) => Number(row.id) === Number(this.selectedUserId)) || null
    },
    detailStats() {
      const listRow = this.selectedListRow
      const stats = this.detail?.stats || {}
      const user = this.detail?.user || {}
      const memorised = Number(
        listRow?.memorised_ayahs ?? stats.memorised_ayahs ?? user.memorised_ayahs ?? 0
      )
      const sessions = Number(
        listRow?.sessions_completed ?? stats.sessions_completed ?? user.sessions_completed ?? 0
      )
      const aiChecks = Number(listRow?.ai_checks ?? stats.ai_checks ?? user.ai_checks ?? 0)
      const accuracy = listRow?.avg_ai_accuracy ?? stats.avg_ai_accuracy ?? user.avg_ai_accuracy ?? null
      return [
        { key: 's', value: this.sessionsLabel(sessions), label: this.t('admin.col_sessions'), empty: sessions <= 0 },
        { key: 'm', value: this.memorisedLabel(memorised), label: this.t('admin.col_memorised'), empty: memorised <= 0 },
        { key: 'ai', value: aiChecks > 0 ? aiChecks : this.t('admin.empty_ai_checks'), label: this.t('admin.chart_ai'), empty: aiChecks <= 0 },
        {
          key: 'acc',
          value: accuracy != null ? this.t('admin.accuracy', { n: Number(accuracy) }) : this.t('admin.empty_accuracy'),
          label: this.t('admin.col_accuracy'),
          empty: accuracy == null,
        },
      ]
    },
    detailRecentActivity() {
      const sessions = (this.detail?.recent_sessions || []).map((row) => ({
        ...row,
        kind: 'session',
        key: `s-${row.id}`,
      }))
      const aiChecks = (this.detail?.recent_ai_checks || []).map((row) => ({
        ...row,
        kind: 'ai',
        key: `a-${row.id}`,
      }))
      return [...sessions, ...aiChecks]
        .sort((a, b) => {
          const aTime = Date.parse(a.occurred_at || '') || 0
          const bTime = Date.parse(b.occurred_at || '') || 0
          return bTime - aTime
        })
        .slice(0, 4)
    },
    confirmTitle() {
      if (this.confirmKind === 'reset') return this.t('admin.action_reset_password')
      if (this.confirmKind === 'deactivate') return this.t('admin.action_deactivate')
      if (this.confirmKind === 'delete_feedback') return this.t('admin.feedback.delete')
      if (this.confirmKind === 'bulk_delete_feedback') return this.t('admin.feedback.bulkDelete')
      if (this.confirmKind === 'delete_waiting') return this.t('admin.waiting_list.delete')
      if (this.confirmKind === 'bulk_delete_waiting') return this.t('admin.waiting_list.bulkDelete')
      if (this.confirmKind === 'restore_all_waiting') return this.t('admin.waiting_list.restoreAllArchived')
      if (this.confirmKind === 'sync_alternate_waiting') return this.t('admin.waiting_list.syncAlternate')
      return ''
    },
    confirmMessage() {
      const email = this.confirmRow?.email || ''
      if (this.confirmKind === 'reset') {
        return this.t('admin.action_reset_password_confirm', { email })
      }
      if (this.confirmKind === 'deactivate') {
        return this.t('admin.action_deactivate_confirm', { email })
      }
      if (this.confirmKind === 'delete_feedback') {
        return this.t('admin.feedback.deleteConfirm')
      }
      if (this.confirmKind === 'bulk_delete_feedback') {
        return this.t('admin.feedback.bulkDeleteConfirm', { n: this.selectedFeedbackIds.length })
      }
      if (this.confirmKind === 'delete_waiting') {
        const name = this.confirmRow?.name || this.t('admin.unnamed')
        return this.t('admin.waiting_list.deleteConfirm', { name })
      }
      if (this.confirmKind === 'bulk_delete_waiting') {
        return this.t('admin.waiting_list.bulkDeleteConfirm', { n: this.selectedWaitingIds.length })
      }
      if (this.confirmKind === 'restore_all_waiting') {
        return this.t('admin.waiting_list.restoreAllConfirm', {
          n: this.waitingArchivedCount || this.waitingTotal || 0,
        })
      }
      if (this.confirmKind === 'sync_alternate_waiting') {
        const storage = this.waitingStorageMeta || {}
        const count = Number(storage.alternate_count || 0) + Number(storage.alternate_archived_count || 0)
        return this.t('admin.waiting_list.syncAlternateConfirm', {
          count,
          database: storage.alternate_database || '',
        })
      }
      return ''
    },
    confirmIsDanger() {
      return ['deactivate', 'delete_feedback', 'bulk_delete_feedback', 'delete_waiting', 'bulk_delete_waiting'].includes(this.confirmKind)
    },
    confirmConfirmLabel() {
      if (this.confirmKind === 'delete_feedback' || this.confirmKind === 'bulk_delete_feedback') {
        return this.t('admin.feedback.delete')
      }
      if (this.confirmKind === 'delete_waiting' || this.confirmKind === 'bulk_delete_waiting') {
        return this.t('admin.waiting_list.delete')
      }
      if (this.confirmKind === 'restore_all_waiting') {
        return this.t('admin.waiting_list.restoreAllArchived')
      }
      if (this.confirmKind === 'sync_alternate_waiting') {
        return this.t('admin.waiting_list.syncAlternate')
      }
      return this.confirmTitle
    },
    rowMenuRow() {
      return this.users.find((row) => row.id === this.rowMenuId) || null
    },
    feedbackMenuRow() {
      return this.feedbackItems.find((row) => row.id === this.feedbackMenuId) || null
    },
    allVisibleWaitingSelected() {
      return this.waitingItems.length > 0
        && this.waitingItems.every((row) => this.selectedWaitingIds.includes(row.id))
    },
    allVisibleFeedbackSelected() {
      return this.feedbackItems.length > 0
        && this.feedbackItems.every((row) => this.selectedFeedbackIds.includes(row.id))
    },
    editFormDirty() {
      const baseline = this.editFormBaseline
      return (
        this.editForm.name !== baseline.name
        || this.editForm.email !== baseline.email
        || this.editForm.subscription_status !== baseline.subscription_status
      )
    },
    deleteTargetName() {
      return this.detail?.user?.name || this.selectedListRow?.name || ''
    },
    deleteModalTitle() {
      return this.deleteMode === 'force'
        ? this.t('admin.permanent_delete_user')
        : this.t('admin.delete_user')
    },
    deleteModalPrompt() {
      const name = this.deleteTargetName || this.t('admin.unnamed')
      return this.deleteMode === 'force'
        ? this.t('admin.permanent_delete_user_prompt', { name })
        : this.t('admin.delete_user_prompt', { name })
    },
    deleteModalSubmitLabel() {
      return this.deleteMode === 'force'
        ? this.t('admin.permanent_delete_user')
        : this.t('admin.delete_user')
    },
    deleteConfirmReady() {
      const target = this.deleteTargetName
      return target !== '' && this.deleteConfirmName === target
    },
    learnersBulkDeletedView() {
      return this.filters.account === 'deleted'
    },
    pageNumbers() {
      const total = this.usersTotalPages
      const current = this.usersPage
      if (total <= 7) {
        return Array.from({ length: total }, (_, index) => index + 1)
      }
      let start = Math.max(1, current - 3)
      let end = Math.min(total, start + 6)
      start = Math.max(1, end - 6)
      return Array.from({ length: end - start + 1 }, (_, index) => start + index)
    },
    feedbackPageNumbers() {
      const total = this.feedbackTotalPages
      const current = this.feedbackPage
      if (total <= 7) {
        return Array.from({ length: total }, (_, index) => index + 1)
      }
      let start = Math.max(1, current - 3)
      let end = Math.min(total, start + 6)
      start = Math.max(1, end - 6)
      return Array.from({ length: end - start + 1 }, (_, index) => start + index)
    },
    waitingPageNumbers() {
      const total = this.waitingTotalPages
      const current = this.waitingPage
      if (total <= 7) {
        return Array.from({ length: total }, (_, index) => index + 1)
      }
      let start = Math.max(1, current - 3)
      let end = Math.min(total, start + 6)
      start = Math.max(1, end - 6)
      return Array.from({ length: end - start + 1 }, (_, index) => start + index)
    },
  },
  mounted() {
    this.boot(true)
    this.startLiveSync()
    this.startFeedbackLiveSync()
    document.addEventListener('click', this.onDocumentClick)
    document.addEventListener('keydown', this.onDocumentKeydown)
    document.addEventListener('visibilitychange', this.onVisibilityChange)
    this.unsubscribeNetwork = subscribeNetworkStatus((online) => {
      if (online && this.bootError && !this.data) this.boot(true)
    })
  },
  beforeUnmount() {
    if (this.searchTimer) clearTimeout(this.searchTimer)
    if (this.feedbackSearchTimer) clearTimeout(this.feedbackSearchTimer)
    if (this.waitingSearchTimer) clearTimeout(this.waitingSearchTimer)
    this.stopFeedbackLiveSync()
    this.stopLiveSync()
    if (typeof this.unsubscribeNetwork === 'function') this.unsubscribeNetwork()
    document.removeEventListener('click', this.onDocumentClick)
    document.removeEventListener('keydown', this.onDocumentKeydown)
    document.removeEventListener('visibilitychange', this.onVisibilityChange)
  },
  methods: {
    adminKpiAriaLabel(metric) {
      const parts = [metric?.label, metric?.value == null ? null : String(metric.value), metric?.tooltip].filter(Boolean)
      return parts.join('. ')
    },
    sanitizePayload(payload) {
      if (!payload || typeof payload !== 'object') return null
      const owner = Number(payload?.meta?.owner_id || 0)
      if (this.ownerId && owner && owner !== this.ownerId) return null
      return payload
    },
    startLiveSync() {
      this.stopLiveSync()
      this.syncTimer = window.setInterval(() => {
        if (document.visibilityState === 'hidden') return
        this.syncQuiet()
      }, 60000)
    },
    stopLiveSync() {
      if (this.syncTimer) {
        window.clearInterval(this.syncTimer)
        this.syncTimer = null
      }
    },
    startFeedbackLiveSync() {
      this.stopFeedbackLiveSync()
      if (typeof document === 'undefined') return
      this.onFeedbackSubmitted = () => this.pollFeedbackLiveSync()
      this.onFeedbackLiveVisibility = () => {
        if (document.visibilityState === 'visible') this.pollFeedbackLiveSync()
      }
      document.addEventListener('visibilitychange', this.onFeedbackLiveVisibility)
      window.addEventListener(FEEDBACK_SUBMITTED_EVENT, this.onFeedbackSubmitted)
      this.feedbackLiveTimer = window.setInterval(() => this.pollFeedbackLiveSync(), FEEDBACK_LIVE_POLL_MS)
    },
    stopFeedbackLiveSync() {
      if (this.feedbackLiveTimer) {
        window.clearInterval(this.feedbackLiveTimer)
        this.feedbackLiveTimer = null
      }
      if (typeof document !== 'undefined') {
        document.removeEventListener('visibilitychange', this.onFeedbackLiveVisibility)
      }
      if (typeof window !== 'undefined') {
        window.removeEventListener(FEEDBACK_SUBMITTED_EVENT, this.onFeedbackSubmitted)
      }
    },
    bumpFeedbackSyncCursor(items) {
      this.feedbackSyncCursor = Math.max(this.feedbackSyncCursor, trackLatestFeedbackId(items))
    },
    liveNewFeedbackLabel(count) {
      const n = Number(count) || 0
      if (n <= 0) return ''
      const raw = this.t('admin.feedback.liveNew', { count: n })
      if (typeof raw === 'string' && raw.includes('|')) {
        const [one, many] = raw.split('|')
        return (n === 1 ? one : many).replace('{count}', String(n))
      }
      return String(raw).replace('{count}', String(n))
    },
    patchFeedbackSnapshotCounts(data) {
      if (!this.data?.snapshot || !data) return
      const open = Number(data.open_count)
      const total = Number(data.total)
      if (!Number.isFinite(open) && !Number.isFinite(total)) return
      this.data = {
        ...this.data,
        snapshot: {
          ...this.data.snapshot,
          feedback_open: {
            ...(this.data.snapshot.feedback_open || {}),
            ...(Number.isFinite(open) ? { value: open } : {}),
            ...(Number.isFinite(total) ? { total } : {}),
          },
        },
      }
    },
    async pollFeedbackLiveSync() {
      if (typeof document !== 'undefined' && document.visibilityState === 'hidden') return
      if (this.feedbackLiveInFlight) return
      this.feedbackLiveInFlight = true
      try {
        const data = await adminApi.getFeedbackSync(this.feedbackSyncCursor)
        if (!data) return
        if (typeof data.latest_id === 'number') {
          this.feedbackSyncCursor = Math.max(this.feedbackSyncCursor, data.latest_id)
        }
        this.patchFeedbackSnapshotCounts(data)
        if (!data.changed) return

        const incoming = Array.isArray(data.items) ? data.items : []
        if (this.directoryTab === 'feedback') {
          const filtersClear = !this.feedbackFilters.q && !this.feedbackFilters.status && !this.feedbackFilters.type
          if (filtersClear && this.feedbackPage === 1 && incoming.length) {
            const existing = new Set(this.feedbackItems.map((row) => row.id))
            const fresh = incoming.filter((row) => !existing.has(row.id))
            if (fresh.length) {
              this.feedbackItems = [...fresh, ...this.feedbackItems].slice(0, 20)
              this.feedbackTotal += fresh.length
              this.showToast(this.liveNewFeedbackLabel(fresh.length))
            }
          } else if (incoming.length) {
            this.showToast(this.liveNewFeedbackLabel(incoming.length))
            await this.loadFeedback(this.feedbackPage)
          }
        } else if (incoming.length) {
          this.showToast(this.liveNewFeedbackLabel(incoming.length))
        }
      } catch (_) {
        /* ignore live sync errors */
      } finally {
        this.feedbackLiveInFlight = false
      }
    },
    onVisibilityChange() {
      if (document.visibilityState === 'visible') this.syncQuiet()
    },
    async syncQuiet() {
      if (this.syncInFlight) return
      this.syncInFlight = true
      try {
        // Use cached dashboard payload (60s TTL) — reserve fresh=1 for explicit refresh.
        const payload = await adminApi.getDashboard(this.chartDays, { fresh: false })
        const sanitized = this.sanitizePayload(payload)
        if (sanitized) this.data = sanitized
        if (this.directoryTab === 'learners') await this.reloadUsers()
        else if (this.directoryTab === 'waiting') await this.loadWaitingList(this.waitingPage)
        else await this.loadFeedback(this.feedbackPage)
      } catch (_) {
        /* ignore quiet sync errors */
      } finally {
        this.syncInFlight = false
      }
    },
    async boot(force = false) {
      this.bootLoading = !this.data || force
      this.bootError = false
      try {
        const payload = await adminApi.getDashboard(this.chartDays, { fresh: true })
        const sanitized = this.sanitizePayload(payload)
        if (!sanitized) throw new Error('owner mismatch')
        this.data = sanitized
        this.failureKind = 'failure'
        this.chartDays = Number(sanitized?.meta?.chart_days) === 7 ? 7 : 30
        await Promise.all([this.reloadUsers(), this.loadSubscriptionOverview()])
        if (this.directoryTab === 'feedback') await this.loadFeedback(1)
        if (this.directoryTab === 'waiting') await this.loadWaitingList(1)
      } catch (error) {
        console.error(error)
        if (!this.data) {
          this.failureKind = classifyRequestFailure(error)
          this.bootError = true
        }
      } finally {
        this.bootLoading = false
      }
    },
    async refreshAll() {
      this.refreshing = true
      try {
        const payload = await adminApi.getDashboard(this.chartDays, { fresh: true })
        const sanitized = this.sanitizePayload(payload)
        if (sanitized) {
          this.data = sanitized
          this.chartDays = Number(sanitized?.meta?.chart_days) === 7 ? 7 : 30
        }
        await Promise.all([this.reloadUsers(), this.loadSubscriptionOverview()])
        if (this.directoryTab === 'feedback') await this.loadFeedback(this.feedbackPage)
        if (this.directoryTab === 'waiting') {
          await this.loadWaitingList(this.waitingPage)
          await this.$refs.waitingAnalytics?.load()
        }
        if (this.selectedUserId) {
          delete this.detailCache[this.selectedUserId]
          await this.loadDetail(this.selectedUserId)
        }
      } finally {
        this.refreshing = false
      }
    },
    onKpiClick(metric) {
      if (metric.action === 'inbox' && this.contactInboxUrl) {
        window.location.href = this.contactInboxUrl
        return
      }
      if (metric.action === 'feedback') {
        this.setDirectoryTab('feedback')
      } else if (metric.action === 'waiting') {
        this.setDirectoryTab('waiting')
      } else if (metric.action === 'users_active') {
        this.setDirectoryTab('learners')
        this.filters.activity = 'active_7d'
        this.usersPage = 1
        this.reloadUsers()
      } else if (metric.action === 'users') {
        this.setDirectoryTab('learners')
        this.clearFilters()
      }
      this.$nextTick(() => {
        const el = this.$refs.usersSection
        if (el && typeof el.scrollIntoView === 'function') {
          el.scrollIntoView({ behavior: 'smooth', block: 'start' })
        }
      })
    },
    setDirectoryTab(tab) {
      const next = tab === 'feedback' || tab === 'waiting' ? tab : 'learners'
      this.directoryTab = next
      this.rowMenuId = null
      this.feedbackMenuId = null
      if (next === 'feedback') {
        this.selectedIds = []
        this.selectedWaitingIds = []
        this.loadFeedback(1)
      } else if (next === 'waiting') {
        this.selectedIds = []
        this.selectedFeedbackIds = []
        this.loadWaitingList(1)
      } else {
        this.selectedFeedbackIds = []
        this.selectedWaitingIds = []
        this.reloadUsers()
      }
    },
    onFeedbackFilterChange() {
      this.loadFeedback(1)
    },
    onFeedbackSearchInput() {
      if (this.feedbackSearchTimer) clearTimeout(this.feedbackSearchTimer)
      this.feedbackSearchTimer = setTimeout(() => this.loadFeedback(1), 220)
    },
    async loadFeedback(page = 1) {
      this.feedbackLoading = true
      this.feedbackError = ''
      try {
        const data = await adminApi.getFeedback({
          page,
          per_page: 20,
          q: this.feedbackFilters.q,
          status: this.feedbackFilters.status,
          type: this.feedbackFilters.type,
        })
        this.feedbackItems = data.items
        this.feedbackTotal = data.total
        this.feedbackPage = data.page
        this.feedbackTotalPages = data.total_pages
        this.selectedFeedbackIds = this.selectedFeedbackIds.filter((id) => (
          this.feedbackItems.some((row) => row.id === id)
        ))
        this.bumpFeedbackSyncCursor(this.feedbackItems)
      } catch (error) {
        this.feedbackError = error?.response?.data?.message || this.t('admin.feedback.loadError')
      } finally {
        this.feedbackLoading = false
      }
    },
    toggleFeedbackSelect(id) {
      if (this.selectedFeedbackIds.includes(id)) {
        this.selectedFeedbackIds = this.selectedFeedbackIds.filter((row) => row !== id)
      } else {
        this.selectedFeedbackIds = [...this.selectedFeedbackIds, id]
      }
    },
    toggleSelectAllFeedback() {
      if (this.allVisibleFeedbackSelected) {
        this.selectedFeedbackIds = []
      } else {
        this.selectedFeedbackIds = this.feedbackItems.map((row) => row.id)
      }
    },
    positionFloatMenu(anchor) {
      if (!anchor || typeof anchor.getBoundingClientRect !== 'function') return
      const rect = anchor.getBoundingClientRect()
      const panelW = 196
      const panelH = 140
      let left = rect.right - panelW
      left = Math.min(Math.max(8, left), window.innerWidth - panelW - 8)
      let top = rect.bottom + 6
      if (top + panelH > window.innerHeight - 8) {
        top = Math.max(8, rect.top - panelH - 6)
      }
      this.floatMenuStyle = {
        top: `${Math.round(top)}px`,
        left: `${Math.round(left)}px`,
      }
    },
    async openFeedbackDetail(id) {
      this.feedbackMenuId = null
      this.rowMenuId = null
      this.feedbackDetailError = ''
      try {
        this.feedbackDetail = await adminApi.getFeedbackDetail(id)
        this.feedbackDetailForm = {
          status: this.feedbackDetail?.status || 'new',
          admin_note: this.feedbackDetail?.admin_note || '',
        }
      } catch (error) {
        this.feedbackDetailError = error?.response?.data?.message || this.t('admin.feedback.loadError')
      }
    },
    closeFeedbackDetail() {
      if (this.confirmOpen && (this.confirmKind === 'delete_feedback' || this.confirmKind === 'bulk_delete_feedback')) {
        return
      }
      this.feedbackDetail = null
      this.feedbackDetailError = ''
      this.feedbackDeleteFromModal = false
    },
    async saveFeedbackDetail() {
      if (!this.feedbackDetail?.id || this.feedbackDetailSaving) return
      this.feedbackDetailSaving = true
      this.feedbackDetailError = ''
      try {
        this.feedbackDetail = await adminApi.updateFeedback(this.feedbackDetail.id, this.feedbackDetailForm)
        await this.loadFeedback(this.feedbackPage)
        await this.refreshSnapshotQuiet()
        this.showToast(this.t('admin.toast_saved'))
      } catch (error) {
        this.feedbackDetailError = error?.response?.data?.message || this.t('admin.feedback.saveError')
      } finally {
        this.feedbackDetailSaving = false
      }
    },
    askDeleteFeedback(row, fromModal = false) {
      this.feedbackMenuId = null
      if (!row?.id) return
      this.feedbackDeleteFromModal = !!fromModal
      this.confirmKind = 'delete_feedback'
      this.confirmRow = row
      this.confirmOpen = true
    },
    askBulkDeleteFeedback() {
      if (!this.selectedFeedbackIds.length) return
      this.confirmKind = 'bulk_delete_feedback'
      this.confirmRow = { id: 'bulk' }
      this.confirmOpen = true
    },
    async deleteFeedbackRow(row, fromModal = false) {
      if (!row?.id || this.feedbackDeletingId) return
      this.feedbackDeletingId = row.id
      try {
        await adminApi.deleteFeedback(row.id)
        this.selectedFeedbackIds = this.selectedFeedbackIds.filter((id) => id !== row.id)
        if (fromModal || this.feedbackDetail?.id === row.id) this.closeFeedbackDetail()
        await this.loadFeedback(this.feedbackPage)
        await this.refreshSnapshotQuiet()
        this.showToast(this.t('admin.feedback.deleted'))
      } catch (error) {
        this.feedbackError = error?.response?.data?.message || this.t('admin.feedback.deleteError')
        this.showToast(this.feedbackError, 'error')
      } finally {
        this.feedbackDeletingId = null
      }
    },
    async bulkDeleteFeedback() {
      const ids = [...this.selectedFeedbackIds]
      if (!ids.length) return
      this.bulkBusy = true
      try {
        for (const id of ids) {
          await adminApi.deleteFeedback(id)
        }
        this.selectedFeedbackIds = []
        if (this.feedbackDetail && ids.includes(this.feedbackDetail.id)) this.closeFeedbackDetail()
        await this.loadFeedback(this.feedbackPage)
        await this.refreshSnapshotQuiet()
        this.showToast(this.t('admin.feedback.bulkDeleted', { n: ids.length }))
      } catch (error) {
        this.showToast(error?.response?.data?.message || this.t('admin.feedback.deleteError'), 'error')
        await this.loadFeedback(this.feedbackPage)
      } finally {
        this.bulkBusy = false
      }
    },
    pickWaitingListImport() {
      this.$refs.waitingListImportInput?.click()
    },
    async onWaitingListImportChange(event) {
      const file = event?.target?.files?.[0]
      event.target.value = ''
      if (!file || this.waitingImportBusy) return
      this.waitingImportBusy = true
      this.waitingError = ''
      try {
        const payload = await adminApi.importWaitingListCsv(file)
        const result = payload?.result || {}
        await this.loadWaitingList(1)
        await this.$refs.waitingAnalytics?.load()
        await this.refreshSnapshotQuiet()
        this.showToast(this.t('admin.waiting_list.importCsvDone', {
          imported: Number(result.imported || 0),
          restored: Number(result.restored || 0),
          skipped: Number(result.skipped || 0),
        }))
      } catch (error) {
        const message = error?.response?.data?.message || this.t('admin.waiting_list.importCsvError')
        this.waitingError = message
        this.showToast(message, 'error')
      } finally {
        this.waitingImportBusy = false
      }
    },
    askSyncAlternateWaiting() {
      if (!this.waitingCanSyncAlternate || this.waitingSyncBusy) return
      this.confirmKind = 'sync_alternate_waiting'
      this.confirmRow = { id: 'sync-alternate' }
      this.confirmOpen = true
    },
    async syncAlternateWaiting() {
      if (this.waitingSyncBusy) return
      this.waitingSyncBusy = true
      this.waitingError = ''
      try {
        const payload = await adminApi.syncAlternateWaitingList()
        const result = payload?.result || {}
        await this.loadWaitingList(1)
        await this.$refs.waitingAnalytics?.load()
        await this.refreshSnapshotQuiet()
        this.showToast(this.t('admin.waiting_list.syncAlternateDone', {
          imported: Number(result.imported || 0),
          updated: Number(result.updated || 0),
        }))
      } catch (error) {
        const message = error?.response?.data?.message || this.t('admin.waiting_list.syncAlternateError')
        this.waitingError = message
        this.showToast(message, 'error')
      } finally {
        this.waitingSyncBusy = false
      }
    },
    async exportWaitingList() {
      try {
        const response = await adminApi.exportWaitingList({
          q: this.waitingFilters.q,
          archived: this.waitingFilters.archived,
        })
        const blob = new Blob([response], { type: 'text/csv;charset=utf-8' })
        const url = URL.createObjectURL(blob)
        const link = document.createElement('a')
        link.href = url
        link.download = 'waiting-list.csv'
        link.click()
        URL.revokeObjectURL(url)
      } catch (error) {
        this.waitingError = error?.response?.data?.message || this.t('admin.waiting_list.loadError')
      }
    },
    onWaitingSearchInput() {
      if (this.waitingSearchTimer) clearTimeout(this.waitingSearchTimer)
      this.waitingSearchTimer = setTimeout(() => this.loadWaitingList(1), 220)
    },
    async loadWaitingList(page = 1) {
      this.waitingLoading = true
      this.waitingError = ''
      try {
        const data = await adminApi.getWaitingList({
          page,
          per_page: 25,
          q: this.waitingFilters.q,
          archived: this.waitingFilters.archived,
        })
        this.waitingItems = [...data.items].sort((a, b) => {
          const aTime = Date.parse(a.created_at || '') || 0
          const bTime = Date.parse(b.created_at || '') || 0
          if (bTime !== aTime) return bTime - aTime
          return Number(b.id) - Number(a.id)
        })
        this.waitingTotal = data.total
        this.waitingPage = data.page
        this.waitingTotalPages = data.total_pages
        if (typeof data.archived_total === 'number') {
          this.waitingArchivedTotal = data.archived_total
        }
        this.selectedWaitingIds = this.selectedWaitingIds.filter((id) => (
          this.waitingItems.some((row) => row.id === id)
        ))
      } catch (error) {
        this.waitingItems = []
        this.waitingTotal = null
        this.waitingTotalPages = 1
        const storage = error?.response?.data?.storage
        if (storage?.misconfigured) {
          this.waitingError = this.t('admin.waiting_list.storage_mismatch', {
            count: Number(storage.alternate_count || 0),
            database: storage.alternate_database || '',
          })
        } else {
          this.waitingError = error?.response?.data?.message || this.t('admin.waiting_list.loadError')
        }
      } finally {
        this.waitingLoading = false
      }
    },
    toggleWaitingSelect(id) {
      if (this.selectedWaitingIds.includes(id)) {
        this.selectedWaitingIds = this.selectedWaitingIds.filter((row) => row !== id)
      } else {
        this.selectedWaitingIds = [...this.selectedWaitingIds, id]
      }
    },
    toggleSelectAllWaiting() {
      if (this.allVisibleWaitingSelected) {
        this.selectedWaitingIds = []
      } else {
        this.selectedWaitingIds = this.waitingItems.map((row) => row.id)
      }
    },
    hydrateWaitingEditForm(entry) {
      this.waitingEditForm = {
        name: String(entry?.name || '').trim(),
        email: String(entry?.email || '').trim(),
      }
    },
    async openWaitingDetail(id) {
      this.feedbackMenuId = null
      this.rowMenuId = null
      this.waitingDetailMode = 'view'
      this.waitingDetailError = ''
      const listed = this.waitingItems.find((row) => row.id === id) || null
      this.waitingDetail = listed ? { ...listed } : null
      if (this.waitingDetail) this.hydrateWaitingEditForm(this.waitingDetail)
      try {
        const fresh = await adminApi.getWaitingListEntry(id)
        if (fresh) {
          this.waitingDetail = fresh
          this.hydrateWaitingEditForm(fresh)
        }
      } catch (error) {
        if (!this.waitingDetail) {
          this.showToast(error?.response?.data?.message || this.t('admin.waiting_list.loadError'), 'error')
        }
      }
    },
    async openWaitingEdit(id) {
      await this.openWaitingDetail(id)
      if (!this.waitingDetail) return
      this.waitingDetailMode = 'edit'
    },
    closeWaitingDetail() {
      if (this.confirmOpen && (this.confirmKind === 'delete_waiting' || this.confirmKind === 'bulk_delete_waiting')) {
        return
      }
      this.waitingDetail = null
      this.waitingDetailMode = 'view'
      this.waitingDetailError = ''
      this.waitingDeleteFromModal = false
    },
    async saveWaitingDetail() {
      if (!this.waitingDetail?.id || this.waitingDetailSaving) return
      this.waitingDetailSaving = true
      this.waitingDetailError = ''
      try {
        const updated = await adminApi.updateWaitingListEntry(this.waitingDetail.id, this.waitingEditForm)
        if (updated) {
          this.waitingDetail = updated
          this.hydrateWaitingEditForm(updated)
          this.waitingDetailMode = 'view'
          await this.loadWaitingList(this.waitingPage)
          this.showToast(this.t('admin.toast_saved'))
        }
      } catch (error) {
        const data = error?.response?.data
        const firstFieldError = data?.errors
          ? Object.values(data.errors).flat().find(Boolean)
          : ''
        this.waitingDetailError = firstFieldError || data?.message || this.t('admin.waiting_list.saveError')
      } finally {
        this.waitingDetailSaving = false
      }
    },
    askDeleteWaiting(row, fromModal = false) {
      if (!row?.id) return
      this.waitingDeleteFromModal = !!fromModal
      this.confirmKind = 'delete_waiting'
      this.confirmRow = row
      this.confirmOpen = true
    },
    askBulkDeleteWaiting() {
      if (!this.selectedWaitingIds.length) return
      this.confirmKind = 'bulk_delete_waiting'
      this.confirmRow = { id: 'bulk' }
      this.confirmOpen = true
    },
    askRestoreAllArchived() {
      if (!this.waitingTotal) return
      this.confirmKind = 'restore_all_waiting'
      this.confirmRow = { id: 'restore-all' }
      this.confirmOpen = true
    },
    askRestoreAllArchivedFromBanner() {
      if (this.waitingArchivedCount <= 0) return
      this.waitingFilters.archived = true
      this.confirmKind = 'restore_all_waiting'
      this.confirmRow = { id: 'restore-all' }
      this.confirmOpen = true
    },
    showArchivedWaiting() {
      this.waitingFilters.archived = true
      this.loadWaitingList(1)
    },
    async restoreWaitingRow(row, fromModal = false) {
      if (!row?.id || this.waitingRestoreBusy) return
      this.waitingRestoreBusy = true
      try {
        await adminApi.restoreWaitingListEntry(row.id)
        if (fromModal || this.waitingDetail?.id === row.id) {
          this.waitingDetail = null
        }
        this.waitingFilters.archived = false
        await this.loadWaitingList(1)
        await this.$refs.waitingAnalytics?.load()
        await this.refreshSnapshotQuiet()
        this.showToast(this.t('admin.waiting_list.restored'))
      } catch (error) {
        const message = error?.response?.data?.message || this.t('admin.waiting_list.restoreError')
        this.waitingError = message
        this.showToast(message, 'error')
      } finally {
        this.waitingRestoreBusy = false
      }
    },
    async restoreAllArchivedWaiting() {
      if (this.waitingRestoreBusy) return
      this.waitingRestoreBusy = true
      try {
        const restored = await adminApi.restoreArchivedWaitingList()
        this.waitingFilters.archived = false
        await this.loadWaitingList(1)
        await this.$refs.waitingAnalytics?.load()
        await this.refreshSnapshotQuiet()
        this.showToast(this.t('admin.waiting_list.restoredAll', { n: restored }))
      } catch (error) {
        const message = error?.response?.data?.message || this.t('admin.waiting_list.restoreError')
        this.waitingError = message
        this.showToast(message, 'error')
      } finally {
        this.waitingRestoreBusy = false
      }
    },
    async deleteWaitingRow(row, fromModal = false) {
      if (!row?.id || this.waitingDeletingId) return
      this.waitingDeletingId = row.id
      try {
        await adminApi.deleteWaitingListEntry(row.id)
        this.selectedWaitingIds = this.selectedWaitingIds.filter((id) => id !== row.id)
        if (fromModal || this.waitingDetail?.id === row.id) {
          this.waitingDetail = null
          this.waitingDeleteFromModal = false
        }
        await this.loadWaitingList(this.waitingPage)
        await this.$refs.waitingAnalytics?.load()
        await this.refreshSnapshotQuiet()
        this.showToast(this.t('admin.waiting_list.deleted'))
      } catch (error) {
        this.waitingError = error?.response?.data?.message || this.t('admin.waiting_list.deleteError')
        this.showToast(this.waitingError, 'error')
      } finally {
        this.waitingDeletingId = null
      }
    },
    async bulkDeleteWaiting() {
      const ids = [...this.selectedWaitingIds]
      if (!ids.length) return
      this.bulkBusy = true
      try {
        for (const id of ids) {
          await adminApi.deleteWaitingListEntry(id)
        }
        this.selectedWaitingIds = []
        if (this.waitingDetail && ids.includes(this.waitingDetail.id)) {
          this.waitingDetail = null
          this.waitingDeleteFromModal = false
        }
        await this.loadWaitingList(this.waitingPage)
        await this.$refs.waitingAnalytics?.load()
        await this.refreshSnapshotQuiet()
        this.showToast(this.t('admin.waiting_list.bulkDeleted', { n: ids.length }))
      } catch (error) {
        this.showToast(error?.response?.data?.message || this.t('admin.waiting_list.deleteError'), 'error')
        await this.loadWaitingList(this.waitingPage)
      } finally {
        this.bulkBusy = false
      }
    },
    feedbackTypeLabel(type) {
      const key = `feedback.types.${type}`
      const translated = this.t(key)
      return translated === key ? type : translated
    },
    feedbackStatusLabel(status) {
      const key = `admin.feedback.statuses.${status}`
      const translated = this.t(key)
      return translated === key ? status : translated
    },
    onFilterChange() {
      this.usersPage = 1
      this.reloadUsers()
    },
    onSearchInput() {
      if (this.searchTimer) clearTimeout(this.searchTimer)
      this.searchTimer = setTimeout(() => {
        this.usersPage = 1
        this.reloadUsers()
      }, 220)
    },
    toggleSortDir() {
      this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc'
      this.usersPage = 1
      this.reloadUsers()
    },
    setSort(key) {
      if (this.sortKey === key) {
        this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc'
      } else {
        this.sortKey = key
        this.sortDir = 'desc'
      }
      this.usersPage = 1
      this.reloadUsers()
    },
    clearFilters() {
      this.filters = { q: '', activity: '', progress: '', account: 'all', plan: '' }
      this.sortKey = 'created'
      this.sortDir = 'desc'
      this.usersPage = 1
      this.reloadUsers()
    },
    async setChartDays(days) {
      const next = days === 7 ? 7 : 30
      if (this.chartDays === next && this.data?.top_learners) return
      this.chartDays = next
      this.refreshing = true
      try {
        const payload = await adminApi.getDashboard(next, { fresh: true })
        const sanitized = this.sanitizePayload(payload)
        if (sanitized) this.data = sanitized
      } finally {
        this.refreshing = false
      }
    },
    formatTrend(metric) {
      if (!metric || typeof metric !== 'object') return ''
      const days = Number(this.chartDays) === 7 ? 7 : 30
      if (metric.trend_kind === 'new') return this.t('admin.trend_new')
      const n = Number(metric.trend_percent)
      if (metric.trend_kind === 'flat' || metric.trend_percent == null || !Number.isFinite(n)) {
        return this.t('admin.trend_flat')
      }
      const abs = Math.abs(n)
      const shown = Number.isInteger(abs) ? String(abs) : abs.toFixed(1)
      return this.t('admin.trend_vs_period', { n: shown, days })
    },
    trendDir(metric) {
      if (!metric || typeof metric !== 'object') return ''
      if (metric.trend_kind === 'new' || metric.trend_kind === 'flat') return ''
      const n = Number(metric.trend_percent)
      if (!Number.isFinite(n) || n === 0) return ''
      if (n > 0) return 'up'
      return 'down'
    },
    isDeleted(row) {
      return !!(row && (row.is_deleted || row.deleted_at))
    },
    activityStatusLabel(row) {
      if (this.isDeleted(row)) return this.t('admin.status_deleted_help')
      const at = row?.last_activity_at
      if (!at) return this.t('admin.status_never_sessioned')
      const date = new Date(at)
      if (Number.isNaN(date.getTime())) return this.t('admin.status_never_sessioned')
      const days = Math.floor((Date.now() - date.getTime()) / 86400000)
      if (days <= 0) return this.t('admin.status_active_today')
      return this.t('admin.status_active_n_days_ago', { n: days })
    },
    accuracyToneClass(value) {
      const n = Number(value)
      if (Number.isNaN(n)) return ''
      if (n >= 80) return 'admin-acc--high'
      if (n >= 60) return 'admin-acc--mid'
      return 'admin-acc--low'
    },
    sessionOutcomeKey(row) {
      const status = String(row?.status || '').toLowerCase()
      if (status === 'completed') return 'completed'
      if (status === 'paused') return 'paused'
      return 'incomplete'
    },
    toggleSurahExpand(surahNumber) {
      const num = Number(surahNumber)
      this.expandedSurah = this.expandedSurah === num ? null : num
    },
    isCardExpanded(id) {
      return !!this.expandedCardIds[String(id)]
    },
    toggleCardExpand(id) {
      const key = String(id)
      const next = { ...this.expandedCardIds }
      if (next[key]) delete next[key]
      else next[key] = true
      this.expandedCardIds = next
    },
    memorisationHref({ surah, from, to, aiCheck = false, resume = false, sessionId = null } = {}) {
      const params = new URLSearchParams()
      if (surah) params.set('surah', String(surah))
      if (from) params.set('from', String(from))
      if (to) params.set('to', String(to))
      if (aiCheck) params.set('ai_check', '1')
      if (resume && sessionId) {
        params.set('resume', '1')
        params.set('session', String(sessionId))
      }
      if (!from && !to && surah && !resume) {
        params.set('setup', '1')
      }
      params.set('return', 'dashboard')
      const query = params.toString()
      return query ? `/memorisation?${query}` : '/memorisation'
    },
    surahPracticeHref(row) {
      const surah = Number(row?.surah_number || 0)
      const total = Number(row?.total_ayahs || 0)
      return this.memorisationHref({
        surah,
        from: total > 0 ? 1 : null,
        to: total > 0 ? total : null,
      })
    },
    activityHref(row) {
      const surah = Number(row?.surah_number || 0)
      const from = Number(row?.ayah_start || 0) || null
      const to = Number(row?.ayah_end || row?.ayah_start || 0) || null
      if (row?.kind === 'session' && String(row?.status || '').toLowerCase() === 'paused' && row?.id) {
        return this.memorisationHref({
          surah,
          from,
          to,
          resume: true,
          sessionId: row.id,
        })
      }
      return this.memorisationHref({
        surah,
        from,
        to,
        aiCheck: row?.kind === 'ai',
      })
    },
    activityActionLabel(row) {
      if (row?.kind === 'ai') return this.t('admin.user_activity_open_ai')
      if (String(row?.status || '').toLowerCase() === 'paused') return this.t('admin.user_activity_resume')
      return this.t('admin.user_activity_open_practice')
    },
    truncateId(id) {
      const text = String(id || '')
      if (text.length <= 10) return text
      return `${text.slice(0, 6)}…${text.slice(-2)}`
    },
    async copyUserId(id) {
      const text = String(id || '')
      if (!text) return
      try {
        if (navigator?.clipboard?.writeText) {
          await navigator.clipboard.writeText(text)
        } else {
          const input = document.createElement('input')
          input.value = text
          document.body.appendChild(input)
          input.select()
          document.execCommand('copy')
          document.body.removeChild(input)
        }
        this.showToast(this.t('admin.copied'))
      } catch (error) {
        this.showToast(this.t('admin.form_error'), 'error')
      }
    },
    goToPage(page) {
      const next = Math.max(1, Math.min(this.usersTotalPages, Number(page) || 1))
      if (next === this.usersPage) return
      this.usersPage = next
      this.reloadUsers()
    },
    showToast(message, kind = 'success') {
      const text = String(message || '').trim()
      if (!text) return
      pushAppToast({ message: text, kind })
    },
    showErrorToast(error, fallbackKey = 'admin.form_error') {
      const message = messageFromRequestError(error, {
        t: (key) => this.t(key),
        fallback: this.t(fallbackKey),
      })
      pushAppToast({ message, kind: 'error' })
    },
    viewAsLearner() {
      this.rowMenuId = null
      window.open('/dashboard', '_blank')
    },
    async exportVisibleUsersCsv() {
      try {
        const result = await adminApi.getUsers({
          page: 1,
          per_page: Math.min(500, Math.max(this.usersTotal || 25, 25)),
          q: this.filters.q,
          activity: this.filters.activity,
          progress: this.filters.progress,
          account: this.filters.account,
          plan: this.filters.plan,
          sort: this.sortKey,
          dir: this.sortDir,
        })
        const rows = result.users || []
        const headers = [
          'name', 'email', 'subscription_status', 'sessions_completed',
          'memorised_ayahs', 'learning_ayahs', 'last_activity_at',
        ]
        const escape = (value) => `"${String(value == null ? '' : value).replace(/"/g, '""')}"`
        const lines = [
          headers.join(','),
          ...rows.map((row) => headers.map((key) => escape(row[key])).join(',')),
        ]
        const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8' })
        const url = URL.createObjectURL(blob)
        const link = document.createElement('a')
        const suffix = this.filtersActive ? 'filtered' : 'all'
        link.href = url
        link.download = `mutqin-users-${suffix}-${rows.length}.csv`
        link.click()
        URL.revokeObjectURL(url)
      } catch (error) {
        this.showErrorToast(error)
      }
    },
    toggleRowMenu(id, event) {
      const num = Number(id)
      this.feedbackMenuId = null
      if (this.rowMenuId === num) {
        this.rowMenuId = null
        return
      }
      this.rowMenuId = num
      this.$nextTick(() => this.positionFloatMenu(event?.currentTarget))
    },
    toggleFeedbackMenu(id, event) {
      const num = Number(id)
      this.rowMenuId = null
      if (this.feedbackMenuId === num) {
        this.feedbackMenuId = null
        return
      }
      this.feedbackMenuId = num
      this.$nextTick(() => this.positionFloatMenu(event?.currentTarget))
    },
    onDocumentClick(event) {
      if (!this.rowMenuId && !this.feedbackMenuId) return
      const target = event.target
      if (
        target
        && typeof target.closest === 'function'
        && (target.closest('.admin-row-menu') || target.closest('.admin-row-menu__panel--float'))
      ) {
        return
      }
      this.rowMenuId = null
      this.feedbackMenuId = null
    },
    onAdminModalKeydown(event, { containerRef, open = true, onClose } = {}) {
      handleModalKeydown(event, {
        container: this.$refs?.[containerRef] || null,
        open,
        onEscape: onClose,
      })
    },
    closeCreateModal() {
      this.createOpen = false
    },

    onDocumentKeydown(event) {
      if (event.key !== 'Escape') return
      if (this.confirmOpen) {
        this.closeConfirmModal()
        return
      }
      if (this.waitingDetail) {
        this.closeWaitingDetail()
        return
      }
      if (this.feedbackDetail) {
        this.closeFeedbackDetail()
        return
      }
      if (this.feedbackMenuId) {
        this.feedbackMenuId = null
        return
      }
      if (this.deleteOpen) {
        this.closeDeleteModal()
        return
      }
      if (this.createOpen) {
        this.createOpen = false
        return
      }
      if (this.bulkEmailOpen) {
        this.closeBulkEmailModal()
        return
      }
      if (this.drawerOpen) {
        this.closeDrawer()
        return
      }
      if (this.rowMenuId) this.rowMenuId = null
    },
    askResetPassword(row) {
      this.rowMenuId = null
      if (!row?.id) return
      this.confirmKind = 'reset'
      this.confirmRow = row
      this.confirmOpen = true
    },
    askDeactivate(row) {
      this.rowMenuId = null
      if (!row?.id || Number(row.id) === this.ownerId) return
      this.confirmKind = 'deactivate'
      this.confirmRow = row
      this.confirmOpen = true
    },
    closeConfirmModal() {
      if (this.confirmBusy) return
      this.confirmOpen = false
      this.confirmKind = ''
      this.confirmRow = null
      this.feedbackDeleteFromModal = false
      this.waitingDeleteFromModal = false
    },
    async runConfirmAction() {
      if (!this.confirmKind) return
      if (
        this.confirmKind !== 'bulk_delete_feedback'
        && this.confirmKind !== 'bulk_delete_waiting'
        && this.confirmKind !== 'restore_all_waiting'
        && this.confirmKind !== 'sync_alternate_waiting'
        && !this.confirmRow?.id
      ) return
      this.confirmBusy = true
      try {
        if (this.confirmKind === 'reset') {
          await this.resetPassword(this.confirmRow)
        } else if (this.confirmKind === 'deactivate') {
          await this.deactivateAccount(this.confirmRow)
        } else if (this.confirmKind === 'delete_feedback') {
          await this.deleteFeedbackRow(this.confirmRow, this.feedbackDeleteFromModal)
        } else if (this.confirmKind === 'bulk_delete_feedback') {
          await this.bulkDeleteFeedback()
        } else if (this.confirmKind === 'delete_waiting') {
          await this.deleteWaitingRow(this.confirmRow, this.waitingDeleteFromModal)
        } else if (this.confirmKind === 'bulk_delete_waiting') {
          await this.bulkDeleteWaiting()
        } else if (this.confirmKind === 'restore_all_waiting') {
          await this.restoreAllArchivedWaiting()
        } else if (this.confirmKind === 'sync_alternate_waiting') {
          await this.syncAlternateWaiting()
        }
        this.confirmOpen = false
        this.confirmKind = ''
        this.confirmRow = null
        this.feedbackDeleteFromModal = false
        this.waitingDeleteFromModal = false
      } finally {
        this.confirmBusy = false
      }
    },
    async resetPassword(row) {
      if (!row?.id) return
      const password = this.generateTempPassword()
      try {
        await adminApi.updateUser(row.id, { password })
        this.showToast(this.t('admin.action_reset_password_done', { password }))
      } catch (error) {
        this.showErrorToast(error)
      }
    },
    async deactivateAccount(row) {
      if (!row?.id || Number(row.id) === this.ownerId) return
      try {
        await adminApi.updateUser(row.id, { subscription_status: 'canceled' })
        await this.reloadUsers()
        if (this.selectedUserId === row.id) {
          delete this.detailCache[row.id]
          await this.loadDetail(row.id)
        }
        this.showToast(this.t('admin.toast_saved'))
      } catch (error) {
        this.showErrorToast(error)
      }
    },
    userInitials(name) {
      const parts = String(name || '').trim().split(/\s+/).filter(Boolean)
      if (!parts.length) return '?'
      if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
      return `${parts[0][0] || ''}${parts[parts.length - 1][0] || ''}`.toUpperCase()
    },
    editFieldDirty(field) {
      return this.editForm[field] !== this.editFormBaseline[field]
    },
    onEditBlur() {
      if (!this.editFormDirty || this.formSaving) return
      if (!this.editForm.name || !this.editForm.email) return
      this.saveUser()
    },
    sessionOutcomeLabel(row) {
      const status = String(row?.status || '').toLowerCase()
      if (status === 'completed') return this.t('admin.outcome_session_completed')
      if (status === 'paused') return this.t('admin.outcome_session_paused')
      return this.t('admin.outcome_session_incomplete')
    },
    tierLabel(tier) {
      const key = String(tier || 'none').toLowerCase()
      if (key === 'free') return this.t('admin.tier_free')
      if (key === 'premium') return this.t('admin.tier_premium')
      if (key === 'pro' || key === 'premium_plus') return this.t('admin.tier_premium_plus')
      return this.t('admin.sub_none')
    },
    planName(tier) {
      return this.tierLabel(tier === 'pro' ? 'pro' : tier)
    },
    subscriptionBadgeLabel(row) {
      if (!row) return this.t('admin.sub_none')
      const status = String(row.subscription_status || '').toLowerCase()
      const tier = String(row.subscription_tier || '').toLowerCase()
      if (tier === 'pro' || tier === 'premium_plus') return this.t('admin.tier_premium_plus')
      if (tier === 'premium') return this.t('admin.tier_premium')
      if (status === 'trialing') return this.t('admin.sub_trialing')
      if (status === 'canceled') return this.t('admin.sub_canceled')
      if (status === 'past_due') return this.t('admin.sub_past_due')
      if (status === 'free' || tier === 'free') return this.t('admin.tier_free')
      return this.t('admin.sub_none')
    },
    generateTempPassword() {
      const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#'
      let out = ''
      const bytes = new Uint8Array(14)
      if (typeof crypto !== 'undefined' && crypto.getRandomValues) {
        crypto.getRandomValues(bytes)
      } else {
        for (let i = 0; i < bytes.length; i += 1) bytes[i] = Math.floor(Math.random() * 256)
      }
      for (let i = 0; i < bytes.length; i += 1) {
        out += alphabet[bytes[i] % alphabet.length]
      }
      return out
    },
    async reloadUsers() {
      const requestId = ++this.usersRequestId
      this.usersLoading = true
      this.usersError = false
      try {
        const result = await adminApi.getUsers({
          page: this.usersPage,
          per_page: this.usersPerPage,
          limit: this.usersPerPage,
          q: this.filters.q,
          activity: this.filters.activity,
          progress: this.filters.progress,
          account: this.filters.account,
          plan: this.filters.plan,
          sort: this.sortKey,
          dir: this.sortDir,
        })
        if (requestId !== this.usersRequestId) return
        this.users = result.users
        this.usersTotal = result.total
        this.usersPage = result.page || this.usersPage
        this.usersPerPage = result.per_page || this.usersPerPage
        this.usersTotalPages = result.total_pages || 1
        this.selectedIds = this.selectedIds.filter((id) => this.users.some((row) => row.id === id))
        this.syncDetailStatsFromList()
      } catch (error) {
        if (requestId !== this.usersRequestId) return
        this.usersError = true
      } finally {
        if (requestId === this.usersRequestId) this.usersLoading = false
      }
    },
    syncDetailStatsFromList() {
      const row = this.selectedListRow
      if (!row || !this.detail) return
      const nextStats = {
        ...(this.detail.stats || {}),
        memorised_ayahs: Number(row.memorised_ayahs || 0),
        sessions_completed: Number(row.sessions_completed || 0),
        learning_ayahs: Number(row.learning_ayahs || 0),
        ai_checks: Number(row.ai_checks || 0),
        avg_ai_accuracy: row.avg_ai_accuracy ?? null,
      }
      const nextUser = {
        ...(this.detail.user || {}),
        memorised_ayahs: nextStats.memorised_ayahs,
        sessions_completed: nextStats.sessions_completed,
        learning_ayahs: nextStats.learning_ayahs,
        ai_checks: nextStats.ai_checks,
        avg_ai_accuracy: nextStats.avg_ai_accuracy,
        last_ai_check_at: row.last_ai_check_at ?? this.detail.user?.last_ai_check_at ?? null,
        last_activity_at: row.last_activity_at ?? this.detail.user?.last_activity_at ?? null,
      }
      this.detail = { ...this.detail, user: nextUser, stats: nextStats }
      if (this.selectedUserId && this.detailCache[this.selectedUserId]) {
        this.detailCache[this.selectedUserId] = this.detail
      }
    },
    toggleSelect(id) {
      if (this.selectedIds.includes(id)) {
        this.selectedIds = this.selectedIds.filter((row) => row !== id)
      } else {
        this.selectedIds = [...this.selectedIds, id]
      }
    },
    toggleSelectAll(event) {
      if (event?.target?.checked) {
        this.selectedIds = this.users.map((row) => row.id)
      } else {
        this.selectedIds = []
      }
    },
    selectedUsers() {
      const ids = new Set(this.selectedIds.map((id) => Number(id)))
      return this.users.filter((row) => ids.has(Number(row.id)))
    },
    bulkSendEmail() {
      if (!this.canManageRegisteredUserBroadcastEmail) {
        const emails = this.selectedUsers()
          .map((row) => String(row.email || '').trim())
          .filter(Boolean)
        if (!emails.length) return
        window.location.href = `mailto:?bcc=${encodeURIComponent(emails.join(','))}`
        return
      }
      const ids = this.selectedIds.map((id) => Number(id)).filter((id) => id > 0)
      if (!ids.length) return
      this.openBulkEmailModal(ids)
    },
    async openBulkEmailModal(ids) {
      this.bulkEmailError = ''
      this.bulkEmailConfirmInput = ''
      this.bulkEmailBusy = true
      try {
        const preview = await adminApi.getRegisteredUserBroadcastPreview(ids)
        this.bulkEmailEligible = Number(preview?.eligible || 0)
        this.bulkEmailTargetIds = ids
        if (this.bulkEmailEligible < 1) {
          this.showToast(this.t('admin.bulk_email_none_eligible'), 'info')
          return
        }
        this.bulkEmailOpen = true
      } catch {
        this.showToast(this.t('admin.registered_users.broadcast_send_error'), 'error')
      } finally {
        this.bulkEmailBusy = false
      }
    },
    closeBulkEmailModal() {
      if (this.bulkEmailBusy) return
      this.bulkEmailOpen = false
    },
    async confirmBulkEmail() {
      if (Number(this.bulkEmailConfirmInput) !== Number(this.bulkEmailEligible)) {
        this.bulkEmailError = this.t('admin.registered_users.broadcast_confirm_mismatch')
        return
      }
      this.bulkEmailBusy = true
      this.bulkEmailError = ''
      try {
        await adminApi.sendRegisteredUserBroadcastEmail({
          confirm_send: true,
          confirm_count: this.bulkEmailEligible,
          user_ids: this.bulkEmailTargetIds,
        })
        this.bulkEmailOpen = false
        this.selectedIds = []
        this.showToast(this.t('admin.bulk_email_queued', { count: this.bulkEmailEligible }))
      } catch {
        this.bulkEmailError = this.t('admin.registered_users.broadcast_send_error')
      } finally {
        this.bulkEmailBusy = false
      }
    },
    exportSelectedCsv() {
      const rows = this.selectedUsers()
      if (!rows.length) return
      const headers = [
        'id', 'name', 'email', 'subscription_status', 'memorised_ayahs',
        'learning_ayahs', 'sessions_completed', 'last_activity_at',
      ]
      const escape = (value) => {
        const text = value == null ? '' : String(value)
        return `"${text.replace(/"/g, '""')}"`
      }
      const lines = [
        headers.join(','),
        ...rows.map((row) => headers.map((key) => escape(row[key])).join(',')),
      ]
      const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8' })
      const url = URL.createObjectURL(blob)
      const link = document.createElement('a')
      link.href = url
      link.download = `mutqin-users-${rows.length}.csv`
      link.click()
      URL.revokeObjectURL(url)
    },
    async runBulkStatus() {
      if (!this.selectedIds.length) return
      this.bulkBusy = true
      try {
        await adminApi.bulkUsers({
          action: 'update_status',
          user_ids: this.selectedIds,
          subscription_status: this.bulkStatus,
        })
        this.selectedIds = []
        await this.reloadUsers()
        await this.refreshSnapshotQuiet()
        if (this.selectedUserId) {
          delete this.detailCache[this.selectedUserId]
          await this.loadDetail(this.selectedUserId)
        }
        this.showToast(this.t('admin.toast_saved'))
      } finally {
        this.bulkBusy = false
      }
    },
    async bulkDeactivate() {
      if (!this.selectedIds.length) return
      const ids = this.selectedIds.filter((id) => Number(id) !== this.ownerId)
      if (!ids.length) {
        this.showToast(this.t('admin.bulk_deactivate_self_blocked'), 'warning')
        return
      }
      if (!window.confirm(this.t('admin.bulk_deactivate_confirm', { n: ids.length }))) return
      this.bulkBusy = true
      try {
        await adminApi.bulkUsers({
          action: 'update_status',
          user_ids: ids,
          subscription_status: 'canceled',
        })
        this.selectedIds = []
        await this.reloadUsers()
        await this.refreshSnapshotQuiet()
        if (this.selectedUserId) {
          delete this.detailCache[this.selectedUserId]
          await this.loadDetail(this.selectedUserId)
        }
        this.showToast(this.t('admin.toast_saved'))
      } finally {
        this.bulkBusy = false
      }
    },
    async refreshSnapshotQuiet() {
      if (this.syncInFlight) return
      this.syncInFlight = true
      try {
        const payload = await adminApi.getDashboard(this.chartDays, { fresh: true })
        const sanitized = this.sanitizePayload(payload)
        if (sanitized) this.data = sanitized
      } catch (error) {
        /* ignore */
      } finally {
        this.syncInFlight = false
      }
    },
    selectUser(id) {
      const num = Number(id)
      if (!num) return
      this.selectedUserId = num
      this.formError = ''
      this.subscriptionError = ''
      this.subscriptionForm.pending = ''
      this.drawerOpen = true
      this.loadDetail(num)
      this.loadSubscription(num)
    },
    closeDrawer() {
      this.drawerOpen = false
      this.expandedSurah = null
    },
    async loadDetail(id) {
      this.expandedSurah = null
      if (this.detailCache[id]) {
        this.detail = this.detailCache[id]
        this.hydrateEditForm(this.detail.user)
        this.syncDetailStatsFromList()
        this.detailLoading = false
        this.detailError = false
        return
      }
      const requestId = ++this.detailRequestId
      this.detailLoading = true
      this.detailError = false
      try {
        const detail = await adminApi.getUser(id)
        if (requestId !== this.detailRequestId) return
        this.detail = detail
        this.detailCache[id] = detail
        this.hydrateEditForm(detail?.user)
        this.syncAiReciteLimitDraft(detail)
        this.syncDetailStatsFromList()
      } catch (error) {
        if (requestId !== this.detailRequestId) return
        this.detailError = true
        this.detail = null
      } finally {
        if (requestId === this.detailRequestId) this.detailLoading = false
      }
    },
    hydrateEditForm(user = {}) {
      const form = {
        name: user.name || '',
        email: user.email || '',
        subscription_status: user.subscription_status || 'none',
      }
      this.editForm = { ...form }
      this.editFormBaseline = { ...form }
    },
    syncAiReciteLimitDraft(detail) {
      const limit = detail?.user?.ai_recite_lifetime_limit
      this.aiReciteLimitDraft = limit == null || limit === '' ? '' : String(limit)
      this.aiReciteLimitError = ''
    },
    async saveAiReciteLimit() {
      if (!this.selectedUserId || !this.canViewUserAiReciteUsage) return
      this.aiReciteLimitSaving = true
      this.aiReciteLimitError = ''
      try {
        const raw = String(this.aiReciteLimitDraft || '').trim()
        const payload = {
          ai_recite_lifetime_limit: raw === '' ? null : Number(raw),
        }
        const result = await adminApi.updateUser(this.selectedUserId, payload)
        if (result?.detail) {
          this.detail = result.detail
          this.detailCache[this.selectedUserId] = result.detail
          this.syncAiReciteLimitDraft(result.detail)
        }
        this.showToast(this.t('admin.toast_saved'))
      } catch (error) {
        this.aiReciteLimitError = this.formErrorFrom(error)
      } finally {
        this.aiReciteLimitSaving = false
      }
    },
    formErrorFrom(error) {
      const errors = error?.response?.data?.errors
      if (errors && typeof errors === 'object') {
        const first = Object.values(errors).flat()[0]
        if (first) return String(first)
      }
      return error?.response?.data?.message || this.t('admin.form_error')
    },
    async saveUser() {
      if (!this.selectedUserId || !this.editFormDirty) return
      this.formSaving = true
      this.formError = ''
      try {
        const payload = {
          name: this.editForm.name,
          email: this.editForm.email,
          subscription_status: this.editForm.subscription_status,
        }
        const result = await adminApi.updateUser(this.selectedUserId, payload)
        if (result?.detail) {
          this.detail = result.detail
          this.detailCache[this.selectedUserId] = result.detail
          this.hydrateEditForm(result.detail.user)
        }
        await this.reloadUsers()
        this.showToast(this.t('admin.toast_saved'))
      } catch (error) {
        this.formError = this.formErrorFrom(error)
      } finally {
        this.formSaving = false
      }
    },
    openDeleteModal() {
      if (!this.selectedUserId || this.isSelfSelected) return
      this.deleteMode = 'soft'
      this.deleteConfirmName = ''
      this.formError = ''
      this.deleteOpen = true
    },
    openForceDeleteModal() {
      if (!this.selectedUserId || this.isSelfSelected) return
      this.deleteMode = 'force'
      this.deleteConfirmName = ''
      this.formError = ''
      this.deleteOpen = true
    },
    openForceDeleteModalForRow(row) {
      const id = Number(row?.id || 0)
      if (!id || id === this.ownerId) return
      this.rowMenuId = null
      this.deleteMode = 'force'
      this.deleteConfirmName = ''
      this.formError = ''
      if (this.selectedUserId !== id) {
        this.selectUser(id)
      }
      this.deleteOpen = true
    },
    closeDeleteModal() {
      this.deleteOpen = false
      this.deleteMode = 'soft'
      this.deleteConfirmName = ''
      this.formError = ''
    },
    async confirmDeleteUser() {
      if (!this.selectedUserId || !this.deleteConfirmReady) return
      this.deletingUser = true
      this.formError = ''
      const id = this.selectedUserId
      const permanent = this.deleteMode === 'force'
      try {
        if (permanent) {
          await adminApi.forceDeleteUser(id)
        } else {
          await adminApi.deleteUser(id)
        }
        delete this.detailCache[id]
        this.selectedUserId = null
        this.detail = null
        this.drawerOpen = false
        this.closeDeleteModal()
        await this.reloadUsers()
        await this.refreshSnapshotQuiet()
        this.showToast(permanent ? this.t('admin.toast_permanently_deleted') : this.t('admin.toast_deleted'))
      } catch (error) {
        this.formError = this.formErrorFrom(error)
      } finally {
        this.deletingUser = false
      }
    },
    async bulkSoftDeleteUsers() {
      if (!this.selectedIds.length) return
      const ids = this.selectedIds.filter((id) => Number(id) !== this.ownerId)
      if (!ids.length) {
        this.showToast(this.t('admin.delete_self_blocked'), 'warning')
        return
      }
      if (!window.confirm(this.t('admin.bulk_delete_soft_confirm', { n: ids.length }))) return
      this.bulkBusy = true
      try {
        await adminApi.bulkUsers({
          action: 'delete',
          user_ids: ids,
        })
        this.selectedIds = []
        await this.reloadUsers()
        await this.refreshSnapshotQuiet()
        if (this.selectedUserId) {
          delete this.detailCache[this.selectedUserId]
          await this.loadDetail(this.selectedUserId)
        }
        this.showToast(this.t('admin.toast_deleted'))
      } finally {
        this.bulkBusy = false
      }
    },
    async bulkPermanentDelete() {
      if (!this.selectedIds.length) return
      const ids = this.selectedIds.filter((id) => Number(id) !== this.ownerId)
      if (!ids.length) {
        this.showToast(this.t('admin.delete_self_blocked'), 'warning')
        return
      }
      if (!window.confirm(this.t('admin.bulk_permanent_delete_confirm', { n: ids.length }))) return
      this.bulkBusy = true
      try {
        await adminApi.bulkUsers({
          action: 'force_delete',
          user_ids: ids,
        })
        this.selectedIds = []
        await this.reloadUsers()
        await this.refreshSnapshotQuiet()
        if (this.selectedUserId) {
          delete this.detailCache[this.selectedUserId]
          await this.loadDetail(this.selectedUserId)
        }
        this.showToast(this.t('admin.toast_permanently_deleted'))
      } finally {
        this.bulkBusy = false
      }
    },
    async confirmRestoreUser(row) {
      const id = Number(row?.id || this.selectedUserId || 0)
      if (!id) return
      this.rowMenuId = null
      this.restoringUser = true
      try {
        await adminApi.restoreUser(id)
        delete this.detailCache[id]
        await this.reloadUsers()
        await this.refreshSnapshotQuiet()
        if (this.selectedUserId === id) {
          await this.selectUser(id)
        }
        this.showToast(this.t('admin.toast_restored'))
      } catch (error) {
        this.showErrorToast(error, 'admin.drawer_load_error')
      } finally {
        this.restoringUser = false
      }
    },
    async deleteNote(row) {
      if (!row?.id) return
      if (!window.confirm(this.t('admin.delete_note_confirm'))) return
      await adminApi.deleteNote(row.id)
      if (this.detail?.recent_notes) {
        this.detail.recent_notes = this.detail.recent_notes.filter((n) => n.id !== row.id)
      }
      if (this.detail?.stats) {
        this.detail.stats.notes = Math.max(0, Number(this.detail.stats.notes || 1) - 1)
      }
      if (this.selectedUserId) this.detailCache[this.selectedUserId] = this.detail
    },
    openCreateModal() {
      this.createOpen = true
      this.createError = ''
      this.createForm = emptyCreate()
    },
    async createUser() {
      this.createSaving = true
      this.createError = ''
      const password = this.generateTempPassword()
      const tier = String(this.createForm.subscription_tier || 'none').toLowerCase()
      const subscriptionTier = tier === 'free' ? 'free' : 'none'
      try {
        const created = await adminApi.createUser({
          name: this.createForm.name,
          email: this.createForm.email,
          subscription_status: 'none',
          subscription_tier: subscriptionTier,
          ...(tier === 'premium' || tier === 'pro'
            ? {
                complimentary_tier: tier === 'pro' ? 'pro' : 'premium',
                complimentary_until: `${this.createForm.complimentary_until || this.subscriptionMinDate}T23:59:59Z`,
              }
            : {}),
          password,
        })
        this.createOpen = false
        this.usersPage = 1
        await this.reloadUsers()
        if (created?.id) {
          this.users = [created, ...this.users.filter((row) => Number(row.id) !== Number(created.id))]
            .slice(0, this.usersPerPage)
          this.selectUser(created.id)
        }
        await this.refreshSnapshotQuiet()
        this.showToast(this.t('admin.toast_created', { password }))
      } catch (error) {
        this.createError = this.formErrorFrom(error)
      } finally {
        this.createSaving = false
      }
    },
    async loadSubscriptionOverview() {
      try {
        this.subscriptionOverview = await adminApi.getSubscriptionOverview()
        this.subscriptionOverviewError = false
      } catch (error) {
        this.subscriptionOverviewError = true
      }
    },
    async loadSubscription(id) {
      this.subscriptionLoading = true
      this.subscriptionError = ''
      try {
        const subscription = await adminApi.getUserSubscription(id)
        if (Number(this.selectedUserId) !== Number(id)) return
        this.subscriptionDetail = subscription
        if (subscription?.complimentary?.until) {
          this.subscriptionForm.until = String(subscription.complimentary.until).slice(0, 10)
        } else if (!this.subscriptionForm.until) {
          this.subscriptionForm.until = this.subscriptionMinDate
        }
      } catch (error) {
        if (Number(this.selectedUserId) === Number(id)) this.subscriptionError = this.t('admin.subscription_load_error')
      } finally {
        if (Number(this.selectedUserId) === Number(id)) this.subscriptionLoading = false
      }
    },
    askSubscription(action) {
      this.subscriptionError = ''
      this.subscriptionForm.pending = action
    },
    async confirmSubscriptionAction() {
      const id = this.selectedUserId
      const pending = this.subscriptionForm.pending
      if (!id || !pending) return
      this.subscriptionBusy = true
      this.subscriptionError = ''
      try {
        let subscription = null
        if (pending === 'grant') {
          subscription = await adminApi.grantComplimentary(id, {
            tier: this.subscriptionForm.tier,
            until: `${this.subscriptionForm.until || this.subscriptionMinDate}T23:59:59Z`,
            confirmed: true,
          })
        } else if (pending === 'expiry') {
          subscription = await adminApi.updateComplimentaryExpiry(id, {
            until: `${this.subscriptionForm.until || this.subscriptionMinDate}T23:59:59Z`,
            confirmed: true,
          })
        } else if (pending === 'revoke') {
          subscription = await adminApi.revokeComplimentary(id, { confirmed: true })
        } else if (pending === 'reset') {
          subscription = await adminApi.resetAllowance(id, {
            features: ['ai_assessment', 'find_ayah', 'assigned_ai_assessment'],
            confirmed: true,
          })
        }
        this.subscriptionDetail = subscription
        this.subscriptionForm.pending = ''
        await this.loadSubscriptionOverview()
      } catch (error) {
        this.subscriptionError = this.formErrorFrom(error)
      } finally {
        this.subscriptionBusy = false
      }
    },
    subscriptionActionLabel(action) {
      const key = {
        grant_complimentary: 'subscription_grant',
        update_complimentary_expiry: 'subscription_update_expiry',
        revoke_complimentary: 'subscription_revoke',
        reset_allowance: 'subscription_reset',
        billing_status_change: 'subscription_billing_change',
        billing_column_change: 'subscription_billing_change',
      }[action]
      return key ? this.t(`admin.${key}`) : action
    },
    jumpToUser(userId) {
      if (!userId) return
      this.selectUser(userId)
    },
    onConsoleKeydown(event) {
      if (this.createOpen || this.deleteOpen || this.confirmOpen || this.drawerOpen) return
      if (event.target && ['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target.tagName)) return
      if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return
      if (!this.users.length) return
      event.preventDefault()
      const index = this.users.findIndex((row) => row.id === this.selectedUserId)
      const next = event.key === 'ArrowDown'
        ? Math.min(this.users.length - 1, (index < 0 ? -1 : index) + 1)
        : Math.max(0, (index < 0 ? 1 : index) - 1)
      this.selectUser(this.users[next].id)
    },
    subscriptionLabel(key) {
      const map = {
        active: 'sub_active',
        trialing: 'sub_trialing',
        canceled: 'sub_canceled',
        past_due: 'sub_past_due',
        none: 'sub_none',
        free: 'tier_free',
        pro: 'tier_premium_plus',
        premium: 'tier_premium',
        premium_plus: 'tier_premium_plus',
      }
      const i18nKey = map[String(key || '').toLowerCase()] || null
      return i18nKey ? this.t(`admin.${i18nKey}`) : String(key || 'none')
    },
    surahBarWidth(row) {
      const percent = Number(row?.percent || 0)
      if (percent <= 0) return '0%'
      return `${Math.max(percent, 2)}%`
    },
    noteLine(row) {
      return [row.surah_name, this.t('admin.ayah_n', { n: row.ayah_number })].filter(Boolean).join(' · ')
    },
    formatItemRange(item) {
      const start = Number(item?.ayah_start || item?.ayah_number || 0)
      const end = Number(item?.ayah_end || 0)
      if (start > 0 && end > 0 && start !== end) return this.t('admin.ayah_range', { start, end })
      if (start > 0) return this.t('admin.ayah_single', { n: start })
      return ''
    },
    formatDateShort(value) {
      if (!value) return ''
      const date = new Date(value)
      if (Number.isNaN(date.getTime())) return ''
      return formatAppDate(date, unwrapLocale(this.$i18n?.locale))
    },
    formatWaitingJoinedAt(row) {
      const label = row?.joined_at
      if (label) return String(label)
      if (!row?.created_at) return ''
      const date = new Date(row.created_at)
      if (Number.isNaN(date.getTime())) return ''
      const parts = new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
        timeZone: 'UTC',
      }).formatToParts(date)
      const pick = (type) => parts.find((part) => part.type === type)?.value || ''
      const day = pick('day')
      const month = pick('month')
      const year = pick('year')
      const hour = pick('hour')
      const minute = pick('minute')
      if (!day || !month || !year) return ''
      return `${day} ${month} ${year}, ${hour}:${minute}`
    },
    formatRelative(value) {
      if (!value) return ''
      const date = new Date(value)
      if (Number.isNaN(date.getTime())) return ''
      const minutes = Math.round((Date.now() - date.getTime()) / 60000)
      if (minutes < 1) return this.t('admin.just_now')
      if (minutes < 60) return this.t('admin.minutes_ago', { n: minutes })
      const hours = Math.round(minutes / 60)
      if (hours < 24) return this.t('admin.hours_ago', { n: hours })
      const days = Math.round(hours / 24)
      if (days === 1) return this.t('admin.yesterday')
      if (days < 8) return this.t('admin.days_ago', { n: days })
      return formatAppDate(date, unwrapLocale(this.$i18n?.locale), { day: 'numeric', month: 'short' })
    },
    memorisedLabel(value) {
      const n = Number(value || 0)
      return n > 0 ? String(n) : this.t('admin.empty_memorised')
    },
    sessionsLabel(value) {
      const n = Number(value || 0)
      return n > 0 ? String(n) : this.t('admin.empty_sessions')
    },
    learningLabel(value) {
      const n = Number(value || 0)
      return n > 0 ? String(n) : this.t('admin.empty_learning')
    },
    lastActiveLabel(value) {
      if (!value) return this.t('admin.empty_last_active')
      return this.formatRelative(value) || this.t('admin.empty_last_active')
    },
    sessionsPill(row) {
      const n = Number(row?.sessions_completed || 0)
      if (n <= 0) return this.t('admin.empty_sessions')
      return this.t('admin.card_sessions', { n })
    },
    memorisedPill(row) {
      const n = Number(row?.memorised_ayahs || 0)
      if (n <= 0) return this.t('admin.empty_memorised')
      return this.t('admin.card_memorised', { n })
    },
    lastActivePill(row) {
      if (!row?.last_activity_at) return this.t('admin.empty_last_active')
      return this.t('admin.card_last_active', { n: this.lastActiveLabel(row.last_activity_at) })
    },
  },
}
</script>
