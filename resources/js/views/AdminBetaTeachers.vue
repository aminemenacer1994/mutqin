<template>
  <section class="beta-directory" aria-labelledby="beta-teachers-title">
    <header>
      <h1 id="beta-teachers-title">Beta teachers</h1>
      <p>A simple view of your teacher beta.</p>
    </header>
    <p class="beta-directory__notice">{{ result?.limitation || 'Registered teachers only. No verified beta invitation roster is available; invited totals and unregistered invitees are unavailable.' }}</p>
    <dl class="beta-directory__metrics" aria-label="All teachers in this view">
      <div v-for="metric in metrics" :key="metric.key">
        <dd>{{ result ? (result.metrics[metric.key] ?? '—') : '—' }}</dd>
        <dt>{{ metric.label }}<span v-if="metric.key === 'invited' && result && !result.roster_available" class="beta-directory__unavailable">Unavailable</span></dt>
      </div>
    </dl>
    <form class="beta-directory__toolbar" role="search" @submit.prevent="changeQuery">
      <label class="beta-directory__search"><span class="visually-hidden">Search teachers by name or email</span><input v-model="search" type="search" placeholder="Search name or email" maxlength="200" @input="queueSearch"></label>
      <label><span class="visually-hidden">Filter teachers</span><select aria-label="Filter teachers" v-model="filter" @change="changeQuery"><option value="all">All teachers</option><option value="unregistered">Not registered</option><option value="no_students">Registered/no students</option><option value="no_homework">Students/no homework</option><option value="homework">Assigned homework</option></select></label>
      <button class="beta-directory__icon" type="button" aria-label="Refresh teachers" :disabled="loading" @click="load"><span aria-hidden="true">↻</span></button>
      <label class="beta-directory__sort">Sort <select aria-label="Sort teachers" :value="`${sort}:${direction}`" @change="mobileSort($event.target.value)"><option v-for="option in sortOptions" :key="option.value" :value="option.value">{{ option.label }}</option></select></label>
    </form>
    <p v-if="error" role="alert" class="beta-directory__state">{{ error }} <button type="button" @click="load">Try again</button></p>
    <div :aria-busy="loading">
      <p v-if="loading" role="status" class="beta-directory__state">Loading teachers…</p>
      <template v-else-if="!error && result">
        <p v-if="!result.data.length" role="status" class="beta-directory__state">{{ filter === 'unregistered' && !result.roster_available ? 'Unregistered invitees are unavailable without a verified invitation roster.' : 'No teachers match your search and filter.' }}</p>
        <template v-else>
          <table class="beta-directory__table">
            <caption class="visually-hidden">Registered teachers, student counts, assigned homework and recorded timestamps</caption>
            <thead><tr><th scope="col">Teacher</th><th scope="col" :aria-sort="ariaSort('registered_at')"><button type="button" @click="sortBy('registered_at')">Registered <span aria-hidden="true">{{ arrow('registered_at') }}</span></button></th><th scope="col">Students</th><th scope="col">Homework</th><th scope="col" :aria-sort="ariaSort('last_login_at')"><button type="button" @click="sortBy('last_login_at')">Last login <span aria-hidden="true">{{ arrow('last_login_at') }}</span></button></th><th scope="col" :aria-sort="ariaSort('last_active_at')"><button type="button" @click="sortBy('last_active_at')">Last active <span aria-hidden="true">{{ arrow('last_active_at') }}</span></button></th></tr></thead>
            <tbody><tr v-for="teacher in result.data" :key="teacher.id"><th scope="row"><strong>{{ teacher.name || 'Name unavailable' }}</strong><span class="beta-directory__email">{{ teacher.email }}</span></th><td>{{ registration(teacher) }}</td><td>{{ teacher.registered ? teacher.student_count : '—' }}</td><td>{{ teacher.registered ? teacher.homework_count : '—' }}</td><td><recorded-time :value="teacher.last_login_at" :registered="teacher.registered" :locale="auth.locale" :timezone="result.timezone" /></td><td><recorded-time :value="teacher.last_active_at" :registered="teacher.registered" :locale="auth.locale" :timezone="result.timezone" /></td></tr></tbody>
          </table>
          <ul class="beta-directory__mobile" aria-label="Teachers">
            <li v-for="teacher in result.data" :key="teacher.id"><strong>{{ teacher.name || 'Name unavailable' }}</strong><span class="beta-directory__email">{{ teacher.email }}</span><p>{{ teacher.registered ? 'Registered: ' : '' }}{{ registration(teacher) }}</p><p>{{ teacher.registered ? teacher.student_count : '—' }} students · {{ teacher.registered ? teacher.homework_count : '—' }} homework</p><div class="beta-directory__time">Last login: <recorded-time :value="teacher.last_login_at" :registered="teacher.registered" :locale="auth.locale" :timezone="result.timezone" /></div><div class="beta-directory__time">Last active: <recorded-time :value="teacher.last_active_at" :registered="teacher.registered" :locale="auth.locale" :timezone="result.timezone" /></div></li>
          </ul>
        </template>
      </template>
    </div>
    <footer>
      <span role="status">{{ result && !error ? `Showing ${result.meta.from || 0}–${result.meta.to || 0} of ${result.meta.total}` : 'Showing —' }}</span>
      <nav aria-label="Teacher pages"><button type="button" aria-label="Previous page" :disabled="loading || !result || page <= 1" @click="goPage(page - 1)">‹</button><button type="button" aria-label="Next page" :disabled="loading || !result || page >= result.meta.last_page" @click="goPage(page + 1)">›</button></nav>
      <small>Last active reflects recorded interactions; updates at most every 5 minutes. Unknown timestamps mean “Not tracked yet”. Times shown in {{ result?.timezone || 'the app timezone' }}.</small>
    </footer>
  </section>
