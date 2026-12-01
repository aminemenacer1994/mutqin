<?php

namespace App\Services\Widgets;

use App\Models\User;
use App\Services\Parent\ParentFamilyDashboardService;
use App\Support\ParentFeatures;
use Illuminate\Support\Carbon;

/**
 * Privacy-safe parent home-screen widgets (no child names, excerpts, or recordings).
 */
class ParentWidgetSnapshotService
{
    public function __construct(
        private readonly ParentFamilyDashboardService $family,
        private readonly WidgetDeepLinkBuilder $links,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function childrenOverview(User $parent, ?int $studentId, Carbon $generatedAt): ?array
    {
        if (! ParentFeatures::enabled() || ! $parent->isParent()) {
            return null;
        }

        $raw = $this->family->widgetChildrenOverview($parent, $studentId);
        $linked = (int) ($raw['linked_children'] ?? 0);
        $isEmpty = $linked === 0;

        $childIndex = $raw['focus_child_index'] ?? null;
        $overviewLink = $this->links->parentDashboard(array_filter([
            'view' => 'overview',
            'child' => $childIndex !== null && $studentId !== null ? $studentId : null,
        ]));

        return [
            ...$raw,
            'is_empty' => $isEmpty,
            'empty_state' => $isEmpty ? 'no_children' : null,
            'last_updated_at' => $generatedAt->toIso8601String(),
            'deep_link' => $overviewLink,
            'links' => [
                'overview' => $overviewLink,
                'learning' => $this->links->parentDashboard(array_filter([
                    'view' => 'learning',
                    'child' => $studentId,
                ])),
                'progress' => $this->links->parentDashboard(array_filter([
                    'view' => 'progress',
                    'child' => $studentId,
                ])),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function todaysHomework(User $parent, ?int $studentId, Carbon $generatedAt): ?array
    {
        if (! ParentFeatures::enabled() || ! $parent->isParent()) {
            return null;
        }

        $raw = $this->family->widgetTodaysHomework($parent, $studentId);
        $dueToday = (int) ($raw['due_today_count'] ?? 0);
        $overdue = (int) ($raw['overdue_count'] ?? 0);
        $isEmpty = $dueToday === 0 && $overdue === 0 && ((int) ($raw['linked_children'] ?? 0) === 0 || (($raw['assignments_shared'] ?? false) === false));

        $items = [];
        foreach ($raw['items'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $recipientId = (int) ($row['recipient_id'] ?? 0);
            $childId = isset($row['child_id']) ? (int) $row['child_id'] : null;
            $items[] = [
                ...$row,
                'deep_link' => $this->links->parentDashboard(array_filter([
                    'view' => 'learning',
                    'child' => $childId ?: null,
                ])),
            ];
        }

        return [
            ...$raw,
            'items' => $items,
            'is_empty' => $isEmpty,
            'empty_state' => match (true) {
                (int) ($raw['linked_children'] ?? 0) === 0 => 'no_children',
                ($raw['assignments_shared'] ?? false) === false => 'not_shared',
                $dueToday === 0 && $overdue === 0 => 'all_clear',
                default => null,
            },
            'last_updated_at' => $generatedAt->toIso8601String(),
            'deep_link' => $this->links->parentDashboard(array_filter([
                'view' => 'learning',
                'child' => $studentId,
            ])),
            'links' => [
                'learning' => $this->links->parentDashboard(array_filter([
                    'view' => 'learning',
                    'child' => $studentId,
                ])),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function teacherUpdates(User $parent, ?int $studentId, Carbon $generatedAt): ?array
    {
        if (! ParentFeatures::enabled() || ! $parent->isParent()) {
            return null;
        }

        $raw = $this->family->widgetTeacherUpdates($parent, $studentId);
        $unread = (int) ($raw['unread_total'] ?? 0);
        $isEmpty = $unread === 0
            && (int) ($raw['attendance_alert_count'] ?? 0) === 0
            && (($raw['messages_shared'] ?? false) === false && ($raw['assignments_shared'] ?? false) === false);

        return [
            ...$raw,
            'is_empty' => $isEmpty,
            'empty_state' => match (true) {
                (int) ($raw['linked_children'] ?? 0) === 0 => 'no_children',
                $unread === 0 && (int) ($raw['attendance_alert_count'] ?? 0) === 0 => 'all_clear',
                default => null,
            },
            'last_updated_at' => $generatedAt->toIso8601String(),
            'deep_link' => $this->links->parentDashboard(array_filter([
                'view' => 'messages',
                'child' => $studentId,
            ])),
            'links' => [
                'messages' => $this->links->parentDashboard(array_filter([
                    'view' => 'messages',
                    'child' => $studentId,
                ])),
                'overview' => $this->links->parentDashboard(['view' => 'overview']),
            ],
        ];
    }
}