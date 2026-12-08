<?php

namespace App\Http\Controllers\Api\Learning;

use App\Http\Controllers\Controller;
use App\Services\Achievements\AchievementReportBuilder;
use App\Services\Achievements\AchievementService;
use App\Support\Achievements\AchievementId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AchievementController extends Controller
{
    public function __construct(
        private readonly AchievementService $achievements,
        private readonly AchievementReportBuilder $reports,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $payload = $this->achievements->fullPayload($request->user());

        return response()->json($payload);
    }

    public function acknowledge(Request $request): JsonResponse
    {
        $data = $request->validate([
            'achievement_ids' => ['required', 'array', 'min:1', 'max:20'],
            'achievement_ids.*' => ['required', 'string', 'max:64'],
        ]);

        $items = $this->achievements->acknowledge(
            $request->user(),
            $data['achievement_ids']
        );

        return response()->json(['items' => $items]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'timezone' => ['sometimes', 'nullable', 'string', 'max:64'],
            'weekly_practice_days_goal' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:7'],
            'revision_reminders' => ['sometimes', 'array'],
            'revision_reminders.in_app' => ['sometimes', 'boolean'],
            'revision_reminders.email' => ['sometimes', 'boolean'],
            'revision_reminders.snooze_hours' => ['sometimes', 'integer', 'min:1', 'max:72'],
            'revision_reminders.max_emails_per_day' => ['sometimes', 'integer', 'min:1', 'max:5'],
        ]);

        $settings = $this->achievements->updateSettings($request->user(), $data);

        return response()->json(['settings' => $settings]);
    }

    public function report(Request $request): Response
    {
        return $this->downloadResponse(
            $this->reports->consolidated($request->user()),
            'mutqin-practice-milestones.txt',
        );
    }

    public function download(Request $request, string $achievement): Response
    {
        abort_unless(AchievementId::isKnown($achievement), 404);

        $body = $this->reports->one($request->user(), $achievement);
        abort_if($body === null, 404);

        return $this->downloadResponse($body, 'mutqin-milestone-'.$achievement.'.txt');
    }

    private function downloadResponse(string $body, string $filename): Response
    {
        return response($body, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