</template>
<script>
import RecordedTime from '../components/admin/RecordedTime.vue'
export default {
  name: 'AdminBetaTeachers',
  components: { RecordedTime },
  props: { auth: { type: Object, default: () => ({}) } },
  data: () => ({ result: null, loading: false, error: '', search: '', filter: 'all', sort: 'registered_at', direction: 'desc', page: 1, searchTimer: null, requestId: 0, abort: null,
    metrics: [{ key: 'invited', label: 'Invited' }, { key: 'registered', label: 'Registered' }, { key: 'added_students', label: 'Added students' }, { key: 'assigned_homework', label: 'Assigned homework' }],
    sortOptions: [{ value: 'registered_at:desc', label: 'Registered: newest first' }, { value: 'registered_at:asc', label: 'Registered: oldest first' }, { value: 'last_login_at:desc', label: 'Last login: newest first' }, { value: 'last_login_at:asc', label: 'Last login: oldest first' }, { value: 'last_active_at:desc', label: 'Last active: newest first' }, { value: 'last_active_at:asc', label: 'Last active: oldest first' }],
  }),
  mounted() { this.load() },
  beforeUnmount() { clearTimeout(this.searchTimer); this.abort?.abort(); this.requestId += 1 },
  methods: {
    async load() {
      clearTimeout(this.searchTimer)
      const id = ++this.requestId
      this.abort?.abort()
      this.abort = new AbortController()
      this.loading = true
      this.error = ''
      try {
        const query = new URLSearchParams({ search: this.search, filter: this.filter, sort: this.sort, direction: this.direction, page: this.page })
        const response = await fetch(`${this.auth.api_url || '/admin/beta-teachers/data'}?${query}`, { credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: this.abort.signal, cache: 'no-store' })
        if (!response.ok) throw new Error('load failed')
        const result = await response.json()
        if (id !== this.requestId) return
        this.result = result
        if (this.page > result.meta.last_page) { this.page = result.meta.last_page; return this.load() }
      } catch (error) {
        if (id === this.requestId && error.name !== 'AbortError') this.error = 'Could not load teachers. Refresh to try again.'
      } finally { if (id === this.requestId) this.loading = false }
    },
    queueSearch() { clearTimeout(this.searchTimer); this.searchTimer = setTimeout(() => this.changeQuery(), 250) },
    changeQuery() { this.page = 1; this.load() },
    goPage(page) { this.page = page; this.load() },
    sortBy(field) { this.direction = this.sort === field && this.direction === 'desc' ? 'asc' : 'desc'; this.sort = field; this.changeQuery() },
    mobileSort(value) { [this.sort, this.direction] = value.split(':'); this.changeQuery() },
    ariaSort(field) { return this.sort === field ? (this.direction === 'desc' ? 'descending' : 'ascending') : 'none' },
    arrow(field) { return this.sort === field ? (this.direction === 'desc' ? '↓' : '↑') : '↕' },
    registration(teacher) { return !teacher.registered ? 'Not registered' : teacher.registered_at ? new Intl.DateTimeFormat(this.auth.locale || 'en', { dateStyle: 'medium', timeZone: this.result.timezone }).format(new Date(teacher.registered_at)) : 'Not tracked yet' },
  },
}
</script>
<style>
.beta-directory { max-width:1200px; width:100%; margin:0 auto; padding:32px; color:#252a28; background:#fff; font:inherit; box-sizing:border-box; }
.beta-directory *, .beta-directory *::before, .beta-directory *::after { box-sizing:border-box; }
.beta-directory h1 { font-size:28px; line-height:1.3; font-weight:650; margin:0 0 6px; color:#252a28; }
.beta-directory header p,.beta-directory__notice { color:#616963; margin:0; }
.beta-directory__notice { font-size:13px; line-height:1.5; margin-top:16px; max-width:850px; }
.beta-directory__metrics { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); margin:28px 0; }
.beta-directory__metrics>div { padding:0 24px; border-inline-start:1px solid #e4e7e5; }
.beta-directory__metrics>div:first-child { padding-inline-start:0; border:0; }
.beta-directory__metrics dd { font-size:30px; line-height:1.3; margin:0 0 4px; font-weight:600; }
.beta-directory__metrics dt { font-size:13px; font-weight:400; color:#616963; }
.beta-directory__unavailable { display:block; font-size:12px; }
.beta-directory__toolbar { display:flex; gap:10px; margin-bottom:20px; flex-wrap:wrap; align-items:center; }
.beta-directory__search { flex:1; min-width:180px; }
.beta-directory input,.beta-directory select,.beta-directory button { font:inherit; font-size:14px; min-height:44px; border:1px solid #dce1dd; border-radius:6px; background:#fff; color:#252a28; box-shadow:none; }
.beta-directory input,.beta-directory select { padding:10px 12px; max-width:100%; }
.beta-directory input { width:100%; }
.beta-directory button { cursor:pointer; padding:8px 12px; }
.beta-directory button:hover:not(:disabled) { background:#f2f7f3; color:#236442; }
.beta-directory button:disabled { opacity:.45; cursor:default; }
.beta-directory :focus-visible { outline:2px solid #286c49; outline-offset:3px; }
.beta-directory__icon { min-width:44px; font-size:24px!important; }
.beta-directory__sort { display:none; }
.beta-directory__table { width:100%; table-layout:fixed; border-collapse:collapse; font-size:14px; }
.beta-directory__table th,.beta-directory__table td { padding:14px 12px; border-bottom:1px solid #e4e7e5; vertical-align:middle; text-align:start; overflow-wrap:anywhere; }
.beta-directory__table thead { background:#f6f7f6; color:#606761; }
.beta-directory__table thead th { font-size:13px; font-weight:500; padding:4px 12px; }
.beta-directory__table thead button { border:0; padding:0; background:transparent; text-align:start; font-size:13px; font-weight:500; }
.beta-directory__table th:first-child { width:28%; }
.beta-directory__table th:nth-child(2) { width:16%; }
.beta-directory__table th:nth-child(3),.beta-directory__table th:nth-child(4) { width:10%; }
.beta-directory__table tbody th { font-weight:400; }
.beta-directory strong { font-weight:600; }
.beta-directory__email { display:block; color:#69716b; font-size:13px; line-height:1.5; overflow-wrap:anywhere; }
.beta-directory__mobile { display:none; list-style:none; margin:0; padding:0; }
.beta-directory__state { padding:28px 0; color:#616963; }
.beta-directory footer { display:flex; flex-wrap:wrap; align-items:center; gap:12px; padding-top:18px; color:#69716b; font-size:13px; }
.beta-directory footer nav { margin-inline-start:auto; display:flex; gap:8px; }
.beta-directory footer button { min-width:44px; font-size:22px; }
.beta-directory footer small { flex-basis:100%; font-size:12px; line-height:1.6; }
.beta-recorded-time { font-size:13px; color:#69716b; }
.beta-recorded-time summary { cursor:pointer; min-height:44px; display:flex; align-items:center; text-decoration:underline dotted; text-underline-offset:3px; border-radius:3px; }
.beta-recorded-time time { display:block; overflow-wrap:anywhere; padding-bottom:8px; line-height:1.5; }
@media(max-width:1023px) {
 .beta-directory { padding:24px; }
 .beta-directory__table { display:none; }
 .beta-directory__mobile { display:block; }
 .beta-directory__mobile li { padding:20px 0; border-bottom:1px solid #e4e7e5; overflow-wrap:anywhere; }
 .beta-directory__mobile p { font-size:14px; margin:8px 0; }
 .beta-directory__time { display:flex; flex-wrap:wrap; align-items:baseline; gap:4px; color:#69716b; font-size:13px; }
 .beta-directory__time .beta-recorded-time { flex:1; min-width:140px; }
 .beta-directory__sort { display:flex; align-items:center; gap:8px; flex-basis:100%; font-size:13px; color:#616963; }
}
@media(max-width:767px) {
 .beta-directory { padding:20px 16px; }
 .beta-directory h1 { font-size:24px; }
 .beta-directory__metrics { grid-template-columns:repeat(2,minmax(0,1fr)); gap:24px 16px; }
 .beta-directory__metrics>div { padding:0; border:0; }
 .beta-directory__metrics dd { font-size:28px; }
 .beta-directory__search { flex-basis:100%; }
 .beta-directory__toolbar>label:not(.beta-directory__search):not(.beta-directory__sort) { flex:1; min-width:0; }
 .beta-directory__toolbar select { width:100%; min-width:0; }
 .beta-directory__sort select { flex:1; width:auto; }
}
</style>
