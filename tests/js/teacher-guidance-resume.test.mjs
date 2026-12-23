import assert from 'node:assert/strict'
import { resumeTeacherTourStep, TEACHER_TOUR_VERSION } from '../../resources/js/scripts/teacher/workspaceTour.js'
assert.equal(resumeTeacherTourStep(), 0)
assert.equal(resumeTeacherTourStep({ status: 'skipped', version: TEACHER_TOUR_VERSION, step: 1 }), 1)
assert.equal(resumeTeacherTourStep({ status: 'active', version: TEACHER_TOUR_VERSION, step: 2 }), 2)
assert.equal(resumeTeacherTourStep({ status: 'completed', version: TEACHER_TOUR_VERSION, step: 2 }), 0)
assert.equal(resumeTeacherTourStep({ status: 'skipped', version: 2, step: 2 }), 1)
assert.equal(resumeTeacherTourStep({ status: 'skipped', version: 2, step: 6 }), 5)
assert.equal(resumeTeacherTourStep({ version: TEACHER_TOUR_VERSION, step: -1 }), 0)
assert.equal(resumeTeacherTourStep({ version: TEACHER_TOUR_VERSION, step: 100 }), 5)
console.log('Teacher guidance resumes current and legacy progress')
