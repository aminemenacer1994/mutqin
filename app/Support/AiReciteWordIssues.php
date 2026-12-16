<?php

namespace App\Support;

use App\Models\AiReciteAttempt;

final class AiReciteWordIssues
{
    /**
     * @return array{wrong: int|null, skipped: int|null, extra: int|null, repeated: int|null}
     */
    public static function fromAttempt(AiReciteAttempt $attempt): array
    {
        $statuses = is_array($attempt->word_statuses) ? $attempt->word_statuses : null;
        $counts = is_array($attempt->color_counts) ? $attempt->color_counts : null;
        if ($statuses === null && $counts === null) {
            return ['wrong' => null, 'skipped' => null, 'extra' => null, 'repeated' => null];
        }

        $wrong = 0;
        $skipped = 0;
        $extra = 0;
        $repeated = 0;
        foreach ($statuses ?? [] as $status) {
            if (! is_array($status)) {
                continue;
            }
            $tone = strtolower((string) ($status['status'] ?? $status['result'] ?? $status['tone'] ?? ''));
            if (in_array($tone, ['wrong', 'error', 'incorrect', 'red'], true)) {
                $wrong++;
            } elseif (in_array($tone, ['missed', 'missing', 'omitted', 'skipped', 'black'], true)) {
                $skipped++;
            } elseif (in_array($tone, ['extra', 'grey', 'gray'], true)) {
                $extra++;
            } elseif (in_array($tone, ['repeated', 'repeat', 'duplicate'], true)) {
                $repeated++;
            }
        }

        if ($statuses === null || ($wrong === 0 && $skipped === 0 && $extra === 0 && $repeated === 0)) {
            $wrong = (int) ($counts['red'] ?? 0);
            $skipped = (int) ($counts['black'] ?? 0);
            $extra = (int) ($counts['gray'] ?? $counts['grey'] ?? 0);
        }

        return compact('wrong', 'skipped', 'extra', 'repeated');
    }
}