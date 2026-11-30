# MUTQIN 2.0 — Interactive Mushaf mistake marking

**Status:** Teacher playback + manual live marking (Nov 2026)  
**Constraints:** Manual teacher assessment only; no AI Tajweed/Makharij scores.

## Implemented

| Area | Notes |
|------|-------|
| Authentic Madani page mushaf in playback studio | `TeacherMushafMarkingWorkspace` + `MadaniSpread` |
| Reading vs Mark mistakes modes | Toolbar in workspace; reading seeks audio, marking opens coaching |
| Passage lines vs Mushaf pages | Toggle in `TeacherRecitationPlaybackReview` |
| Non-destructive overlays | `MadaniWord` semantic underlines; Tajweed ink unchanged |
| Categories | memorisation, tajweed, makharij, pronunciation, hesitation, fluency, other |
| AI vs teacher distinction | Dashed tentative underlines for wording-match flags |
| Multiple annotations / undo | Corrections per word; soft-delete via `DELETE …/corrections/{id}` |
| Manual marking without recording | `mushaf_annotations` + `TeacherMushafManualMarkPanel` |
| Recurring mistakes | Existing `TeacherWordCoachingService::recurringForLearner` (stable surah/ayah/word ids) |

## APIs

- `POST/GET/DELETE /api/teacher/students/{student}/mushaf-annotations` — manual / live contexts
- Extended `POST …/playback/words` with `category`, `severity`, `publish`
- `DELETE …/playback/corrections/{correction}` — remove annotation (undo)

## Granularity

- **Letter-level selection:** the teacher picks a letter from the canonical Arabic spelling of the word. The Mushaf underline stays on the whole word, because Madani v2 pages are glyph codes and have no glyph→letter map.
- **Live lesson:** the attendance register embeds the manual panel on the selected lesson with `context_type=teacher_lesson` and that lesson id.
- **Examination:** the examination screen shows the prompt ayah on the Madani page. `mushaf_hide` stays text-only. Review after submission stays on playback and the assignment.

## Tests

```bash
php artisan test tests/Feature/MushafAnnotationMarkingTest.php
node --test tests/js/mushaf-annotation-marking.test.mjs
```

## Manual QA

1. Open teacher playback studio → switch **Mushaf pages** → **Mark mistakes**.
2. Tap a word → choose category → send correction → underline appears.
3. Confirm AI dashed underline differs from solid teacher underline.
4. Toggle **Reading** → tap word → playback seeks.
5. Optional: embed `TeacherMushafManualMarkPanel` on a student profile for live marking without audio.