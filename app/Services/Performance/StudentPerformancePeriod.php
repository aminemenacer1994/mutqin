<?php

namespace App\Services\Performance;

use App\Services\Parent\ParentLearningReportPeriods;
use App\Support\CalendarDaySpan;
use Illuminate\Support\Carbon;

/**
 * Inclusive performance windows. Weeks start Monday (UTC for closed parent windows).
 */
final class StudentPerformancePeriod
{
    public function __construct(
        public readonly string $type,
        public readonly Carbon $from,
        public readonly Carbon $to,
    ) {}

    /**
     * @param  array{period_type?: string, from?: ?string, to?: ?string, cadence?: ?string}  $input
     */
    public static function fromInput(array $input, ?Carbon $now = null): self
    {
        $now ??= now();
        $type = strtolower(trim((string) ($input['period_type'] ?? $input['cadence'] ?? 'week')));
        if (! in_array($type, ['day', 'week', 'month', 'term', 'custom'], true)) {
            $type = 'week';
        }

        if ($type === 'custom' || $type === 'term') {
            $from = Carbon::parse((string) ($input['from'] ?? $now->toDateString()))->startOfDay();
            $to = Carbon::parse((string) ($input['to'] ?? $now->toDateString()))->endOfDay();

            return new self($type, $from, $to);
        }

        if ($type === 'day') {
            $day = $now->copy()->startOfDay();

            return new self($type, $day, $day->copy()->endOfDay());
        }

        $periods = app(ParentLearningReportPeriods::class);
        if ($type === 'month') {
            [$from, $to] = $periods->containing('month', $now);
        } else {
            [$from, $to] = $periods->containing('week', $now);
        }

        return new self($type, $from, $to);
    }

    public static function inclusive(Carbon $from, Carbon $to, string $type = 'custom'): self
    {
        return new self(
            $type,
            $from->copy()->startOfDay(),
            $to->copy()->endOfDay(),
        );
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function previousWindow(): array
    {
        $periods = app(ParentLearningReportPeriods::class);
        if ($this->type === 'month') {
            return $periods->previous('month', $this->from);
        }
        if ($this->type === 'week') {
            return $periods->previous('week', $this->from);
        }

        $days = CalendarDaySpan::inclusive($this->from, $this->to);
        $previousEnd = $this->from->copy()->subDay()->endOfDay();
        $previousStart = $previousEnd->copy()->subDays($days - 1)->startOfDay();

        return [$previousStart, $previousEnd];
    }
}
