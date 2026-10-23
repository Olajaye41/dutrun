<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebPushSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WebPushTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitors_can_retrieve_vapid_key_and_subscribe_to_push_notifications(): void
    {
        $keyResponse = $this->getJson('/api/public/web-push/vapid-key');
        $keyResponse->assertOk()
            ->assertJsonStructure(['data' => ['public_key']]);

        $subResponse = $this->postJson('/api/public/web-push/subscribe', [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/sample-token-12345',
            'p256dh' => 'mock-p256dh-key',
            'auth' => 'mock-auth-secret',
            'session_id' => 'session-push-123456',
            'device_type' => 'desktop',
        ]);

        $subResponse->assertCreated()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('web_push_subscriptions', [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/sample-token-12345',
            'device_type' => 'desktop',
            'is_active' => true,
        ]);

        // Test unsubscribe
        $unsubResponse = $this->postJson('/api/public/web-push/unsubscribe', [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/sample-token-12345',
        ]);

        $unsubResponse->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('web_push_subscriptions', [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/sample-token-12345',
            'is_active' => false,
        ]);
    }

    public function test_authorized_admins_can_view_subscribers_and_dispatch_push_broadcast(): void
    {
        WebPushSubscription::query()->create([
            'endpoint' => 'https://updates.push.services.mozilla.com/wpush/v2/mock1',
            'endpoint_hash' => hash('sha256', 'https://updates.push.services.mozilla.com/wpush/v2/mock1'),
            'p256dh' => 'key1',
            'auth' => 'auth1',
            'device_type' => 'mobile',
            'is_active' => true,
        ]);

        WebPushSubscription::query()->create([
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/mock2',
            'endpoint_hash' => hash('sha256', 'https://fcm.googleapis.com/fcm/send/mock2'),
            'p256dh' => 'key2',
            'auth' => 'auth2',
            'device_type' => 'desktop',
            'is_active' => true,
        ]);

        $admin = User::query()->create([
            'name' => 'Push Admin',
            'email' => 'push-admin@example.com',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'api_token' => hash('sha256', 'push-admin-token'),
            'api_token_expires_at' => now()->addHour(),
            'is_active' => true,
        ]);

        $statsResponse = $this->withHeader('Authorization', 'Bearer push-admin-token')
            ->getJson('/api/web-push/subscribers');

        $statsResponse->assertOk()
            ->assertJsonPath('data.total_subscribers', 2)
            ->assertJsonPath('data.devices.mobile', 1)
            ->assertJsonPath('data.devices.desktop', 1);

        $sendResponse = $this->withHeader('Authorization', 'Bearer push-admin-token')
            ->postJson('/api/web-push/send', [
                'title' => 'Flash Sale 20% Off',
                'body' => 'Get 20% off all branded hand fans this weekend!',
                'url' => '/hand-fans.html',
                'target' => 'all',
            ]);

        $sendResponse->assertCreated()
            ->assertJsonPath('data.title', 'Flash Sale 20% Off')
            ->assertJsonPath('data.sent_count', 2);

        $this->assertDatabaseHas('web_push_notifications', [
            'title' => 'Flash Sale 20% Off',
            'sent_by' => $admin->id,
            'sent_count' => 2,
        ]);
    }
}
