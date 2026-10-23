<?php

namespace App\Services;

use App\Models\WebPushNotification;
use App\Models\WebPushSubscription;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class WebPushService
{
    public function getVapidPublicKey(): string
    {
        return (string) (config('dutrun.vapid.public_key')
            ?: config('services.webpush.vapid_public_key')
            ?: env('VAPID_PUBLIC_KEY', ''));
    }

    public function getVapidPrivateKey(): string
    {
        return (string) (config('dutrun.vapid.private_key')
            ?: config('services.webpush.vapid_private_key')
            ?: env('VAPID_PRIVATE_KEY', ''));
    }

    public function getVapidSubject(): string
    {
        return (string) (config('dutrun.vapid.subject')
            ?: config('services.webpush.vapid_subject')
            ?: env('VAPID_SUBJECT', 'mailto:admin@dutrun.com.ng'));
    }

    /**
     * Get configured WebPush client with VAPID credentials and options.
     */
    protected function getWebPushClient(): ?WebPush
    {
        $publicKey = $this->getVapidPublicKey();
        $privateKey = $this->getVapidPrivateKey();
        $subject = $this->getVapidSubject();

        if (blank($publicKey) || blank($privateKey)) {
            Log::warning('WebPush: VAPID credentials are not configured. Push notifications cannot be sent.');
            return null;
        }

        $auth = [
            'VAPID' => [
                'subject' => $subject,
                'publicKey' => $publicKey,
                'privateKey' => $privateKey,
            ],
        ];

        return new WebPush($auth, ['TTL' => 86400, 'urgency' => 'normal'], 10);
    }

    /**
     * Send an RFC 8291 encrypted notification payload (aes128gcm) to a single subscription.
     */
    public function sendToSubscription(WebPushSubscription $subscription, array $payload): bool
    {
        if (! $subscription->is_active || empty($subscription->endpoint)) {
            return false;
        }

        $webPush = $this->getWebPushClient();
        if (! $webPush) {
            return false;
        }

        $jsonPayload = json_encode([
            'title' => $payload['title'] ?? 'Dutrun Print & Logistics',
            'body'  => $payload['body'] ?? '',
            'icon'  => $payload['icon'] ?? '/dutrun-logo.webp',
            'url'   => $payload['url'] ?? '/',
            'data'  => ['url' => $payload['url'] ?? '/'],
        ]);

        try {
            $sub = Subscription::create([
                'endpoint' => $subscription->endpoint,
                'publicKey' => $subscription->p256dh,
                'authToken' => $subscription->auth,
            ]);

            $report = $webPush->sendOneNotification($sub, $jsonPayload, ['TTL' => 86400]);

            if ($report->isSubscriptionExpired()) {
                $subscription->update(['is_active' => false]);
                return false;
            }

            if ($report->isSuccess()) {
                return true;
            }

            Log::warning('Web push delivery failed', [
                'subscription_id' => $subscription->id,
                'reason' => $report->getReason(),
                'endpoint' => substr($subscription->endpoint, 0, 50) . '...',
            ]);

            return false;
        } catch (\Throwable $e) {
            Log::warning('Web push dispatch error', [
                'subscription_id' => $subscription->id,
                'endpoint' => substr($subscription->endpoint, 0, 50) . '...',
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Broadcast a push notification to subscribers.
     */
    public function sendBroadcast(array $notificationData, string $target = 'all', ?int $senderId = null): WebPushNotification
    {
        $query = WebPushSubscription::query()->where('is_active', true);

        if (in_array($target, ['mobile', 'desktop', 'tablet'], true)) {
            $query->where('device_type', $target);
        }

        $subscriptions = $query->get();
        $sentCount     = $subscriptions->count();
        $successCount  = 0;
        $failureCount  = 0;

        foreach ($subscriptions as $sub) {
            $ok = $this->sendToSubscription($sub, $notificationData);
            if ($ok) {
                $successCount++;
            } else {
                $failureCount++;
            }
        }

        return WebPushNotification::query()->create([
            'title'         => $notificationData['title'],
            'body'          => $notificationData['body'],
            'icon'          => $notificationData['icon'] ?? null,
            'url'           => $notificationData['url'] ?? '/',
            'target'        => $target,
            'sent_by'       => $senderId,
            'sent_count'    => $sentCount,
            'success_count' => $successCount,
            'failure_count' => $failureCount,
        ]);
    }
}
