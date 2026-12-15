# Mobile responsive QA run (2026-12-15)

Orchestrator: `scripts/run-mobile-responsive-qa.sh`

## Static (Node)

| Test | Result |
|------|--------|
| `platform-mobile-shell.test.mjs` | Pass |
| `landing-preview-responsive.test.mjs` | Pass |
| `mobile-viewport-width-contract.test.mjs` | Pass |
| `landing-preview-homepage.test.mjs` | Pass |

## Teacher beta (`127.0.0.1:8125`)

| Step | Result | Notes |
|------|--------|-------|
| Beta onboarding browser | Pass | `qa.{mobile,tablet,desktop}@school.test` |
| Teacher mobile overhaul | Pass | Playwright updated for messages inbox + per-student assignment sheet |
| Teacher mobile states | Pass | |
| Teacher homework reopen | Fail (earlier run) | Needs completed An-Nas fixture; script now seeds via tinker between overhaul and reopen |
| Mobile horizontal overflow (quick) | Pass | On platform DB, not teacher |

Full logs: `docs/mutqin-2.0/evidence/qa-run-20261215-162409.log`

## Platform demo (`127.0.0.1:8001`)

| Step | Result | Notes |
|------|--------|-------|
| `mutqin:seed-platform-demo` | Pass | Password: `MUTQIN_PLATFORM_DEMO_PASSWORD` (default `PlatformDemo1!`) |
| Mobile horizontal overflow (quick) | Pass | |
| Parent platform audit | Pass after env fix | Use `platform.demo.parent.01@mutqin.test` + demo password |
| Student overhaul browser | Fail | `#dash-progress` visibility timeout; test tightened in this session |

Re-run with platform-only: `SKIP_TEACHER_QA=1 bash scripts/run-mobile-responsive-qa.sh` → log `qa-run-20261215-163303.log` (parent + preview pass; student overhaul still failed before test fix).

## Preview (`127.0.0.1:8003`)

| Step | Result | Notes |
|------|--------|-------|
| Landing preview responsive audit | Pass | **32 PNGs** + `report.json` under `docs/mutqin-2.0/reference/screenshots/preview-responsive/` |

Preview user: `preview-qa@mutqin.test` / `Preview-Qa-pass-1` (allowlisted via `MUTQIN_LANDING_PREVIEW_EMAILS`).

## Not automated

- Physical iOS / Android device QA
- Full (non-quick) mobile horizontal overflow matrix

## Re-run

```bash
bash scripts/run-mobile-responsive-qa.sh
# Skip ~5m teacher Playwright phase:
SKIP_TEACHER_QA=1 bash scripts/run-mobile-responsive-qa.sh
```

Teacher overhaul screenshots: `/tmp/mutqin-mobile-overhaul/`. Beta onboarding: `/tmp/mutqin-beta-onboarding-shots/`.