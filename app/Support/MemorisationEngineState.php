<?php

namespace App\Support;

/**
 * Read counts from the memorisation engine JSON blob (sync-state / client).
 */
final class MemorisationEngineState
{
    /**
     * @param  array<string, mixed>|null  $state
     */
    public static function countSavedSessions(?array $state): int
    {
        if ($state === null) {
            return 0;
        }

        $saved = $state['savedSessions'] ?? null;
        if (! is_array($saved) && is_array($state['workspaceState'] ?? null)) {
            $saved = $state['workspaceState']['savedSessions'] ?? null;
        }

        if (! is_array($saved)) {
            return 0;
        }

        return count(array_filter($saved, static fn ($row) => self::isPersonalSavedSession($row)));
    }

    /**
     * Teacher assignments are not part of the personal saved-session allowance.
     *
     * @param  mixed  $row
     */
    public static function isPersonalSavedSession(mixed $row): bool
    {
        if (! is_array($row) || empty($row['id'])) {
            return false;
        }

        $markers = [
            $row['assignmentRecipientId'] ?? null,
            $row['teacherAssignmentRecipientId'] ?? null,
            $row['teacher_assignment_id'] ?? null,
            $row['teacher_assignment_recipient_id'] ?? null,
            is_array($row['config'] ?? null) ? ($row['config']['assignmentRecipientId'] ?? null) : null,
        ];
        foreach ($markers as $marker) {
            if (is_numeric($marker) && (int) $marker > 0) {
                return false;
            }
            if (is_string($marker) && trim($marker) !== '' && trim($marker) !== '0') {
                return false;
            }
        }

        $origin = strtolower(trim((string) ($row['origin'] ?? $row['source'] ?? '')));

        return ! in_array($origin, ['teacher_assignment', 'assignment'], true);
    }
}