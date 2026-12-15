#!/usr/bin/env bash
# Disposable local QA: teacher beta (8125), platform demo (8001), preview (8003).
set -uo pipefail
FAILURES=0
run_step() {
  echo "--- $1 ---"
  if ! "${@:2}"; then
    echo "WARN: failed — $1"
    FAILURES=$((FAILURES + 1))
  fi
}
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
LOG="${ROOT}/docs/mutqin-2.0/evidence/qa-run-$(date +%Y%m%d-%H%M%S).log"
mkdir -p "$(dirname "$LOG")" "${ROOT}/docs/mutqin-2.0/reference/screenshots/preview-responsive"
exec > >(tee -a "$LOG") 2>&1

echo "=== Mutqin responsive QA run $(date -Iseconds) ==="

PIDS=()
cleanup() {
  for pid in "${PIDS[@]:-}"; do
    kill "$pid" 2>/dev/null || true
  done
}
trap cleanup EXIT

run_static() {
  echo "--- Static JS tests ---"
  node --test tests/js/platform-mobile-shell.test.mjs
  node --test tests/js/landing-preview-responsive.test.mjs
  node --test tests/js/mobile-viewport-width-contract.test.mjs
  node --test tests/js/landing-preview-homepage.test.mjs
}

base_env() {
  export APP_ENV=local
  export APP_DEBUG=true
  export DB_CONNECTION=sqlite
  export SESSION_DRIVER=database
  export CACHE_STORE=array
  export MAIL_MAILER=array
  export QUEUE_CONNECTION=sync
}

