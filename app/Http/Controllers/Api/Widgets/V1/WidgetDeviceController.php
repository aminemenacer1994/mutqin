<?php

namespace App\Http\Controllers\Api\Widgets\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Widgets\RegisterWidgetDeviceRequest;
use App\Services\Widgets\WidgetDeviceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WidgetDeviceController extends Controller
{
    public function index(Request $request, WidgetDeviceService $devices): JsonResponse
    {
        return response()->json([
            'devices' => $devices->listActive($request->user()),
        ]);
    }

    public function store(RegisterWidgetDeviceRequest $request, WidgetDeviceService $devices): JsonResponse
    {
        $data = $request->validated();

        $result = $devices->register(
            $request->user(),
            (string) $data['device_uuid'],
            (string) $data['platform'],
            isset($data['label']) ? (string) $data['label'] : null,
        );

        return response()->json([
            'device' => $result['device'],
            'plain_text_token' => $result['plain_text_token'],
            'token_type' => 'Bearer',
            'abilities' => [(string) config('widgets.abilities.read', 'widget:read')],
        ], 201);
    }

    public function destroy(Request $request, string $deviceUuid, WidgetDeviceService $devices): JsonResponse
    {
        $devices->revoke($request->user(), $deviceUuid);

        return response()->json(['revoked' => true]);
    }
}