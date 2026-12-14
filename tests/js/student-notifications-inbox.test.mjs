import assert from 'node:assert/strict'
import fs from 'node:fs'

const dashboard = fs.readFileSync(new URL('../../resources/js/views/Dashboard.vue', import.meta.url), 'utf8')
const api = fs.readFileSync(new URL('../../resources/js/scripts/api/learning.js', import.meta.url), 'utf8')
const inbox = fs.readFileSync(new URL('../../resources/js/components/notifications/NotificationCentre.vue', import.meta.url), 'utf8')
const parentDash = fs.readFileSync(new URL('../../resources/js/views/ParentDashboard.vue', import.meta.url), 'utf8')
const teacherDash = fs.readFileSync(new URL('../../resources/js/views/TeacherDashboard.vue', import.meta.url), 'utf8')

assert.match(dashboard, /LearnerStudentNotifications/)
const messagesPane = dashboard.match(/studentPane === 'messages'[\s\S]*?showLearnerSettings/)?.[0] || ''
assert.ok(messagesPane.length > 0, 'Messages pane block is present')
assert.doesNotMatch(messagesPane, /LearnerStudentNotifications/, 'Messages pane does not include the notifications inbox')
assert.match(dashboard, /openStudentNotice/)
assert.match(dashboard, /studentNoticeUnread/)
assert.match(api, /getStudentNotifications/)
assert.match(api, /\/me\/notifications/)
assert.match(inbox, /markAllStudentNotificationsRead/)
assert.match(inbox, /audience: 'student'|'parent'|'teacher'/)
assert.doesNotMatch(parentDash, /NotificationCentre/, 'Parent messages no longer include the notifications inbox')
assert.match(parentDash, /openParentNotice/)
assert.doesNotMatch(teacherDash, /NotificationCentre/, 'Teacher dashboard no longer mounts the notifications panel')
assert.match(api, /getTeacherNotifications/)

console.log('student-notifications-inbox.test.mjs: ok')