# Manual tests still required

These items were not fully executed. Do not mark them passed from this audit.

Use a staging database that is not production. The local throwaway SQLite file used here has been discarded with the server process.

## Accounts

Create two teachers on the beta host. Finish registration, log out, reset the password from the email, and log in again. Refresh `/teacher` and confirm the session is still the same teacher. Leave the tab idle until the session expires and confirm the next API call does not flash the previous teacher's data.

Turn `AUTH_REQUIRE_EMAIL_VERIFICATION` on in staging if that is the beta setting. Confirm an unverified teacher stops on the verification notice. The automated gate passed only inside PHPUnit.

## Beta limits

The stored cap is now enforced. Register one more teacher than `max_teachers` on the beta host and confirm the form shows the teacher-limit error and does not create the account. The default cap is 50 when the setting is empty.

Confirm real student import stays off, parent invitations stay hidden, and class invite codes stay unavailable.

## Homework on a real student

1. Add a student by name. Do not use the sample classroom.
2. Assign Nazra, Hifz, Tajweed, and Revision.
3. Try to submit as the student. That call stays `403` on the beta host.
4. As the teacher, open the assignment and use Record submission. Nazra can be recorded without audio. Hifz and Tajweed need a voice file. Mark complete stays unavailable until that submission exists.
5. Then return it, record the new attempt, approve it, and reopen it. The done dialog stays read-only.

Sample homework is not this test. It is planted with a submission already saved.

## AI recitation

With Speechmatics mocked or a staging key and a hard usage cap:

- A correct passage, a missing word, a substituted word, and a stop before the end.
- Empty, silent, and non-audio uploads.
- A failed upload and a failed AI request, then one retry that does not create a second attempt.
- Confirm extra words do not lower the wording-match percent. The unit check now expects 50% for two correct words out of four evaluated words.
- Confirm the teacher can override the result. Do not describe the wording match as Tajweed or Makhraj.

The local fixture tests passed. They did not call Speechmatics.

## Browser

On a normal network, not only headless Playwright:

| Viewport | Chromium | Firefox | WebKit |
| --- | --- | --- | --- |
| 320×568 | Overflow not seen on completed views | Not fully run | Not fully run |
| 375×812 | Overflow not seen on completed views | Not fully run | Not fully run |
| 390×844 | Overflow not seen on completed views | Overview and Homework only | Overview and Homework only |
| 430×932 | Overflow not seen on completed views | Not fully run | Not fully run |
| 768×1024 | Overflow not seen on completed views | Not fully run | Not fully run |
| 1440×900 | Overflow not seen on completed views | Overview and Homework only | Overview and Homework only |
| 1920×1080 | Overflow not seen on completed views | Not fully run | Not fully run |

Also check light and dark, back and forward, the homework modal footer on a short screen, keyboard access to Skip tour and Mark complete, and a denied microphone permission. Open the beta feedback control in Safari and confirm the modal opens. WebKit logged a chunk load error even though the file URL returned 200.

Messages was not measured at every Chromium viewport because the page navigated during the check.

## Security

The two-teacher API isolation passed in PHPUnit. Still do this by hand on staging:

- Open the other teacher's student, plan, attendance, message, and audio URLs directly.
- Submit an HTML string in homework feedback and a message, and confirm it renders as text.
- Upload a non-audio file as a voice note.
- Confirm `POST /sign-out` without a token returns `419` in the browser. This was checked locally.

Do not run destructive tests against production.

## Load

Not run. On staging, script 50 teacher sessions reading `/api/teacher/overview`, the student list, and the assignment list. Watch for N+1 queries, duplicate overview requests, and error rates. One overdue student stayed under 180 overview queries in PHPUnit. That is not a 50-teacher result.
