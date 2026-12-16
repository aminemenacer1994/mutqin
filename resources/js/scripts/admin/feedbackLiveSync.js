export const FEEDBACK_SUBMITTED_EVENT = 'mutqin:feedback-submitted';
export const FEEDBACK_LIVE_POLL_MS = 12000;

export function trackLatestFeedbackId(items) {
  if (!Array.isArray(items) || items.length === 0) return 0;
  return items.reduce((max, row) => Math.max(max, Number(row?.id || 0)), 0);
}

export async function fetchFeedbackSync(sinceId = 0) {
  const params = {};
  if (sinceId > 0) params.since_id = sinceId;
  const { data } = await window.axios.get('/api/admin/feedback/sync', {
    params,
    headers: {
      'Cache-Control': 'no-cache',
      Pragma: 'no-cache',
    },
  });
  return data && typeof data === 'object' ? data : null;
}

export function dispatchFeedbackSubmitted(detail) {
  if (typeof window === 'undefined') return;
  window.dispatchEvent(new CustomEvent(FEEDBACK_SUBMITTED_EVENT, { detail: detail || null }));
}