bootstrap_teacher_mobile() {
  set -e
  local DB=/tmp/mutqin-mobile-qa.sqlite
  rm -f "$DB"
  base_env
  export DB_DATABASE="$DB"
  export APP_URL=http://127.0.0.1:8125
  export MUTQIN_TEACHER_FEATURES_ENABLED=true
  export MUTQIN_TEACHER_BETA_ENABLED=true
  export MUTQIN_TEACHER_BETA_HOST=127.0.0.1
  export MUTQIN_TEACHER_BETA_REAL_STUDENT_IMPORTS=true
  export MUTQIN_PARENT_FEATURES_ENABLED=false

  php artisan migrate:fresh --force
  php artisan tinker --execute="
    foreach (['qa.mobile@school.test', 'qa.tablet@school.test', 'qa.desktop@school.test'] as \$email) {
      \\App\\Models\\TeacherBetaInvitation::query()->firstOrCreate(
        ['email' => \$email],
        ['name' => 'QA Teacher']
      );
    }
    echo 'invitations=' . \\App\\Models\\TeacherBetaInvitation::count();
  "

  local SERVE_PID
  php artisan serve --host=127.0.0.1 --port=8125 &
  SERVE_PID=$!
  PIDS+=("$SERVE_PID")
  sleep 2
  run_step "Beta onboarding browser" env MUTQIN_BETA_QA_BASE=http://127.0.0.1:8125 node tests/js/beta-teacher-onboarding-browser.cjs
  run_step "Teacher mobile overhaul" env MUTQIN_MOBILE_QA_BASE=http://127.0.0.1:8125 node tests/js/teacher-mobile-overhaul.cjs
  run_step "Homework reopen fixture" php artisan tinker --execute="
    \$meta = json_decode(@file_get_contents('/tmp/mutqin-mobile-qa-meta.json') ?: '{}', true);
    \$studentId = (int) (\$meta['primaryStudentId'] ?? 0);
    if (!\$studentId) { echo 'skip:no-student'; return; }
    \$recipient = \\App\\Models\\TeacherAssignmentRecipient::query()
      ->where('student_id', \$studentId)
      ->whereHas('assignment', fn (\$q) => \$q->where('surah_number', 114))
      ->latest('id')
      ->first();
    if (!\$recipient) { echo 'skip:no-recipient'; return; }
  if (\$recipient->review_state === 'approved') { echo 'ready:recipient=' . \$recipient->id; return; }
    \\App\\Models\\AiReciteAttempt::query()->firstOrCreate(
      ['teacher_assignment_recipient_id' => \$recipient->id, 'attempt_number' => 1],
      ['user_id' => \$studentId, 'accuracy_percent' => 92, 'band' => 'strong', 'ayah_range' => ['surah' => 114, 'from' => 1, 'to' => 6]]
    );
    \$student = \\App\\Models\\User::findOrFail(\$studentId);
    auth()->login(\$student);
    app()->handle(\\Illuminate\\Http\\Request::create('/api/me/assignments/' . \$recipient->id . '/complete', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']));
    auth()->logout();
    \$teacher = \\App\\Models\\User::where('email', 'qa.desktop@school.test')->first();
    auth()->login(\$teacher);
    app()->handle(\\Illuminate\\Http\\Request::create('/api/teacher/assignment-recipients/' . \$recipient->id . '/approve', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']));
    auth()->logout();
    echo 'ready:recipient=' . \$recipient->fresh()->id;
  "
  run_step "Teacher mobile states" env MUTQIN_MOBILE_QA_BASE=http://127.0.0.1:8125 node tests/js/teacher-mobile-states.cjs
  run_step "Teacher homework reopen" env MUTQIN_MOBILE_QA_BASE=http://127.0.0.1:8125 node tests/js/teacher-homework-reopen.cjs
  kill "$SERVE_PID" 2>/dev/null || true
}

bootstrap_platform_demo() {
  set -e
  local DB=/tmp/mutqin-platform-demo-qa.sqlite
  rm -f "$DB"
  base_env
  export DB_DATABASE="$DB"
  export APP_URL=http://127.0.0.1:8001
  export MUTQIN_TEACHER_FEATURES_ENABLED=true
  export MUTQIN_PARENT_FEATURES_ENABLED=true
  export MUTQIN_PLATFORM_DEMO_PASSWORD="${MUTQIN_PLATFORM_DEMO_PASSWORD:-PlatformDemo1!}"
  export MUTQIN_LANDING_PREVIEW_ENABLED=false

  php artisan migrate:fresh --force
  php artisan mutqin:seed-platform-demo --no-interaction

  local SERVE_PID
  php artisan serve --host=127.0.0.1 --port=8001 &
  SERVE_PID=$!
  PIDS+=("$SERVE_PID")
  sleep 2
  local DEMO_PASS="${MUTQIN_PLATFORM_DEMO_PASSWORD:-PlatformDemo1!}"
  run_step "Mobile horizontal overflow (quick)" env MUTQIN_BASE_URL=http://127.0.0.1:8001 MUTQIN_TEST_QUICK=1 node tests/js/mobile-horizontal-overflow.test.mjs
  run_step "Parent platform audit" env \
    MUTQIN_QA_BASE=http://127.0.0.1:8001 \
    MUTQIN_QA_PASSWORD="$DEMO_PASS" \
    MUTQIN_QA_TEACHER_PASSWORD="$DEMO_PASS" \
    MUTQIN_QA_PARENT_EMAIL=platform.demo.parent.01@mutqin.test \
    MUTQIN_QA_TEACHER_EMAIL=platform.demo.teacher.01@mutqin.test \
    node tests/js/phase4-parent-platform-audit.cjs
  if [[ -f tests/js/student-overhaul-browser.cjs ]]; then
    run_step "Student overhaul browser" env \
      MUTQIN_QA_BASE=http://127.0.0.1:8001 \
      MUTQIN_PLATFORM_DEMO_PASSWORD="$DEMO_PASS" \
      node tests/js/student-overhaul-browser.cjs
  fi
  kill "$SERVE_PID" 2>/dev/null || true
}

bootstrap_preview_capture() {
  set -e
  local DB=/tmp/mutqin-preview-qa.sqlite
  local EMAIL=preview-qa@mutqin.test
  local PASS='Preview-Qa-pass-1'
  rm -f "$DB"
  base_env
  export DB_DATABASE="$DB"
  export APP_URL=http://127.0.0.1:8003
  export MUTQIN_LANDING_PREVIEW_ENABLED=true
  export MUTQIN_LANDING_PREVIEW_EMAILS="$EMAIL"
  export MUTQIN_TEACHER_FEATURES_ENABLED=true

  php artisan migrate:fresh --force
  php artisan tinker --execute="
    \$u = \\App\\Models\\User::factory()->create([
      'email' => '$EMAIL',
      'password' => '$PASS',
      'email_verified_at' => now(),
    ]);
    echo 'preview user id='.\$u->id;
  "

  local SERVE_PID
  php artisan serve --host=127.0.0.1 --port=8003 &
  SERVE_PID=$!
  PIDS+=("$SERVE_PID")
  sleep 2
  run_step "Landing preview responsive audit" env \
    MUTQIN_BASE_URL=http://127.0.0.1:8003 \
    MUTQIN_PREVIEW_EMAIL="$EMAIL" \
    MUTQIN_PREVIEW_PASSWORD="$PASS" \
    node tests/js/landing-preview-responsive-audit.cjs
  kill "$SERVE_PID" 2>/dev/null || true
}

run_static
if [[ "${SKIP_TEACHER_QA:-}" != "1" ]]; then
  bootstrap_teacher_mobile
else
  echo "SKIP_TEACHER_QA=1 — skipping teacher mobile bootstrap"
fi
bootstrap_platform_demo
bootstrap_preview_capture
if [[ "$FAILURES" -gt 0 ]]; then
  echo "=== QA run finished with $FAILURES failure(s). Log: $LOG ==="
  exit 1
fi
echo "=== QA run complete. Log: $LOG ==="