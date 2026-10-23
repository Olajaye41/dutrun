<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WebPushNotification;
use App\Models\WebPushSubscription;
use App\Services\WebPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WebPushController extends Controller
{
    public function __construct(
        private readonly WebPushService $webPushService
    ) {}

    public function vapidPublicKey(): JsonResponse
    {
        return response()->json([
            'data' => [
                'public_key' => $this->webPushService->getVapidPublicKey(),
            ],
        ]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2048'],
            'keys.p256dh' => ['nullable', 'string', 'max:500'],
            'keys.auth' => ['nullable', 'string', 'max:500'],
            'p256dh' => ['nullable', 'string', 'max:500'],
            'auth' => ['nullable', 'string', 'max:500'],
            'session_id' => ['nullable', 'string', 'max:64'],
            'device_type' => ['nullable', Rule::in(['desktop', 'mobile', 'tablet', 'unknown'])],
        ]);

        $endpoint = $data['endpoint'];
        $endpointHash = hash('sha256', $endpoint);
        $p256dh = $data['keys']['p256dh'] ?? $data['p256dh'] ?? '';
        $auth = $data['keys']['auth'] ?? $data['auth'] ?? '';

        WebPushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => $endpointHash],
            [
                'session_id' => $data['session_id'] ?? null,
                'endpoint' => $endpoint,
                'p256dh' => $p256dh,
                'auth' => $auth,
                'user_agent' => substr((string) $request->header('User-Agent', ''), 0, 255),
                'device_type' => $data['device_type'] ?? 'unknown',
                'is_active' => true,
            ]
        );

        return response()->json(['ok' => true], 201);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2048'],
        ]);

        $endpointHash = hash('sha256', $data['endpoint']);
        WebPushSubscription::query()->where('endpoint_hash', $endpointHash)->update([
            'is_active' => false,
        ]);

        return response()->json(['ok' => true]);
    }

    public function subscribers(Request $request): JsonResponse
    {
        $activeQuery = WebPushSubscription::query()->where('is_active', true);

        $totalSubscribers = (clone $activeQuery)->count();
        $deviceBreakdown = (clone $activeQuery)
            ->selectRaw('device_type, count(*) as count')
            ->groupBy('device_type')
            ->pluck('count', 'device_type')
            ->all();

        $recentBroadcasts = WebPushNotification::query()
            ->with('sender:id,name,email')
            ->latest()
            ->limit(15)
            ->get();

        return response()->json([
            'data' => [
                'total_subscribers' => $totalSubscribers,
                'devices' => [
                    'desktop' => (int) ($deviceBreakdown['desktop'] ?? 0),
                    'mobile' => (int) ($deviceBreakdown['mobile'] ?? 0),
                    'tablet' => (int) ($deviceBreakdown['tablet'] ?? 0),
                    'unknown' => (int) ($deviceBreakdown['unknown'] ?? 0),
                ],
                'recent_broadcasts' => $recentBroadcasts,
            ],
        ]);
    }

    public function sendBroadcast(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'body' => ['required', 'string', 'max:1000'],
            'url' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:255'],
            'target' => ['nullable', Rule::in(['all', 'desktop', 'mobile', 'tablet'])],
        ]);

        $target = $data['target'] ?? 'all';
        $user = $request->user();

        $notification = $this->webPushService->sendBroadcast($data, $target, $user?->id);

        return response()->json([
            'data' => $notification,
            'message' => "Push notification dispatched to {$notification->sent_count} subscriber(s).",
        ], 201);
    }
}
