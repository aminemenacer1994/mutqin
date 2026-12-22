import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'

const source = readFileSync(new URL('../../resources/js/components/teacher/TeacherRecitationPlaybackReview.vue', import.meta.url), 'utf8')
const template = source.slice(source.indexOf('<template>'), source.indexOf('<script>'))
const css = readFileSync(new URL('../../resources/js/views/TeacherDashboard.css', import.meta.url), 'utf8')

function sectionIndex(tone) {
  return template.indexOf(`tone="${tone}"`)
}

const wording = sectionIndex('wording')
const attention = sectionIndex('attention')
const assessment = sectionIndex('assessment')
const response = sectionIndex('response')
assert.ok(
  wording > 0 && attention > wording && assessment > attention && response > assessment,
  'Wording summary, attention, assessment, then feedback',
)
assert.equal(sectionIndex('revision'), -1, 'Assign revision is not shown in the review studio')
assert.match(template, /teacher-plan-steps teacher-playback__steps/, 'The review flow shows its steps')
assert.match(source, /playback_step_check/, 'Step one is check result')
assert.match(source, /playback_step_follow_up/, 'Step two is assessment and follow-up')
assert.doesNotMatch(source, /playback_step_complete/, 'Complete is not a third step')
assert.doesNotMatch(template, /recordingRequestPrimary/, 'Request another recording is not duplicated in the footer')
assert.match(template, /!hasAudio[\s\S]*btn btn-primary btn-sm[\s\S]*recording_request/, 'The missing-recording strip promotes request another recording')
assert.match(template, /workflowStep === 2[\s\S]*teacher-playback__mark/, 'Complete review stays on the final step')
assert.doesNotMatch(template, /tone="private"/, 'Private note is not shown in the review')
assert.match(template, /playback_ai_wording_only/, 'AI flags stay distinct from Tajweed and pronunciation')
assert.match(template, /checkerScore/, 'Wording summary shows the existing percent score')
assert.match(template, /playback_heard_live/, 'A teacher can record a live hearing')
assert.match(template, /playback_listen_first/, 'A recording asks the teacher to listen first')
assert.match(template, /playback_sound_needs_evidence/, 'Evidence notice appears when Tajweed or pronunciation is still unverified')
assert.doesNotMatch(template, /playback_feedback_optional/, 'Written feedback skips optional helper copy')
assert.match(template, /teacher-playback__mark/, 'Mark complete stays in the footer')
assert.match(template, /teacher\.task_mark_complete/, 'Recitation footer uses Mark complete')
assert.match(template, /teacher\.close/, 'Recitation footer includes Close')
assert.match(template, /playback_next/, 'Next stays in the footer')
assert.match(template, /teacher-playback__status--empty/, 'An unavailable playback renders a visible state')
assert.match(template, /teacher-playback__empty[\s\S]*\$emit\('close'\)/, 'An unavailable playback can be closed directly')
assert.match(source, /wordMetaDrafts/, 'Finding drafts survive word changes')
assert.match(css, /\.teacher-playback__panel:not\(\[open\]\) > :not\(summary\) \{ display: none; \}/, 'Closed sections keep their fields mounted')
assert.match(css, /overflow-x: hidden/, 'The review body does not scroll sideways')
assert.match(css, /\.teacher-dialog\.teacher-playback-studio \.modal-body \{[^}]*overflow-y:\s*auto/, 'The review body scrolls')
assert.match(css, /\.teacher-dialog\.teacher-playback-studio \.modal-body \{[^}]*padding-bottom:\s*40px/, 'The review body keeps clearance above the footer')
assert.match(css, /\.teacher-dialog\.teacher-playback-studio\.is-unavailable \.modal-content \{ height: auto; \}/, 'An unavailable playback does not reserve the full studio height')
assert.doesNotMatch(css, /\.teacher-playback__side[^{]*\{[^}]*overflow-y:\s*auto/, 'The coaching column is not a nested scroller')
assert.match(css, /\.teacher-playback-studio \.modal-footer \{ flex: 0 0 auto; \}/, 'The review footer stays visible')
assert.match(css, /grid-template-columns: minmax\(0, 65fr\) minmax\(280px, 35fr\)/, 'Desktop keeps the reading and review panels at 65/35')
assert.match(css, /\.teacher-playback__main \{ position: sticky; top: 0; align-self: start; max-height: none; overflow: visible; \}/, 'Long passages are not clipped by the reading panel')

console.log('teacher playback review layout ok')