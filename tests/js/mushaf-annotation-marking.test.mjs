import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import { arabicWordLetters } from '../../resources/js/scripts/teacher/arabicWordLetters.js'
import { buildMushafAnnotationOverlayMap, parseMushafWordLocation } from '../../resources/js/scripts/teacher/mushafAnnotationOverlays.js'

test('parseMushafWordLocation', () => {
  assert.deepEqual(parseMushafWordLocation('2:255:12'), { surah: 2, ayah: 255, word_index: 11 })
})

test('overlay map distinguishes teacher marks from AI flags', () => {
  const map = buildMushafAnnotationOverlayMap({
    surah: 1,
    coachings: [{
      ayah: 3,
      word_index: 2,
      corrections: [{ id: 9, category: 'tajweed', body: 'Hold the madd.' }],
    }],
    words: [{ ayah: 4, word_index: 1, status: 'incorrect' }],
    includeAiFlags: true,
  })
  assert.equal(map['1:3:3'].source, 'teacher')
  assert.equal(map['1:4:2'].source, 'ai_word_match')
  assert.equal(map['1:4:2'].category, 'substituted_word')
  assert.equal(map['1:4:2'].tentative, true)
})

test('playback studio wires page mushaf workspace', () => {
  const vue = readFileSync(new URL('../../resources/js/components/teacher/TeacherRecitationPlaybackReview.vue', import.meta.url), 'utf8')
  assert.match(vue, /TeacherMushafMarkingWorkspace/)
  assert.doesNotMatch(vue, /TeacherMushafReviewChrome/)
  assert.match(vue, /TeacherPlaybackSideSection/)
  assert.match(vue, /teacher-playback__mushaf-body/)
  assert.match(vue, /buildMushafAnnotationOverlayMap/)
})

test('published passage reuses the madani page without AI flags', () => {
  const passage = readFileSync(new URL('../../resources/js/components/shared/PublishedMushafPassage.vue', import.meta.url), 'utf8')
  const parent = readFileSync(new URL('../../resources/js/components/parent/ParentFamilyLearning.vue', import.meta.url), 'utf8')
  const student = readFileSync(new URL('../../resources/js/components/teacher/LearnerTeacherSection.vue', import.meta.url), 'utf8')
  assert.match(passage, /publishedOnly: true/)
  assert.match(passage, /includeAiFlags: false/)
  assert.match(passage, /interaction-mode="reading"/)
  assert.match(passage, /TeacherMushafMarkingWorkspace/)
  const workspace = readFileSync(new URL('../../resources/js/components/teacher/TeacherMushafMarkingWorkspace.vue', import.meta.url), 'utf8')
  assert.match(workspace, /session-start-ayah/, 'passage pages keep only the assigned ayah range')
  assert.match(workspace, /session-end-ayah/)
  assert.match(workspace, /session-header-page-number/)
  assert.match(parent, /ParentHomeworkStudioRead/)
  assert.match(parent, /teacher-playback-studio/)
  assert.match(student, /PublishedMushafPassage/)
  assert.match(student, /learner_passage_notes_title/)
  assert.doesNotMatch(student, /homework_mushaf_hint/)
})

test('arabic spelling splits into letters without inventing a glyph map', () => {
  const letters = arabicWordLetters('بِسْمِ')
  assert.deepEqual(letters.map((letter) => letter.glyph), ['بِ', 'سْ', 'مِ'])
  assert.deepEqual(letters.map((letter) => letter.index), [0, 1, 2])
  assert.deepEqual(arabicWordLetters(''), [])
})

test('letter picker and interrupted voice notes stay on the shared controls', () => {
  const playback = readFileSync(new URL('../../resources/js/components/teacher/TeacherRecitationPlaybackReview.vue', import.meta.url), 'utf8')
  const panel = readFileSync(new URL('../../resources/js/components/teacher/TeacherMushafManualMarkPanel.vue', import.meta.url), 'utf8')
  const voice = readFileSync(new URL('../../resources/js/components/teacher/TeacherVoiceNoteControls.vue', import.meta.url), 'utf8')
  const passage = readFileSync(new URL('../../resources/js/components/shared/PublishedMushafPassage.vue', import.meta.url), 'utf8')
  assert.match(playback, /MushafLetterPicker/)
  assert.match(readFileSync(new URL('../../resources/js/components/teacher/MushafLetterPicker.vue', import.meta.url), 'utf8'), /mushaf-letter-picker__letters" dir="rtl"/)
  assert.match(playback, /letter_index/)
  assert.match(panel, /MushafLetterPicker/)
  assert.match(voice, /resolveMicrophoneHelp/)
  assert.match(voice, /visibilitychange/)
  assert.match(voice, /track\.onended/)
  assert.match(voice, /recorder\.start\(1000\)/)
  assert.match(passage, /homework_mushaf_letter/)
})

test('examination shows the prompt page and hides it for mushaf_hide', () => {
  const vue = readFileSync(new URL('../../resources/js/views/HifzExamination.vue', import.meta.url), 'utf8')
  assert.match(vue, /TeacherMushafMarkingWorkspace/)
  assert.match(vue, /showsPromptMushaf/)
  assert.match(vue, /question\.mode === 'mushaf_hide'/)
  assert.match(vue, /:ayah-to="Number\(question\.end_ayah \|\| question\.ayah\)"/)
})

test('a scheduled lesson marks on that lesson, not a shared live context', () => {
  const attendance = readFileSync(new URL('../../resources/js/components/teacher/TeacherAttendanceSection.vue', import.meta.url), 'utf8')
  const panel = readFileSync(new URL('../../resources/js/components/teacher/TeacherMushafManualMarkPanel.vue', import.meta.url), 'utf8')
  assert.match(attendance, /context-type="teacher_lesson"/)
  assert.match(attendance, /:context-id="activeLesson\.id"/)
  assert.match(attendance, /teacher-attendance__saved-notice/)
  assert.match(attendance, /runAttendanceUndo/)
  assert.match(panel, /contextType/)
  assert.doesNotMatch(panel, /context_type: 'manual_live'/)
})

test('learner passage notes are translated beyond English', () => {
  for (const locale of ['ar', 'es', 'fr', 'id', 'tr', 'ur']) {
    const file = JSON.parse(readFileSync(new URL(`../../resources/js/locales/${locale}.json`, import.meta.url), 'utf8'))
    const title = file.teacher?.learner_passage_notes_title
    assert.equal(typeof title, 'string')
    assert.notEqual(title, 'Teacher notes on this passage')
  }
})

test('madani words accept annotation overlays', () => {
  const word = readFileSync(new URL('../../resources/js/components/madani/MadaniWord.vue', import.meta.url), 'utf8')
  assert.match(word, /annotationOverlays/)
  assert.match(word, /mushaf-annotation-overlay/)
})