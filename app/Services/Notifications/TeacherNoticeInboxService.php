<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Notifications\LearningTaskNotification;
use App\Support\ChronologicalOrder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;

/**
 * Teacher in-app notices (submissions, guardian messages, feedback acknowledgements).
 */
final class TeacherNoticeInboxService
{
    private const TEACHER_TYPES = [
        'student_submission',
        'parent_message',
        'parent_message_report',
        'parent_feedback_seen',
    ];

    /**
     * @return array{notifications: list<array<string, mixed>>, unread_count: int, next_cursor: ?string}
     */
    public function list(User $teacher, int $limit = 50, ?string $cursor = null): array
    {
        $limit = max(1, min(100, $limit));

        $query = $teacher->notifications()
            ->where('type', LearningTaskNotification::class)
            ->whereIn('data->type', self::TEACHER_TYPES)
            ->limit($limit + 1);
        ChronologicalOrder::apply($query, 'created_at', 'id');

        if ($cursor !== null && $cursor !== '') {
            $anchor = $teacher->notifications()->whereKey($cursor)->first();
            if ($anchor instanceof DatabaseNotification) {
                ChronologicalOrder::after($query, $anchor->created_at, (string) $anchor->id);
            }
        }

        $rows = $query->get();
        $hasMore = $rows->count() > $limit;
        if ($hasMore) {
            $rows = $rows->take($limit);
        }

        $notifications = [];
        foreach ($rows as $row) {
            if (! $row instanceof DatabaseNotification) {
                continue;
            }
            $presented = $this->presentRow($row);
            if ($presented === null) {
                continue;
            }
            $notifications[] = $presented;
        }

        return [
            'notifications' => $notifications,
            'unread_count' => $this->unreadCount($teacher),
            'next_cursor' => $hasMore && $rows->isNotEmpty() ? (string) $rows->last()->id : null,
        ];
    }

    public function markRead(User $teacher, string $notificationId): bool
    {
        $row = $teacher->notifications()->whereKey($notificationId)->first();
        if (! $row instanceof DatabaseNotification || ! $this->isTeacherNotice($row)) {
            return false;
        }

        if ($row->read_at === null) {
            $row->markAsRead();
        }

        return true;
    }

    public function markAllRead(User $teacher): int
    {
        $marked = 0;
        $teacher->unreadNotifications()
            ->where('type', LearningTaskNotification::class)
            ->get()
            ->each(function (DatabaseNotification $row) use (&$marked) {
                if (! $this->isTeacherNotice($row)) {
                    return;
                }
                $row->markAsRead();
                $marked++;
            });

        return $marked;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function presentRow(DatabaseNotification $row): ?array
    {
        if (! $this->isTeacherNotice($row)) {
            return null;
        }

        $data = is_array($row->data) ? $row->data : [];
        $rawHref = (string) ($data['href'] ?? '');

        return [
            'id' => (string) $row->id,
            'type' => (string) ($data['type'] ?? ''),
            'title' => (string) ($data['title'] ?? ''),
            'body' => (string) ($data['body'] ?? ''),
            'href' => $this->safeHref($rawHref),
            'href_valid' => $rawHref !== '' && $this->safeHref($rawHref) === $rawHref,
            'unread' => $row->read_at === null,
            'read_at' => $row->read_at instanceof Carbon ? $row->read_at->toIso8601String() : null,
            'created_at' => $row->created_at?->toIso8601String(),
            'teacher_assignment_recipient_id' => isset($data['teacher_assignment_recipient_id'])
                ? (int) $data['teacher_assignment_recipient_id']
                : null,
            'teacher_note_id' => isset($data['teacher_note_id']) ? (int) $data['teacher_note_id'] : null,
            'child_user_id' => isset($data['child_user_id']) ? (int) $data['child_user_id'] : null,
            'parent_user_id' => isset($data['parent_user_id']) ? (int) $data['parent_user_id'] : null,
            'source_key' => (string) ($data['source_key'] ?? ''),
        ];
    }

    private function isTeacherNotice(DatabaseNotification $row): bool
    {
        $data = is_array($row->data) ? $row->data : [];
        $type = (string) ($data['type'] ?? '');

        return in_array($type, self::TEACHER_TYPES, true);
    }

    private function safeHref(string $href): string
    {
        if ($href === '') {
            return '/teacher';
        }

        if (str_starts_with($href, '/teacher')) {
            return $href;
        }

        return '/teacher';
    }

    private function unreadCount(User $teacher): int
    {
        $count = 0;
        $teacher->unreadNotifications()
            ->where('type', LearningTaskNotification::class)
            ->get()
            ->each(function (DatabaseNotification $row) use (&$count) {
                if ($this->isTeacherNotice($row)) {
                    $count++;
                }
            });

        return $count;
    }
}
