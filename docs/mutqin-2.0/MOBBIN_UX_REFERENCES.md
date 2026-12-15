# Mutqin 2.0 — Mobbin UI/UX references

Curated from the Mobbin MCP (Dec 2025, refreshed Dec 2026). Use these as pattern references for `/preview`, audience pages, and the teacher / student / parent shells. Links open on [Mobbin](https://mobbin.com).

### Dec 2026 landing composition (`Mutqin20Landing.vue` on `/preview`)

Primary reference (full-page overhaul): [Dub — Branded Links that Stand Out](https://mobbin.com/sites/sections/0feeb440-30ca-49f3-b5d8-0d688a36ea60)

| Mobbin pattern | Mutqin 2.0 implementation |
|----------------|-----------------------------|
| Centered hero + soft mesh glow | `m20-hero` with warm sage/umber glows (Mutqin brand, not Dub purple) |
| Sticky logo / pill nav / Sign Up | `m20-header` |
| Grid product stage + floating UI modules | `m20-showcase` with authentic `/preview/assets` screenshots |
| Dual pill CTAs | Solid ink primary + ghost secondary |
| Supporting sections | Roles list, product tabs, workflow, personal band, sandbox, pricing, FAQ, closing |

Local captures: `docs/mutqin-2.0/reference/mobbin/dub-branded-links.png`

## Landing & marketing

| Pattern | Reference apps | Apply on Mutqin 2.0 |
|--------|----------------|---------------------|
| Hero + product frame | [Uxcel](https://mobbin.com/screens/122232aa-b59f-4c40-a276-2643b6700538), [Brilliant](https://mobbin.com/screens/7556aa28-a154-40e7-9057-262d5e266cdb) | Preview hero: headline stack, single primary CTA, browser frame (`preview-browser`, `preview-product-stage`) |
| Ed-tech social proof | [Duolingo web](https://mobbin.com/screens/502d966c-8af1-4c64-b84c-c24f77e24496), [Codecademy](https://mobbin.com/screens/91a6fcd8-416a-4ba4-a990-c24c70bbef8d) | Ecosystem list + classroom spotlights; credibility without stock clutter |
| Tutor marketplace home | [Preply flow](https://mobbin.com/flows/09bde901-6850-4ca7-8697-41eae76c72ce) | “Next lesson” card metaphor → preview workflow chips + personal learning band |
| Pricing transparency | [Intercom sections](https://mobbin.com/sites/sections/1686d957-b7a3-4020-a0c0-5c9b6d6fa63a), [Railway pricing](https://mobbin.com/sites/sections/8d5853cc-f871-423a-b25d-17dd6158ce11) | Embedded `/preview/pricing`: one plan card, clear monthly framing, full-width mobile CTAs |
| Closing CTA band | [Kit CTA](https://mobbin.com/sites/sections/9feb932d-bb8a-4714-9650-35b6d272e12a), [Sequence hero](https://mobbin.com/sites/sections/a56789ca-9b36-4bbc-a3f6-8b079c297f5f) | `preview-closing-cta`: centered copy, stacked buttons ≤767px |

## Teacher platform

| Pattern | Reference | Apply |
|--------|-----------|--------|
| Class home cards | [Google Classroom Home flow](https://mobbin.com/flows/24e7a5f5-d130-4635-bfd3-9d8d5d223388) | Overview: due-soon + class cards; empty states with one primary action |
| Class story / comms | [ClassDojo Class flow](https://mobbin.com/flows/e39518c4-8dea-4820-bece-d7599f034a1c) | Messages: roster → thread; invite families sidebar on desktop, full-screen thread on phone |
| Session analytics | [SchoolAI switching view](https://mobbin.com/flows/045d4d14-ed89-4340-8c98-70f7c2fed21e) | Student proficiency groups; insights panel (desktop only) |
| Teacher roster | [ClassDojo teacher home](https://mobbin.com/screens/4597e105-75f0-4cf2-ba6a-16484fe9db86) | Students: card list on mobile, table ≥992px; bottom nav (Home, Students, Homework, Messages, More) |

## Student platform

| Pattern | Reference | Apply |
|--------|-----------|--------|
| To-do first | [ClassDojo student home](https://mobbin.com/screens/e66adce1-2ab2-453f-95b1-191846649902) | My Learning: homework rows with dominant “Start”; portfolio actions as icon strip |
| Stories feed | [ClassDojo Stories](https://mobbin.com/screens/06c18b02-d517-48e6-997b-303adb2d50d7) | Messages: single-column feed width on phone |
| Learning paths | [Magnific course player](https://mobbin.com/screens/1ee13691-3fbf-482a-b391-5605533f2288) | Curriculum accordion; sticky “Start” on small viewports |

## Parent platform

| Pattern | Reference | Apply |
|--------|-----------|--------|
| School / Home toggle | [ClassDojo School flow](https://mobbin.com/flows/f2574e2a-ba5d-4d49-b9af-f1f2291b5fb2) | Family overview vs per-child context (`parent-child-select`) |
| Invite families CTA | [ClassDojo class story](https://mobbin.com/screens/ddc80bd2-c4db-4ccf-93cf-c818d37468cc) | Connection onboarding; compact “families connected” on home |
| Lesson snapshot | [Preply home](https://mobbin.com/screens/486b3fd6-e347-4000-97f0-95a7bfaaf870) | Child summary stats + next homework due |

## Cross-platform responsive rules (from references)

1. **992px shell breakpoint** — bottom tab bar (teacher/student); parent uses bottom bar &lt;768px, compact sidebar 768–1199px ([Google Classroom](https://mobbin.com/screens/a60372ef-bf7a-47c4-aa3b-93e48ba854f6) drawer pattern).
2. **44px touch targets** — primary actions and nav ([ClassDojo](https://mobbin.com/screens/e66adce1-2ab2-453f-95b1-191846649902), [Preply](https://mobbin.com/screens/486b3fd6-e347-4000-97f0-95a7bfaaf870)).
3. **List / detail** — messages: inbox OR thread on phone ([Google Classroom](https://mobbin.com/screens/be18f156-7457-4eff-bb48-e7e145c3729d) card grid → stack).
4. **Horizontal pill nav** — audience switcher on preview pages ([Skillshare](https://mobbin.com/screens/b1b53d49-143b-417c-9a25-96718c70da8a) category pills).
5. **No `100vw` width traps** — modals use `min(100%, …)` (see `mobile-viewport-width-contract.test.mjs`).
6. **Safe areas** — `env(safe-area-inset-*)` on bottom nav and message composers (iOS).

## Implementation map

| Area | Primary files |
|------|----------------|
| Preview landing | `Homepage.vue`, `Homepage.css`, `preview-landing-polish.css`, `PreviewAudiencePage.css` |
| Teacher mobile | `teacher-mobile.css`, `TeacherDashboard.css` |
| Student / parent mobile | `TeacherDashboard.css`, `parent-workspace.css`, `platform-mobile.css`, `LearnerStudentMessages.css` |
| QA | `tests/js/landing-preview-responsive.test.mjs`, `tests/js/platform-mobile-shell.test.mjs`, `tests/js/teacher-mobile-*.cjs` |