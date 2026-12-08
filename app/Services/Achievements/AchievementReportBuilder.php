<?php

namespace App\Services\Achievements;

use App\Models\User;
use App\Support\Achievements\AchievementId;
use Illuminate\Support\Carbon;

/**
 * Plain practice records. These are not ijazahs or formal hifz certificates.
 */
final class AchievementReportBuilder
{
    public function __construct(private readonly AchievementService $achievements) {}

    public function consolidated(User $user): string
    {
        $payload = $this->achievements->fullPayload($user, true);
        $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];

        $lines = [
            __('achievements.report_title'),
            __('achievements.report_disclaimer'),
            '',
        ];

        $groups = [
            'unlocked' => __('achievements.earned_heading'),
            'in_progress' => __('achievements.in_progress_heading'),
            'available' => __('achievements.available_heading'),
        ];

        foreach ($groups as $state => $heading) {
            $rows = array_values(array_filter($items, function (array $item) use ($state) {
                return $this->bucket($item) === $state;
            }));
            $lines[] = $heading;
            if ($rows === []) {
                $lines[] = '- '.__('achievements.empty_group');
            }
            foreach ($rows as $item) {
                $lines[] = '- '.$this->line($item);
            }
            $lines[] = '';
        }

        return rtrim(implode("\n", $lines))."\n";
    }

    public function one(User $user, string $achievementId): ?string
    {
        if (! AchievementId::isKnown($achievementId)) {
            return null;
        }

        $payload = $this->achievements->fullPayload($user, true);
        $item = collect($payload['items'] ?? [])->firstWhere('id', $achievementId);
        if (! is_array($item) || ($item['state'] ?? '') !== 'unlocked' || empty($item['unlocked_at'])) {
            return null;
        }

        $lines = [
            __('achievements.report_title'),
            __('achievements.report_disclaimer'),
            '',
            $this->name($achievementId),
            $this->description($achievementId),
            $this->when($item),
        ];

        return rtrim(implode("\n", $lines))."\n";
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function bucket(array $item): string
    {
        $state = (string) ($item['state'] ?? '');
        if ($state === 'unlocked') {
            return 'unlocked';
        }
        if ($state === 'in_progress') {
            return 'in_progress';
        }

        return 'available';
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function line(array $item): string
    {
        $id = (string) ($item['id'] ?? '');
        $text = $this->name($id).' — '.$this->description($id);
        if (($item['state'] ?? '') === 'unlocked') {
            return $text.' — '.$this->when($item);
        }
        if (($item['state'] ?? '') === 'plan_locked') {
            return $text.' — '.__('achievements.plan_note');
        }
        $current = (int) ($item['current'] ?? 0);
        $target = (int) ($item['target'] ?? 0);
        if ($target > 0) {
            return $text.' — '.__('achievements.progress', ['current' => $current, 'target' => $target]);
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function when(array $item): string
    {
        $raw = $item['unlocked_at'] ?? null;
        if (! is_string($raw) || $raw === '') {
            return __('achievements.earned_heading');
        }

        try {
            $date = Carbon::parse($raw)->timezone(config('app.timezone'))->format('j M Y');
        } catch (\Throwable) {
            $date = $raw;
        }

        return __('achievements.unlocked_on', ['date' => $date]);
    }

    private function name(string $id): string
    {
        $key = 'achievements.items.'.$id.'.name';
        $value = __($key);

        return $value === $key ? $id : $value;
    }

    private function description(string $id): string
    {
        $key = 'achievements.items.'.$id.'.description';
        $value = __($key);

        return $value === $key ? '' : $value;
    }
}
