#!/usr/bin/env bash
# Pre-release gates: isolated migration rehearsal + deploy/beta/teacher smoke PHPUnit slice.
# Does not deploy, touch production, or run destructive DB commands.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

REHEARSAL_DB="${MUTQIN_RELEASE_REHEARSAL_DB:-${TMPDIR:-/tmp}/mutqin-release-rehearsal-$$.sqlite}"
cleanup() {
  rm -f "$REHEARSAL_DB"
}
trap cleanup EXIT

touch "$REHEARSAL_DB"
echo "==> Migration rehearsal (empty SQLite → full migrate)"
DB_CONNECTION=sqlite DB_DATABASE="$REHEARSAL_DB" php artisan migrate --force --no-interaction

TABLE_COUNT="$(sqlite3 "$REHEARSAL_DB" "SELECT COUNT(*) FROM sqlite_master WHERE type='table';")"
MIGRATION_COUNT="$(sqlite3 "$REHEARSAL_DB" "SELECT COUNT(*) FROM migrations;")"
echo "    tables=${TABLE_COUNT} migrations=${MIGRATION_COUNT}"

echo "==> Deploy preflight (informational; uses current .env)"
php artisan mutqin:deploy-preflight --json

echo "==> PHPUnit release gates"
php -d memory_limit=512M artisan test --colors=never \
  tests/Feature/DatabaseDeploySafetyTest.php \
  tests/Feature/BackupStrategyTest.php \
  tests/Feature/VerifyTeacherBetaDeployCommandTest.php \
  tests/Feature/BetaReleaseRegressionTest.php \
  tests/Feature/TeacherBetaAccessTest.php \
  tests/Feature/TeacherDashboardTest.php \
  tests/Feature/TeacherStudentCreationAndProgressTest.php \
  tests/Feature/TeacherRecitationPlaybackTest.php \
  tests/Feature/TeacherHomeworkProgressAssessmentTest.php \
  tests/Feature/StudentImportTest.php \
  tests/Feature/LearningPlansTest.php \
  tests/Feature/TeacherOnboardingTest.php \
  tests/Feature/LearningPlanImportTest.php \
  tests/Feature/BetaTeacherOnboardingTest.php \
  tests/Feature/HomeworkVoiceAudioAccessTest.php \
  tests/Feature/ManualSubmissionIntegrityTest.php

echo "==> Release readiness gates passed"