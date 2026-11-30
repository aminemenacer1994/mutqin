import assert from 'node:assert/strict'
import test from 'node:test'
import { studentHomeworkHeaderLine, studentHomeworkProgressLine, withMetricScope } from '../../resources/js/scripts/teacher/homeworkMonitor.js'

const t = (key, params = {}) => {
  const strings = {
    'teacher.monitor_week': 'This week',
    'teacher.monitor_month': 'This month',
    'teacher.metric_scope_all': 'All time',
    'teacher.monitor_header_line': '{scope}: {completed} of {assigned} done · {open} open',
    'teacher.monitor_progress_line': '{completed} of {assigned} done · {open} open',
  }
  return (strings[key] || key).replace(/\{(\w+)\}/g, (_, name) => String(params[name] ?? ''))
}

test('student header is one scoped line', () => {
  const line = studentHomeworkHeaderLine(t, {
    tasks: { assigned: 4, completed: 1, outstanding: 3 },
  }, 'week')
  assert.equal(line, 'This week: 1 of 4 done · 3 open')
})

test('profile hero uses progress without repeated scope', () => {
  const line = studentHomeworkProgressLine(t, {
    tasks: { assigned: 4, completed: 1, outstanding: 3 },
  })
  assert.equal(line, '1 of 4 done · 3 open')
})

test('all-time numbers keep their scope when the label does not already say it', () => {
  assert.equal(withMetricScope('Memorised', 'All time'), 'Memorised · All time')
  assert.equal(withMetricScope('Memorised · All time', 'All time'), 'Memorised · All time')
})
