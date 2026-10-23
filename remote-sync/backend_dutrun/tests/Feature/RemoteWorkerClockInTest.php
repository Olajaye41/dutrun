<?php

namespace Tests\Feature;

use App\Models\RemoteWorker;
use App\Models\RemoteWorkerClockIn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RemoteWorkerClockInTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_codes_are_generated_at_noon_and_expire_at_3pm_gmt_plus_one(): void
    {
        config()->set('dutrun.remote_clock_in_timezone', 'Africa/Lagos');
        config()->set('dutrun.email_notifications', false);
        $worker = RemoteWorker::query()->create([
            'name' => 'Remote Worker',
            'breedj_number' => 'BR-001',
            'email' => 'worker1@example.com',
            'position' => 'Developer',
            'is_active' => true,
        ]);

        $this->artisan('dutrun:send-remote-clock-in-codes', ['--date' => '2026-07-24'])
            ->assertSuccessful();

        $clockIn = RemoteWorkerClockIn::query()->where('remote_worker_id', $worker->id)->sole();

        $this->assertSame('2026-07-24 12:00:00', $clockIn->code_generated_at->timezone('Africa/Lagos')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-24 15:00:00', $clockIn->expires_at->timezone('Africa/Lagos')->format('Y-m-d H:i:s'));
        $this->assertMatchesRegularExpression('/^\\d{6}$/', Crypt::decryptString($clockIn->code_encrypted));
    }

    public function test_existing_legacy_codes_are_extended_to_the_3pm_window_without_being_replaced(): void
    {
        config()->set('dutrun.remote_clock_in_timezone', 'Africa/Lagos');
        config()->set('dutrun.email_notifications', false);
        $worker = RemoteWorker::query()->create([
            'name' => 'Remote Worker',
            'breedj_number' => 'BR-001',
            'email' => 'worker2@example.com',
            'position' => 'Developer',
            'is_active' => true,
        ]);
        $clockIn = RemoteWorkerClockIn::query()->create([
            'remote_worker_id' => $worker->id,
            'work_date' => '2026-07-24',
            'code_hash' => Hash::make('123456'),
            'code_generated_at' => Carbon::parse('2026-07-24 09:00:00', 'Africa/Lagos')->utc(),
            'expires_at' => Carbon::parse('2026-07-24 12:00:00', 'Africa/Lagos')->utc(),
        ]);

        $this->artisan('dutrun:send-remote-clock-in-codes', ['--date' => '2026-07-24'])
            ->assertSuccessful();

        $clockIn->refresh();

        $this->assertTrue(Hash::check('123456', $clockIn->code_hash));
        $this->assertSame('2026-07-24 09:00:00', $clockIn->code_generated_at->timezone('Africa/Lagos')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-24 15:00:00', $clockIn->expires_at->timezone('Africa/Lagos')->format('Y-m-d H:i:s'));
    }

    public function test_clock_in_time_is_stored_as_a_utc_instant(): void
    {
        config()->set('dutrun.remote_clock_in_timezone', 'Africa/Lagos');
        $worker = RemoteWorker::query()->create([
            'name' => 'Remote Worker',
            'breedj_number' => 'BR-001',
            'email' => 'worker3@example.com',
            'position' => 'Developer',
            'is_active' => true,
        ]);
        $clockIn = RemoteWorkerClockIn::query()->create([
            'remote_worker_id' => $worker->id,
            'work_date' => '2026-07-24',
            'code_hash' => Hash::make('123456'),
            'code_generated_at' => Carbon::parse('2026-07-24 12:00:00', 'Africa/Lagos')->utc(),
            'expires_at' => Carbon::parse('2026-07-24 15:00:00', 'Africa/Lagos')->utc(),
        ]);

        Carbon::setTestNow(Carbon::parse('2026-07-24 13:10:00', 'Africa/Lagos'));

        try {
            $this->postJson('/api/remote-clock-ins', [
                'breedj_number' => 'BR-001',
                'clock_in_code' => '123456',
            ])->assertOk();
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame('2026-07-24 12:10:00', $clockIn->fresh()->clocked_in_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_admin_can_filter_a_remote_workers_clock_in_history_by_date(): void
    {
        $this->seed();
        $user = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'api_token' => hash('sha256', 'remote-history-token'),
            'api_token_expires_at' => now()->addHour(),
        ]);
        $worker = RemoteWorker::query()->create([
            'name' => 'Remote Worker',
            'breedj_number' => 'BR-001',
            'email' => 'worker4@example.com',
            'position' => 'Developer',
            'is_active' => true,
        ]);
        RemoteWorkerClockIn::query()->create([
            'remote_worker_id' => $worker->id,
            'work_date' => '2026-07-23',
            'code_hash' => Hash::make('123456'),
            'code_generated_at' => Carbon::parse('2026-07-23 12:00:00', 'Africa/Lagos')->utc(),
            'expires_at' => Carbon::parse('2026-07-23 15:00:00', 'Africa/Lagos')->utc(),
            'clocked_in_at' => Carbon::parse('2026-07-23 12:30:00', 'Africa/Lagos')->utc(),
        ]);
        RemoteWorkerClockIn::query()->create([
            'remote_worker_id' => $worker->id,
            'work_date' => '2026-07-24',
            'code_hash' => Hash::make('123456'),
            'code_generated_at' => Carbon::parse('2026-07-24 12:00:00', 'Africa/Lagos')->utc(),
            'expires_at' => Carbon::parse('2026-07-24 15:00:00', 'Africa/Lagos')->utc(),
        ]);

        $this
            ->withHeader('Authorization', 'Bearer remote-history-token')
            ->getJson("/api/remote-workers/{$worker->id}/clock-ins?from=2026-07-23&to=2026-07-23")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.work_date', '2026-07-23T00:00:00.000000Z')
            ->assertJsonPath('data.0.clocked_in_at', '2026-07-23T11:30:00.000000Z');

        $this->assertAuthenticatedAs($user);
    }

    public function test_authorized_manager_can_view_a_current_clock_in_code_to_share_manually(): void
    {
        $this->seed();
        config()->set('dutrun.remote_clock_in_timezone', 'Africa/Lagos');
        [$user, $token] = $this->remoteWorkerManager('operations_manager');
        $worker = $this->remoteWorker();
        config()->set('dutrun.email_notifications', false);
        $this->artisan('dutrun:send-remote-clock-in-codes', ['--date' => '2026-07-24'])->assertSuccessful();
        Carbon::setTestNow(Carbon::parse('2026-07-24 12:30:00', 'Africa/Lagos'));

        try {
            $response = $this
                ->withHeader('Authorization', 'Bearer '.$token)
                ->getJson("/api/remote-workers/{$worker->id}/clock-in-code")
                ->assertOk()
                ->assertJsonPath('data.work_date', '2026-07-24');
        } finally {
            Carbon::setTestNow();
        }

        $code = $response->json('data.clock_in_code');
        $clockIn = RemoteWorkerClockIn::query()->where('remote_worker_id', $worker->id)->sole();

        $this->assertMatchesRegularExpression('/^\\d{6}$/', $code);
        $this->assertSame(Crypt::decryptString($clockIn->code_encrypted), $code);
        $this->assertDatabaseHas('operation_audit_logs', [
            'action' => 'remote_worker.clock_in_code_viewed',
            'user_id' => $user->id,
        ]);
    }

    public function test_clock_in_code_viewing_is_limited_to_management_roles_and_the_active_window(): void
    {
        $this->seed();
        config()->set('dutrun.remote_clock_in_timezone', 'Africa/Lagos');
        $worker = $this->remoteWorker();
        config()->set('dutrun.email_notifications', false);
        $this->artisan('dutrun:send-remote-clock-in-codes', ['--date' => '2026-07-24'])->assertSuccessful();
        [, $salesRepToken] = $this->remoteWorkerManager('sales_rep');

        $this
            ->withHeader('Authorization', 'Bearer '.$salesRepToken)
            ->getJson("/api/remote-workers/{$worker->id}/clock-in-code")
            ->assertForbidden();

        [, $adminToken] = $this->remoteWorkerManager('admin');
        Carbon::setTestNow(Carbon::parse('2026-07-24 11:59:00', 'Africa/Lagos'));

        try {
            $this
                ->withHeader('Authorization', 'Bearer '.$adminToken)
                ->getJson("/api/remote-workers/{$worker->id}/clock-in-code")
                ->assertUnprocessable()
                ->assertJsonPath('errors.clock_in_code.0', 'This clock-in code is not currently active.');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_authorized_users_can_retrieve_remote_worker_clocking_records_report(): void
    {
        $this->seed();
        [$user, $token] = $this->remoteWorkerManager('operations_manager');
        $worker = $this->remoteWorker();
        RemoteWorkerClockIn::query()->create([
            'remote_worker_id' => $worker->id,
            'work_date' => '2026-07-24',
            'code_hash' => Hash::make('123456'),
            'code_generated_at' => Carbon::parse('2026-07-24 12:00:00', 'Africa/Lagos')->utc(),
            'expires_at' => Carbon::parse('2026-07-24 15:00:00', 'Africa/Lagos')->utc(),
            'clocked_in_at' => Carbon::parse('2026-07-24 12:30:00', 'Africa/Lagos')->utc(),
            'clock_in_ip' => '127.0.0.1',
            'clock_in_user_agent' => 'Mozilla/5.0',
        ]);

        // JSON Format
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/reports/remote-worker-clockings?from=2026-07-24&to=2026-07-24')
            ->assertOk()
            ->assertJsonPath('summary.total_records', 1)
            ->assertJsonPath('summary.clocked_in_count', 1)
            ->assertJsonPath('summary.unclocked_count', 0)
            ->assertJsonPath('data.0.worker_name', 'Remote Worker')
            ->assertJsonPath('data.0.breedj_number', 'BR-001');

        // CSV Format
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/reports/remote-worker-clockings?from=2026-07-24&to=2026-07-24&format=csv')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        // Unauthorized role (e.g. print_operator or designer)
        [, $unauthToken] = $this->remoteWorkerManager('designer');
        $this->withHeader('Authorization', 'Bearer ' . $unauthToken)
            ->getJson('/api/reports/remote-worker-clockings')
            ->assertForbidden();
    }

    private function remoteWorker(): RemoteWorker
    {
        return RemoteWorker::query()->create([
            'name' => 'Remote Worker',
            'breedj_number' => 'BR-001',
            'email' => 'remote.worker@example.com',
            'position' => 'Field Associate',
            'is_active' => true,
        ]);
    }

    private function remoteWorkerManager(string $role): array
    {
        $token = "remote-worker-{$role}-token";
        $user = User::query()->create([
            'name' => ucfirst(str_replace('_', ' ', $role)),
            'email' => "{$role}@example.com",
            'password' => Hash::make('password'),
            'role' => $role,
            'api_token' => hash('sha256', $token),
            'api_token_expires_at' => now()->addHour(),
        ]);
        return [$user, $token];
    }
}
