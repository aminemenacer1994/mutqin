<?php

namespace App\Services\Teacher;

/**
 * Explainable learning status for class performance dashboards.
 * Status reflects individual targets and evidence, not class rank.
 */
class ClassLearningPerformanceService
{
    public const STATUS_ON_TRACK = 'on_track';
    public const STATUS_IMPROVING = 'improving';
    public const STATUS_REQUIRES_SUPPORT = 'requires_support';
    public const STATUS_BEHIND_PLAN = 'behind_plan';
    public const STATUS_INSUFFICIENT_EVIDENCE = 'insufficient_evidence';

    /**
     * @param  array<string, mixed>  $metric
     * @param  array<string, mixed>  $recommendation
     * @param  array<string, mixed>|null  $planRow
     * @return array{key: string, reason: string, advisory: bool, evidence: array<string, mixed>}
     */
    public function learningStatus(array $metric, array $recommendation, ?array $planRow = null): array
    {
        $type = (string) ($recommendation['type'] ?? 'insufficient_data');
        $advisory = (bool) ($recommendation['advisory'] ?? true);
        $reason = (string) ($recommendation['reason'] ?? '');
        $evidence = is_array($recommendation['evidence'] ?? null) ? $recommendation['evidence'] : [];

        if ($planRow !== null && $this->isBehindPlan($planRow)) {
            return [
                'key' => self::STATUS_BEHIND_PLAN,
                'reason' => $this->behindPlanReason($planRow),
                'advisory' => $advisory,
                'evidence' => array_merge($evidence, [
                    'plan_id' => (int) ($planRow['id'] ?? 0),
                    'plan_percent' => (int) ($planRow['percent'] ?? 0),
                    'plan_overdue' => (int) ($planRow['overdue'] ?? 0),
                ]),
            ];
        }

        if ($type === 'insufficient_data') {
            return [
                'key' => self::STATUS_INSUFFICIENT_EVIDENCE,
                'reason' => $reason !== '' ? $reason : 'Not enough valid assessment evidence yet.',
                'advisory' => $advisory,
                'evidence' => $evidence,
            ];
        }

        if ($type === 'ready_next') {
            return [
                'key' => self::STATUS_ON_TRACK,
                'reason' => $reason,
                'advisory' => $advisory,
                'evidence' => $evidence,
            ];
        }

        if ($type === 'focus' && ($metric['active_7'] ?? false) && ($metric['wording_trend'] ?? null) === 'up') {
            return [
                'key' => self::STATUS_IMPROVING,
                'reason' => $reason !== '' ? $reason : 'Recent wording checks are trending upward.',
                'advisory' => $advisory,
                'evidence' => array_merge($evidence, ['wording_trend' => 'up']),
            ];
        }

        if ($type === 'focus' && ($metric['active_7'] ?? false)) {
            return [
                'key' => self::STATUS_IMPROVING,
                'reason' => $reason,
                'advisory' => $advisory,
                'evidence' => $evidence,
            ];
        }

        if ($type === 'needs_help' || ($metric['needs_attention'] ?? false)) {
            return [
                'key' => self::STATUS_REQUIRES_SUPPORT,
                'reason' => $reason,
                'advisory' => $advisory,
                'evidence' => $evidence,
            ];
        }

        if ($type === 'focus') {
            return [
                'key' => self::STATUS_IMPROVING,
                'reason' => $reason,
                'advisory' => $advisory,
                'evidence' => $evidence,
            ];
        }

        return [
            'key' => self::STATUS_INSUFFICIENT_EVIDENCE,
            'reason' => $reason,
            'advisory' => $advisory,
            'evidence' => $evidence,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $metrics
     * @param  array<int, array<string, mixed>>  $planByStudent
     * @return array<string, int>
     */
    public function summarize(array $metrics, array $planByStudent = []): array
    {
        $counts = [
            'total' => count($metrics),
            self::STATUS_ON_TRACK => 0,
            self::STATUS_IMPROVING => 0,
            self::STATUS_REQUIRES_SUPPORT => 0,
            self::STATUS_BEHIND_PLAN => 0,
            self::STATUS_INSUFFICIENT_EVIDENCE => 0,
        ];

        foreach ($metrics as $id => $row) {
            $plan = $planByStudent[(int) $id] ?? null;
            $status = $this->learningStatus(
                $row,
                is_array($row['recommendation'] ?? null) ? $row['recommendation'] : [],
                $plan,
            );
            $key = $status['key'];
            if (isset($counts[$key])) {
                $counts[$key]++;
            }
        }

        return $counts;
    }

    /**
     * @param  array<string, mixed>|null  $monitoring
     * @return array<string, array{assigned: int, completed: int, outstanding: int, overdue: int}>
     */
    public function tracksFromMonitoring(?array $monitoring): array
    {
        $categories = is_array($monitoring['categories'] ?? null) ? $monitoring['categories'] : [];
        $tracks = ['sabaq', 'sabqi', 'manzil', 'hifz', 'nazra', 'tajweed'];
        $out = [];
        foreach ($tracks as $track) {
            $row = is_array($categories[$track] ?? null) ? $categories[$track] : [];
            $out[$track] = [
                'assigned' => (int) ($row['assigned'] ?? 0),
                'completed' => (int) ($row['completed'] ?? 0),
                'outstanding' => (int) ($row['outstanding'] ?? 0),
                'overdue' => (int) ($row['overdue'] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>|null  $monitoring
     */
    public function revisionConsistency(?array $monitoring): ?float
    {
        if ($monitoring === null) {
            return null;
        }
        $rate = $monitoring['revision_consistency'] ?? null;

        return $rate === null ? null : round((float) $rate, 1);
    }

    /**
     * @param  array<string, mixed>  $planRow
     */
    private function isBehindPlan(array $planRow): bool
    {
        $overdue = (int) ($planRow['overdue'] ?? 0);

        // A low completion percentage is not negative evidence on its own:
        // workload, start date, recent activity and teacher expectations can
        // all make a plan intentionally incomplete. Only an overdue item is
        // currently an explicit, time-based signal that the plan is behind.
        return $overdue > 0;
    }

    /**
     * @param  array<string, mixed>  $planRow
     */
    private function behindPlanReason(array $planRow): string
    {
        $overdue = (int) ($planRow['overdue'] ?? 0);
        if ($overdue > 0) {
            return sprintf(
                '%d learning plan item%s overdue against the individual plan.',
                $overdue,
                $overdue === 1 ? ' is' : 's are',
            );
        }

        return 'Individual learning plan needs a teacher review.';
    }
}
