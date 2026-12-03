import assert from 'node:assert/strict'
import fs from 'node:fs'
import {
  PRACTICE_SELF_TOOL_IDS,
  PRACTICE_SURAHS,
  STUDENT_HOME_PRACTICE_TOOL_IDS,
  buildStudentPracticeTools,
  practicePassageHref,
  practiceSessionContext,
  practiceReturnHref,
  practiceToolHref,
} from '../../resources/js/scripts/dashboard/studentPractice.js'
import {
  acceptRecitationProviderResponse,
  attemptAffectsScoring,
  classifyRecitationAttempt,
} from '../../resources/js/scripts/audio/recitationAttemptGuard.js'

const base = '/memorisation?ignored=1'

assert.deepEqual(PRACTICE_SELF_TOOL_IDS, [
  'memorise', 'revise', 'recite', 'mushaf', 'hide', 'listen', 'one', 'find', 'saved',
])

const memorise = new URL(practiceToolHref(base, 'memorise'), 'https://mutqin.test')
assert.equal(memorise.searchParams.get('setup'), '1')
assert.equal(memorise.searchParams.get('goal'), 'memorise')
assert.equal(memorise.searchParams.get('return'), 'dashboard')
assert.equal(memorise.searchParams.get('return_tab'), 'home')
assert.equal(memorise.searchParams.get('assignment_recipient'), null)

const revise = new URL(practiceToolHref(base, 'revise'), 'https://mutqin.test')
assert.equal(revise.searchParams.get('goal'), 'revise')

const recite = new URL(practiceToolHref(base, 'recite'), 'https://mutqin.test')
assert.equal(recite.searchParams.get('goal'), 'test')
assert.equal(recite.searchParams.get('assignment_recipient'), null)

const mushaf = new URL(practiceToolHref(base, 'mushaf'), 'https://mutqin.test')
assert.equal(mushaf.searchParams.get('view'), 'madani_mushaf')

const hide = new URL(practiceToolHref(base, 'hide'), 'https://mutqin.test')
assert.equal(hide.searchParams.get('technique'), 'blur')
assert.equal(hide.searchParams.get('setup'), '1')

const listen = new URL(practiceToolHref(base, 'listen'), 'https://mutqin.test')
assert.equal(listen.searchParams.get('practice_tool'), 'talqin')
assert.equal(listen.searchParams.has('technique'), false)

const one = new URL(practiceToolHref(base, 'one'), 'https://mutqin.test')
assert.equal(one.searchParams.get('practice_tool'), 'focus')

const find = new URL(practiceToolHref(base, 'find'), 'https://mutqin.test')
assert.equal(find.searchParams.get('panel'), 'find')
assert.equal(find.searchParams.get('return_tab'), 'home')
assert.equal(find.searchParams.get('assignment_recipient'), null)

const saved = new URL(practiceToolHref(base, 'saved'), 'https://mutqin.test')
assert.equal(saved.searchParams.get('panel'), 'saved')
assert.equal(saved.searchParams.get('return'), 'dashboard')

const hubMemorise = new URL(practiceToolHref(base, 'memorise', { returnTab: 'practice' }), 'https://mutqin.test')
assert.equal(hubMemorise.searchParams.get('return_tab'), 'practice')

const recommended = new URL(practiceReturnHref('/memorisation?surah=2&from=12&to=14&review=1&weak=2%3A12%3A3&attempt=7&assignment_recipient=99'), 'https://mutqin.test')
assert.equal(recommended.searchParams.get('from'), '12')
assert.equal(recommended.searchParams.get('to'), '14')
assert.equal(recommended.searchParams.get('weak'), '2:12:3')
assert.equal(recommended.searchParams.get('attempt'), '7')
assert.equal(recommended.searchParams.get('return_tab'), 'practice')
assert.equal(recommended.searchParams.get('assignment_recipient'), null)

assert.equal(PRACTICE_SURAHS.length, 114)
assert.equal(PRACTICE_SURAHS[0].ayahCount, 7)
assert.equal(PRACTICE_SURAHS[113].ayahCount, 6)
for (const [tool, goal] of [['memorise', 'memorise'], ['revise', 'revise'], ['recite', 'test'], ['hide', 'memorise']]) {
  const direct = new URL(practicePassageHref(base, tool, { surah: 2, from: 12, to: 14 }), 'https://mutqin.test')
  assert.equal(direct.searchParams.get('goal'), goal)
  assert.equal(direct.searchParams.get('setup'), null)
  assert.equal(direct.searchParams.get('surah'), '2')
  assert.equal(direct.searchParams.get('from'), '12')
  assert.equal(direct.searchParams.get('to'), '14')
  assert.equal(direct.searchParams.get('return_tab'), 'practice')
  assert.equal(direct.searchParams.get('assignment_recipient'), null)
  assert.equal(direct.searchParams.get('ai_check'), tool === 'recite' ? '1' : null)
  assert.equal(direct.searchParams.get('technique'), tool === 'hide' ? 'blur' : null)
}
assert.equal(practicePassageHref(base, 'recite', { surah: 1, from: 7, to: 8 }), null)
assert.equal(practicePassageHref(base, 'revise', { surah: 0, from: 1, to: 1 }), null)
const directRead = new URL(practicePassageHref(base, 'mushaf', { surah: 1, from: 1, to: 2 }), 'https://mutqin.test')
assert.equal(directRead.searchParams.get('view'), 'madani_mushaf')
assert.equal(directRead.searchParams.get('surah'), '1')
assert.equal(directRead.searchParams.get('from'), '1')
assert.equal(directRead.searchParams.get('to'), '2')
assert.equal(directRead.searchParams.get('goal'), null)
const chosenInsteadOfRecommendation = new URL(practicePassageHref('/memorisation?review=1&weak=2%3A12%3A3&prior_assessment=5&assignment_recipient=99', 'revise', { surah: 3, from: 1, to: 2 }), 'https://mutqin.test')
assert.equal(chosenInsteadOfRecommendation.searchParams.get('surah'), '3')
assert.equal(chosenInsteadOfRecommendation.searchParams.get('review'), '1')
assert.equal(chosenInsteadOfRecommendation.searchParams.get('weak'), null)
assert.equal(chosenInsteadOfRecommendation.searchParams.get('prior_assessment'), null)
assert.equal(chosenInsteadOfRecommendation.searchParams.get('assignment_recipient'), null)

