import { http, withRetry } from './learning'

export const adminApi = {
  async getDashboard(days = 30, { fresh = false } = {}) {
    const safeDays = days === 7 ? 7 : 30
    const { data } = await withRetry(() =>
      http.get('/admin/dashboard', {
        params: {
          days: safeDays,
          fresh: fresh ? 1 : undefined,
        },
        headers: {
          'Cache-Control': 'no-cache',
          Pragma: 'no-cache',
        },
      })
    )
    return data?.data && typeof data.data === 'object' ? data.data : data
  },

  async getFeedbackSync(sinceId = 0) {
    const params = {};
    if (sinceId > 0) params.since_id = sinceId;
    const { data } = await http.get('/admin/feedback/sync', {
      params,
      headers: {
        'Cache-Control': 'no-cache',
        Pragma: 'no-cache',
      },
    });
    return data && typeof data === 'object' ? data : null;
  },

  async getFeedback({
    page = 1,
    per_page = 20,
    q = '',
    status = '',
    type = '',
    date_from = '',
    date_to = '',
  } = {}) {
    const { data } = await withRetry(() =>
      http.get('/admin/feedback', {
        params: {
          page,
          per_page,
          q: q || undefined,
          status: status || undefined,
          type: type || undefined,
          date_from: date_from || undefined,
          date_to: date_to || undefined,
        },
        headers: {
          'Cache-Control': 'no-cache',
          Pragma: 'no-cache',
        },
      })
    )
    return {
      items: Array.isArray(data?.items) ? data.items : [],
      total: Number(data?.total || 0),
      page: Number(data?.page || page || 1),
      per_page: Number(data?.per_page || per_page || 20),
      total_pages: Number(data?.total_pages || 1),
    }
  },

  async getFeedbackDetail(id) {
    const { data } = await withRetry(() => http.get(`/admin/feedback/${id}`))
    return data?.feedback || null
  },

  async updateFeedback(id, payload) {
    const { data } = await http.patch(`/admin/feedback/${id}`, payload)
    return data?.feedback || null
  },

  async deleteFeedback(id) {
    const { data } = await http.delete(`/admin/feedback/${id}`)
    return !!data?.message
  },

  async getWaitingList({ page = 1, per_page = 25, q = '', archived = false } = {}) {
    const { data } = await withRetry(() =>
      http.get('/admin/waiting-list', {
        params: {
          page,
          per_page,
          q: q || undefined,
          archived: archived ? 1 : undefined,
        },
        headers: {
          'Cache-Control': 'no-cache',
          Pragma: 'no-cache',
        },
      })
    )
    const total = Number(data?.total)
    const responsePage = Number(data?.page)
    const responsePerPage = Number(data?.per_page)
    const totalPages = Number(data?.total_pages)
    if (
      !Array.isArray(data?.items)
      || !Number.isInteger(total)
      || total < 0
      || !Number.isInteger(responsePage)
      || responsePage < 1
      || !Number.isInteger(responsePerPage)
      || responsePerPage < 1
      || !Number.isInteger(totalPages)
      || totalPages < 1
    ) {
      throw new Error('Invalid waiting-list response')
    }

    return {
      items: data.items,
      total,
      page: responsePage,
      per_page: responsePerPage,
      total_pages: totalPages,
    }
  },

  async exportWaitingList({ q = '', archived = false } = {}) {
    const { data } = await http.get('/admin/waiting-list/export', {
      params: {
        q: q || undefined,
        archived: archived ? 1 : undefined,
      },
      responseType: 'blob',
    })
    return data
  },

  async getWaitingListAnalytics() {
    const { data } = await withRetry(() => http.get('/admin/waiting-list/analytics'))
    return data
  },

  async getWaitingListLaunchPreview() {
    const { data } = await withRetry(() =>
      http.get('/admin/waiting-list/launch-email/preview', {
        headers: { 'Cache-Control': 'no-cache', Pragma: 'no-cache' },
      })
    )
    return data
  },

  async getWaitingListLaunchStatus() {
    const { data } = await withRetry(() =>
      http.get('/admin/waiting-list/launch-email/status', {
        headers: { 'Cache-Control': 'no-cache', Pragma: 'no-cache' },
      })
    )
    return data
  },

  async sendWaitingListLaunchEmail(payload) {
    const { data } = await withRetry(() => http.post('/admin/waiting-list/launch-email/send', payload))
    return data
  },

  async pumpWaitingListLaunchEmail() {
    const { data } = await http.post('/admin/waiting-list/launch-email/pump')
    return data
  },

  async getRegisteredUserBroadcastPreview(userIds = null) {
    const { data } = await withRetry(() =>
      http.get('/admin/users/broadcast-email/preview', {
        params: userIds?.length ? { user_ids: userIds } : undefined,
        headers: { 'Cache-Control': 'no-cache', Pragma: 'no-cache' },
      })
    )
    return data
  },

  async sendRegisteredUserBroadcastEmail(payload) {
    const { data } = await withRetry(() => http.post('/admin/users/broadcast-email/send', payload))
    return data
  },

  async pumpRegisteredUserBroadcast() {
    const { data } = await http.post('/admin/users/broadcast-email/pump')
    return data
  },

  async getWaitingListEntry(id) {
    const { data } = await withRetry(() => http.get(`/admin/waiting-list/${id}`))
    return data?.entry || null
  },

  async updateWaitingListEntry(id, payload) {
    const { data } = await http.patch(`/admin/waiting-list/${id}`, payload)
    return data?.entry || null
  },

  async deleteWaitingListEntry(id) {
    const { data } = await http.delete(`/admin/waiting-list/${id}`)
    return !!data?.message
  },

  async restoreWaitingListEntry(id) {
    const { data } = await http.post(`/admin/waiting-list/${id}/restore`)
    return data?.entry || null
  },

  async restoreArchivedWaitingList() {
    const { data } = await http.post('/admin/waiting-list/restore-archived')
    return Number(data?.restored || 0)
  },

  async getWaitingListStorage() {
    const { data } = await withRetry(() =>
      http.get('/admin/waiting-list/storage', {
        headers: { 'Cache-Control': 'no-cache', Pragma: 'no-cache' },
      })
    )
    return data
  },

  async importWaitingListCsv(file, { dryRun = false } = {}) {
    const body = new FormData()
    body.append('file', file)
    if (dryRun) body.append('dry_run', '1')
    const { data } = await http.post('/admin/waiting-list/import', body, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    return data
  },

  async syncAlternateWaitingList({ dryRun = false, includeArchived = true } = {}) {
    const { data } = await http.post('/admin/waiting-list/sync-alternate', {
      dry_run: dryRun ? 1 : 0,
      include_archived: includeArchived ? 1 : 0,
    })
    return data
  },

  async getUsers({
    limit = 20,
    page = 1,
    per_page = 20,
    q = '',
    status = '',
    activity = '',
    progress = '',
    sessions = '',
    sort = 'created',
    dir = 'desc',
    account = 'all',
    plan = '',
  } = {}) {
    const { data } = await withRetry(() =>
      http.get('/admin/users', {
        params: {
          limit,
          page,
          per_page,
          q: q || undefined,
          status: status || undefined,
          activity: activity || undefined,
          progress: progress || undefined,
          sessions: sessions || undefined,
          sort: sort || undefined,
          dir: dir || undefined,
          account: account || undefined,
          plan: plan || undefined,
        },
      })
    )
    return {
      users: Array.isArray(data?.users) ? data.users : [],
      total: Number(data?.total || 0),
      page: Number(data?.page || page || 1),
      per_page: Number(data?.per_page || per_page || 20),
      total_pages: Number(data?.total_pages || 1),
    }
  },

  async bulkUsers(payload) {
    const { data } = await http.post('/admin/users/bulk', payload)
    return data && typeof data === 'object' ? data : { updated: 0, deleted: 0, skipped: 0 }
  },

  async getUser(id) {
    const { data } = await withRetry(() => http.get(`/admin/users/${id}`))
    return data && typeof data === 'object' ? data : null
  },

  async createUser(payload) {
    const { data } = await http.post('/admin/users', payload)
    return data?.user || null
  },

  async updateUser(id, payload) {
    const { data } = await http.patch(`/admin/users/${id}`, payload)
    return data && typeof data === 'object' ? data : null
  },

  async getSubscriptionOverview() {
    const { data } = await withRetry(() => http.get('/admin/subscriptions/overview'))
    return data && typeof data === 'object' ? data : null
  },

  async getUserSubscription(id) {
    const { data } = await withRetry(() => http.get(`/admin/users/${id}/subscription`))
    return data?.subscription || null
  },

  async grantComplimentary(id, payload) {
    const { data } = await http.post(`/admin/users/${id}/subscription/complimentary`, payload)
    return data?.subscription || null
  },

  async updateComplimentaryExpiry(id, payload) {
    const { data } = await http.patch(`/admin/users/${id}/subscription/complimentary`, payload)
    return data?.subscription || null
  },

  async revokeComplimentary(id, payload) {
    const { data } = await http.delete(`/admin/users/${id}/subscription/complimentary`, { data: payload })
    return data?.subscription || null
  },

  async resetAllowance(id, payload) {
    const { data } = await http.post(`/admin/users/${id}/subscription/allowance-reset`, payload)
    return data?.subscription || null
  },

  async deleteUser(id) {
    const { data } = await http.delete(`/admin/users/${id}`)
    return !!data?.deleted
  },

  async restoreUser(id) {
    const { data } = await http.post(`/admin/users/${id}/restore`)
    return !!data?.restored
  },

  async forceDeleteUser(id) {
    const { data } = await http.delete(`/admin/users/${id}/force`)
    return !!data?.deleted
  },

  async deleteNote(id) {
    const { data } = await http.delete(`/admin/notes/${id}`)
    return !!data?.deleted
  },

  async getActivity(limit = 100) {
    const { data } = await withRetry(() =>
      http.get('/admin/activity', { params: { limit } })
    )
    return Array.isArray(data?.activity) ? data.activity : []
  },

  async getSessions(limit = 100) {
    const { data } = await withRetry(() =>
      http.get('/admin/sessions', { params: { limit } })
    )
    return Array.isArray(data?.sessions) ? data.sessions : []
  },

  async getAiChecks(limit = 100) {
    const { data } = await withRetry(() =>
      http.get('/admin/ai-checks', { params: { limit } })
    )
    return Array.isArray(data?.attempts) ? data.attempts : []
  },

  async getNotes(limit = 100) {
    const { data } = await withRetry(() =>
      http.get('/admin/notes', { params: { limit } })
    )
    return Array.isArray(data?.notes) ? data.notes : []
  },

  async getContacts({ limit = 100, status = 'pending' } = {}) {
    const { data } = await withRetry(() =>
      http.get('/admin/contacts', { params: { limit, status } })
    )
    return Array.isArray(data?.contacts) ? data.contacts : []
  },

  async resolveContact(id) {
    const { data } = await http.patch(`/admin/contacts/${id}/resolve`)
    return data?.contact || null
  },

  async deleteContact(id) {
    const { data } = await http.delete(`/admin/contacts/${id}`)
    return !!data?.deleted
  },
}
