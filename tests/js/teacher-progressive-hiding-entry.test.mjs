import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const dashboard = readFileSync(new URL('../../resources/js/views/TeacherDashboard.vue', import.meta.url), 'utf8')
const profile = readFileSync(new URL('../../resources/js/components/teacher/TeacherStudentProfileSection.vue', import.meta.url), 'utf8')
const memorisation = readFileSync(new URL('../../resources/js/views/Memorisation.js', import.meta.url), 'utf8')
const locale = readFileSync(new URL('../../resources/js/locales/en.json', import.meta.url), 'utf8')

assert.match(dashboard, /:memorisation-url="memorisationUrl"/, 'The approved memorisation route reaches the student profile')
assert.match(dashboard, /return teacherBeta\.value \? '' : '\/memorisation'/, 'Beta keeps the student memorisation workspace closed')
assert.match(profile, /section === 'memorisation'/, 'The student profile still opens the progress section')
assert.match(profile, /TeacherHifzProgress/, 'Progress evidence stays on the student profile')
assert.match(locale, /It does not change this student's records/, 'The scope is honest about student data')
assert.match(memorisation, /const technique = techniqueParam === 'blur' \? 'blur' : null/, 'Only the supported explicit tool is accepted from the URL')
assert.match(memorisation, /explicitTechnique: Boolean\(entry\.technique\)/, 'A direct entry is distinct from a recommendation')
assert.match(memorisation, /options\.explicitTechnique && techniqueId === 'blur'/, 'Only a deliberate launch can turn Progressive Hiding on')
assert.match(memorisation, /'attempt', 'technique'/, 'The consumed tool URL is removed after it is applied')

console.log('teacher progressive hiding entry ok')
