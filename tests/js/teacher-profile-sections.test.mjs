import assert from 'node:assert/strict'
import { canonicalTeacherProfileSection, teacherProfileFetchSection } from '../../resources/js/scripts/teacher/profileSections.js'

assert.equal(canonicalTeacherProfileSection(''), 'tasks')
assert.equal(canonicalTeacherProfileSection('ai'), 'recitations')
assert.equal(canonicalTeacherProfileSection('progress'), 'recitations')
assert.equal(canonicalTeacherProfileSection('recitation'), 'recitations')
assert.equal(canonicalTeacherProfileSection('reports'), 'memorisation')
assert.equal(canonicalTeacherProfileSection('memorisation'), 'memorisation')
assert.equal(canonicalTeacherProfileSection('homework'), 'tasks')
assert.equal(canonicalTeacherProfileSection('guardians'), 'details')
assert.equal(canonicalTeacherProfileSection('notes'), 'details')
assert.equal(canonicalTeacherProfileSection('messages'), 'tasks')
assert.equal(canonicalTeacherProfileSection('attendance'), 'attendance')

assert.equal(teacherProfileFetchSection('overview'), 'overview')
assert.equal(teacherProfileFetchSection('recitations'), 'ai')
assert.equal(teacherProfileFetchSection('memorisation'), null)
assert.equal(teacherProfileFetchSection('tasks'), 'tasks')
assert.equal(teacherProfileFetchSection('details'), 'overview')
assert.equal(teacherProfileFetchSection('attendance'), 'overview')
assert.equal(teacherProfileFetchSection('messages'), 'tasks')