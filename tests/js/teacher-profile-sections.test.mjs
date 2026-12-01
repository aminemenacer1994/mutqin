import assert from 'node:assert/strict'
import { canonicalTeacherProfileSection, teacherProfileFetchSection } from '../../resources/js/scripts/teacher/profileSections.js'

assert.equal(canonicalTeacherProfileSection(''), 'overview')
assert.equal(canonicalTeacherProfileSection('ai'), 'progress')
assert.equal(canonicalTeacherProfileSection('recitation'), 'progress')
assert.equal(canonicalTeacherProfileSection('reports'), 'progress')
assert.equal(canonicalTeacherProfileSection('homework'), 'tasks')
assert.equal(canonicalTeacherProfileSection('guardians'), 'details')
assert.equal(canonicalTeacherProfileSection('notes'), 'details')
assert.equal(canonicalTeacherProfileSection('messages'), 'messages')
assert.equal(canonicalTeacherProfileSection('attendance'), 'attendance')

assert.equal(teacherProfileFetchSection('overview'), 'overview')
assert.equal(teacherProfileFetchSection('progress'), 'ai')
assert.equal(teacherProfileFetchSection('tasks'), 'tasks')
assert.equal(teacherProfileFetchSection('details'), 'overview')
assert.equal(teacherProfileFetchSection('attendance'), 'overview')
assert.equal(teacherProfileFetchSection('messages'), 'messages')