const hubTools = buildStudentPracticeTools({
  t: (key) => key,
  base,
  toolIds: STUDENT_HOME_PRACTICE_TOOL_IDS,
})
assert.equal(hubTools.length, 3)
const allTools = buildStudentPracticeTools({ t: (key) => key, base, returnTab: 'practice' })
assert.equal(allTools.length, PRACTICE_SELF_TOOL_IDS.length)
assert.ok(allTools.every((row) => row.href.includes('return_tab=practice')))

assert.equal(practiceSessionContext(0), 'practice')
assert.equal(practiceSessionContext(null), 'practice')
assert.equal(practiceSessionContext(42), 'assignment')

const silence = classifyRecitationAttempt({ result: { noSpeech: true } })
assert.equal(silence.validCheck, false)
assert.equal(attemptAffectsScoring(silence), false)
assert.equal(silence.class, 'silence_no_speech')

const empty = classifyRecitationAttempt({ blob: new Blob([], { type: 'audio/webm' }), durationSeconds: 0 })
assert.equal(empty.validCheck, false)
assert.equal(attemptAffectsScoring(empty), false)

const denied = classifyRecitationAttempt({ result: { micDenied: true } })
assert.equal(denied.class, 'microphone_denied')
assert.equal(attemptAffectsScoring(denied), false)

const stale = classifyRecitationAttempt({ activeAttemptId: 'a', responseAttemptId: 'b' })
assert.equal(stale.class, 'cancelled_stale')
assert.equal(acceptRecitationProviderResponse('a', 'b'), false)
assert.equal(acceptRecitationProviderResponse('a', 'a'), true)

const navigation = fs.readFileSync(new URL('../../resources/js/scripts/dashboard/studentDashboardNavigation.js', import.meta.url), 'utf8')
assert.match(navigation, /id: 'practice'/)
assert.match(navigation, /pane === 'practice'/)

const dashboard = fs.readFileSync(new URL('../../resources/js/views/Dashboard.vue', import.meta.url), 'utf8')
assert.match(dashboard, /studentPane === 'practice'/)
assert.match(dashboard, /id="dash-practice"/)
assert.match(dashboard, /<StudentPracticeWorkspace/)
assert.match(dashboard, /practiceWeakSpots\(\)/)
assert.match(dashboard, /openProgressAssignment/)
assert.match(dashboard, /filterLearningAssignments/)

const workspace = fs.readFileSync(new URL('../../resources/js/components/dashboard/StudentPracticeWorkspace.vue', import.meta.url), 'utf8')
assert.match(workspace, /data-mode="tool.key"/)
assert.match(workspace, /practice_ai_scope/)
assert.match(workspace, /open-assignment/)
assert.match(workspace, /<PublishedMushafPassage/)
assert.match(workspace, /practicePassageHref\(tool\.href, tool\.key, this\.passage\)/)

const memorisation = fs.readFileSync(new URL('../../resources/js/views/Memorisation.js', import.meta.url), 'utf8')
assert.match(memorisation, /const technique = techniqueParam === 'blur' \? 'blur' : null/)
assert.match(memorisation, /practice_tool/)
assert.match(memorisation, /entry\.panel === 'find'/)
assert.match(memorisation, /openQuranSearchModal\(\)/)
assert.match(memorisation, /isExplicitDashboardEntry = dashboardEntryIntent\?\.returnTo === 'dashboard'/)
assert.match(memorisation, /dashboardEntryReturnHref \|\| this\.readDashboardEntryIntent\(\)\?\.returnTo === 'dashboard'/)
assert.match(memorisation, /dashboardContext\.readingViewMode === 'madani_mushaf'/)
assert.match(memorisation, /flushSessionLifecycleForBackground/)
assert.match(memorisation, /Speechmatics|speechmatics/i)

const view = fs.readFileSync(new URL('../../resources/js/views/Memorisation.vue', import.meta.url), 'utf8')
assert.match(view, /workspace-session-context/)
assert.match(view, /practice-mic-status/)
assert.match(view, /data-reading-mode/)
