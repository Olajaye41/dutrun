<?php

namespace Tests\Feature;

use App\Models\SiteFormEvent;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SiteAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_visit_events_are_anonymized_and_available_to_admins_as_aggregates(): void
    {
        $this->postJson('/api/public/analytics/visits', [
            'path' => '/',
            'page_title' => 'Dutrun Print',
            'referrer' => 'https://www.google.com/search?q=dutrun',
            'source' => 'google',
            'medium' => 'organic',
            'campaign' => 'brand-search',
            'session_id' => 'session-visit-a-123456',
            'device_type' => 'mobile',
            'duration_seconds' => 45,
            'scroll_depth' => 80,
        ])->assertAccepted()->assertJsonPath('ok', true);

        $this->postJson('/api/public/analytics/visits', [
            'path' => '/hand-fans.html',
            'page_title' => 'Custom Hand Fans',
            'session_id' => 'session-visit-a-123456',
            'device_type' => 'mobile',
            'duration_seconds' => 120,
            'scroll_depth' => 95,
        ])->assertAccepted();

        $this->postJson('/api/public/analytics/visits', [
            'path' => '/hand-fans.html',
            'page_title' => 'Custom Hand Fans',
            'source' => '',
            'session_id' => 'session-visit-a-123456',
            'device_type' => 'mobile',
            'duration_seconds' => 30,
            'scroll_depth' => 40,
        ])->assertAccepted();

        $this->postJson('/api/public/analytics/visits', [
            'path' => '/hand-fans.html',
            'page_title' => 'Custom Hand Fans',
            'source' => 'instagram',
            'medium' => 'social',
            'session_id' => 'session-visit-b-123456',
            'device_type' => 'desktop',
            'duration_seconds' => 60,
            'scroll_depth' => 50,
        ])->assertAccepted();

        $this->assertDatabaseHas('site_visits', [
            'path' => '/',
            'session_id' => 'session-visit-a-123456',
            'referrer_host' => 'www.google.com',
            'duration_seconds' => 45,
            'scroll_depth' => 80,
        ]);
        $this->assertDatabaseMissing('site_visits', [
            'referrer_host' => 'https://www.google.com/search?q=dutrun',
        ]);

        // Test telemetry and form drop-off event ingestion
        $this->postJson('/api/public/analytics/events', [
            'session_id' => 'session-visit-b-123456',
            'path' => '/hand-fans.html',
            'duration_seconds' => 90,
            'scroll_depth' => 75,
            'form_events' => [
                [
                    'form_id' => 'quoteRequestForm',
                    'form_name' => 'Quote Request Form',
                    'fields_filled' => ['name', 'email'],
                    'field_times' => ['name' => 5, 'email' => 8],
                    'last_field' => 'email',
                    'total_time_seconds' => 15,
                    'is_submitted' => false,
                    'is_abandoned' => true,
                ],
            ],
        ])->assertAccepted()->assertJsonPath('ok', true);

        $this->assertDatabaseHas('site_form_events', [
            'form_id' => 'quoteRequestForm',
            'session_id' => 'session-visit-b-123456',
            'last_field' => 'email',
            'is_abandoned' => true,
        ]);

        User::query()->create([
            'name' => 'Analytics Admin',
            'email' => 'analytics-admin@example.com',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'api_token' => hash('sha256', 'analytics-admin-token'),
            'api_token_expires_at' => now()->addHour(),
            'is_active' => true,
        ]);

        $response = $this->withHeader('Authorization', 'Bearer analytics-admin-token')
            ->getJson('/api/analytics/site-visits?days=7');

        $response->assertOk()
            ->assertJsonPath('data.summary.visits', 4)
            ->assertJsonPath('data.summary.unique_visitors', 2)
            ->assertJsonPath('data.summary.form_interactions', 1)
            ->assertJsonPath('data.summary.form_abandonment_rate', 100)
            ->assertJsonPath('data.top_pages.0.path', '/hand-fans.html')
            ->assertJsonPath('data.top_pages.0.visits', 3)
            ->assertJsonStructure([
                'data' => [
                    'scroll_quartiles',
                    'form_summary' => [
                        'total',
                        'submitted',
                        'abandoned',
                        'abandonment_rate',
                        'forms',
                    ],
                ],
            ]);

        $this->assertContains([
            'source' => 'Direct',
            'visits' => 2,
        ], $response->json('data.sources'));
    }

    public function test_site_analytics_requires_a_management_role(): void
    {
        User::query()->create([
            'name' => 'Sales Rep',
            'email' => 'sales@example.com',
            'password' => Hash::make('password'),
            'role' => 'sales_rep',
            'api_token' => hash('sha256', 'sales-token'),
            'api_token_expires_at' => now()->addHour(),
            'is_active' => true,
        ]);

        $this->withHeader('Authorization', 'Bearer sales-token')
            ->getJson('/api/analytics/site-visits')
            ->assertForbidden();
    }
}
