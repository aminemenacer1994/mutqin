# Billing QA agent

Reusable runner for Phase 9 exact access tests, environment guards, and evidence. Expected results come from `tests/Fixtures/Billing/Phase9ExpectedAccess.php`, not from `AccessResolver` or `config/catalogue.php`.

Pay / cancel / refund / plan-change journeys for Premium and Premium Plus: follow `.agents/skills/billing-lifecycle-qa/SKILL.md` and `docs/billing-lifecycle-qa-checklist.md`. This runner does not replace that hosted-Checkout lifecycle pass.

Policy pin: **Phase 3.5 matrix + catalogue `2` + HEAD `c86f3759` + granular capability map**.

The installed billing stack is the existing Laravel Stripe HTTP client. This runner does not add Cashier.

## Commands

Every run needs an explicit mode, account, allowlisted host, and run ID. Missing or mismatched values fail closed.

```
php artisan billing:qa \
  --mode=sandbox \
  --account=acct_1Tffi9KHwZ9fhmRp \
  --host=localhost \
  --run-id=local-sandbox-1 \
  --price-premium-monthly=price_1UsBibKHwZ9fhmRp6VtMLyKK \
  --price-premium-yearly=price_1UsBibKHwZ9fhmRpfRtd6Fbw \
  --price-premium-plus-monthly=price_1UsBicKHwZ9fhmRpNuEKvimW \
  --price-premium-plus-yearly=price_1UsBicKHwZ9fhmRpZMO8yN9a
```

Isolated PHPUnit / CI uses the testing account:

```
php artisan billing:qa --mode=sandbox --account=acct_phpunit --host=localhost --run-id=ci-local
```

Live read-only inspection:

```
php artisan billing:qa \
  --mode=live-readonly \
  --account=acct_1TffhwGnjnR8GCMX \
  --host=mutqin.ai \
  --run-id=live-readonly-1 \
  --price-premium-monthly=price_1UZsO6GnjnR8GCMXSV6BF8Ql \
  --price-premium-yearly=price_1UZslNGnjnR8GCMX8laCHfmS \
  --price-premium-plus-monthly=price_1UkS0BGnjnR8GCMXaOcWCS45 \
  --price-premium-plus-yearly=price_1UkS0CGnjnR8GCMXpTTT8jqy
```

Live-canary stays disabled unless `storage/app/billing-qa/canary-approval.json` names operator-owned accounts, exact actions, cost ceiling, duration, and cleanup.

## Setup

1. Use an isolated app, database, queues, mail, and storage for sandbox work.
2. Load test-mode Stripe credentials only for sandbox. Do not copy live price IDs into the sandbox map.
3. Keep production write credentials outside this runner. Live-readonly inspects public pages, unsigned webhook rejection, and allowlisted reads.
4. Evidence is written to `storage/app/billing-qa/<run-id>/` as redacted JSON, JUnit, Markdown, a manifest, and an action journal.

## Modes

| Mode | Allowed | Blocked |
| --- | --- | --- |
| `sandbox` | Isolated PHPUnit, synthetic users, test cards / Test Clocks when sandbox credentials are present | Live keys, live price IDs, production hosts |
| `live-readonly` | GET/HEAD, unsigned webhook 400 probe, public pricing/health | Session creation, quota consumption, Checkout, customer writes, replay, repair, fault/load tests, real payments |
| `live-canary` | Only the approved operator actions | Everything else, including ordinary customers and live test cards |

## Stop and cleanup

```
php artisan billing:qa --engage-kill-switch
```

Remove `storage/app/billing-qa/KILL` to resume. Cleanup deletes only run-owned evidence under that run ID. Canary cleanup does not reverse fees, emails, or audit history.

Retries are bounded (`config/billing_qa.php`). Unknown payment outcomes must be reconciled before any retry. This runner never retries payment-producing actions.

## Capability coverage

Expected allow/deny values live only in `tests/Fixtures/Billing/Phase9ExpectedAccess.php`.

| Capability | Free | Premium | Premium Plus | Coverage |
| --- | --- | --- | --- | --- |
| Essential practice: Mushaf, range, start/pause/resume, reciter, playback, repeat, speed, complete hide/reveal | Yes | Yes | Yes | Named fixture + UI/API tests |
| Advanced practice: progressive/partial/adjustable hiding, word reveal, selective masking, memory-word cues, join ayahs | No | Yes | Yes | Distinction tests |
| Ordinary translation / transliteration | Yes | Yes | Yes | Fixture |
| Word-by-word glosses | No | Yes | Yes | Verified Phase 3.5 policy |
| AI checks / day | 5 | 20 | Unlimited | Boundaries 4/5/6 and 19/20/21 |
| Find an Ayah / day | 5 | 10 | Unlimited | Boundaries 4/5/6 and 9/10/11 |
| Saved sessions | 5 | 10 | Unlimited | Boundaries 4/5/6 and 9/10/11 |
| Basic results, own history, date/surah filters | Yes | Yes | Yes | API + Insights Saved checks UI |
| Advanced analytics and analytics exports | No | Yes | Yes | Leak tests on Free payloads |
| Offline reciter-audio downloads | No | No | Yes | Fixture |
| Advertised Plus trial | None | None | 7 days shown | Live trial billing remains BLOCKED |
| Privacy export | — | — | — | NOT IMPLEMENTED |
| Chart image export | — | — | — | NOT IMPLEMENTED |

Missing advertised features stay `NOT IMPLEMENTED`. They are not treated as PASS and are not a mandate to invent new learning tools.

## CI

`.github/workflows/billing-qa.yml` runs the mocked sandbox suite with isolated fake keys, non-overlapping concurrency, and a failing exit code when any case is `FAIL`. Mocked CI is expected to finish `INCOMPLETE` while sandbox Stripe E2E, Test Clocks, and webhook delivery stay blocked or unexercised. CI may upload evidence. It must not merge, deploy, or write live Stripe objects.

## Monitoring

`docs/billing-qa-monitoring.example.json` is opt-in and disabled. Do not activate recurring production tasks or alerts from Phase 9.

## Evidence rules

- Per-case `PASS` / `FAIL` / `BLOCKED` / `NOT EXERCISED` / `NOT IMPLEMENTED`
- Mocked, sandbox, and live evidence stay separate
- Future renewal evidence stays pending
- Required blocked or unexercised cases prohibit a blanket “all passed”
- Secrets, card data, and identifiable screenshots are not logged
