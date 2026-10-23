<?php

namespace Tests\Feature;

use App\Mail\CustomerArtworkApprovalRequestedMail;
use App\Models\ArtworkFile;
use App\Models\Customer;
use App\Models\InternalMessage;
use App\Models\JobStageLog;
use App\Models\JobTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientArtworkApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function createSampleJob(string $overallStatus = 'awaiting_client_approval'): JobTicket
    {
        $customer = Customer::create([
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'phone' => '08012345678',
        ]);

        $job = JobTicket::create([
            'job_no' => 'JOB-TEST-001',
            'customer_id' => $customer->id,
            'title' => 'Branded Hand Fans',
            'description' => '100 custom hand fans',
            'job_type' => 'hand_fan',
            'priority' => 'normal',
            'current_stage' => 'design',
            'overall_status' => $overallStatus,
            'tracking_token' => \Illuminate\Support\Str::random(32),
            'deadline_at' => now()->addDays(3),
            'estimated_amount' => 50000,
            'final_amount' => 50000,
        ]);

        ArtworkFile::create([
            'job_ticket_id' => $job->id,
            'file_type' => 'artwork',
            'disk' => 'local',
            'path' => 'artworks/sample-proof-v1.png',
            'original_name' => 'sample-proof-v1.png',
            'mime_type' => 'image/png',
            'size' => 1024,
            'version' => 1,
            'approval_status' => 'pending',
            'notes' => 'Initial design draft with logo.',
        ]);

        $dept = \App\Models\Department::firstOrCreate(
            ['slug' => 'design'],
            ['name' => 'Design & Prepress', 'is_active' => true]
        );

        \App\Models\JobAssignment::create([
            'job_ticket_id' => $job->id,
            'department_id' => $dept->id,
            'assigned_by' => null,
            'status' => 'in_progress',
        ]);

        return $job;
    }

    public function test_client_tracking_returns_artwork_files_and_approval_flag(): void
    {
        $job = $this->createSampleJob('awaiting_client_approval');

        $response = $this->getJson("/api/client/tracking/{$job->job_no}");

        $response->assertOk()
            ->assertJsonPath('data.job_no', 'JOB-TEST-001')
            ->assertJsonPath('data.overall_status', 'awaiting_client_approval')
            ->assertJsonPath('data.can_approve', true)
            ->assertJsonPath('data.pending_approvals_count', 1)
            ->assertJsonCount(1, 'data.files')
            ->assertJsonPath('data.files.0.original_name', 'sample-proof-v1.png')
            ->assertJsonPath('data.files.0.approval_status', 'pending');
    }

    public function test_client_can_approve_artwork_overall(): void
    {
        Mail::fake();
        $job = $this->createSampleJob('awaiting_client_approval');

        $response = $this->postJson("/api/client/tracking/{$job->job_no}/approval", [
            'decision' => 'approved',
            'message' => 'Looks great! Proceed with printing.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.overall_status', 'design_approved')
            ->assertJsonPath('data.files.0.approval_status', 'approved');

        $this->assertDatabaseHas('job_tickets', [
            'id' => $job->id,
            'overall_status' => 'design_approved',
            'current_stage' => 'design',
        ]);

        $this->assertDatabaseHas('artwork_files', [
            'job_ticket_id' => $job->id,
            'approval_status' => 'approved',
        ]);

        $this->assertDatabaseHas('internal_messages', [
            'job_ticket_id' => $job->id,
            'message' => '[Artwork Approved] Looks great! Proceed with printing.',
        ]);
    }

    public function test_client_can_request_revisions_on_artwork(): void
    {
        Mail::fake();
        $job = $this->createSampleJob('awaiting_client_approval');

        $response = $this->postJson("/api/client/tracking/{$job->job_no}/approval", [
            'decision' => 'revision_requested',
            'message' => 'Please make the logo slightly larger and change background to navy blue.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.overall_status', 'in_design')
            ->assertJsonPath('data.files.0.approval_status', 'revision_requested');

        $this->assertDatabaseHas('job_tickets', [
            'id' => $job->id,
            'overall_status' => 'in_design',
        ]);

        $this->assertDatabaseHas('artwork_files', [
            'job_ticket_id' => $job->id,
            'approval_status' => 'revision_requested',
        ]);

        $this->assertDatabaseHas('internal_messages', [
            'job_ticket_id' => $job->id,
            'message' => '[Revision Requested] Please make the logo slightly larger and change background to navy blue.',
        ]);
    }

    public function test_client_can_reject_artwork(): void
    {
        Mail::fake();
        $job = $this->createSampleJob('awaiting_client_approval');

        $response = $this->postJson("/api/client/tracking/{$job->job_no}/approval", [
            'decision' => 'rejected',
            'message' => 'This design does not match our brand guidelines. Please restart.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.overall_status', 'in_design')
            ->assertJsonPath('data.files.0.approval_status', 'rejected');

        $this->assertDatabaseHas('job_tickets', [
            'id' => $job->id,
            'overall_status' => 'in_design',
        ]);

        $this->assertDatabaseHas('artwork_files', [
            'job_ticket_id' => $job->id,
            'approval_status' => 'rejected',
        ]);

        $this->assertDatabaseHas('internal_messages', [
            'job_ticket_id' => $job->id,
            'message' => '[Artwork Rejected] This design does not match our brand guidelines. Please restart.',
        ]);
    }

    public function test_client_can_submit_artwork_comment_without_changing_status(): void
    {
        Mail::fake();
        $job = $this->createSampleJob('awaiting_client_approval');
        $file = $job->files->first();

        $response = $this->postJson("/api/client/tracking/{$job->job_no}/approval", [
            'decision' => 'comment',
            'artwork_file_id' => $file->id,
            'message' => 'Can we get this printed in matte finish?',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.overall_status', 'awaiting_client_approval');

        $this->assertDatabaseHas('internal_messages', [
            'job_ticket_id' => $job->id,
            'message' => "[Artwork Comment - {$file->original_name}] Can we get this printed in matte finish?",
        ]);
    }

    public function test_client_can_approve_specific_artwork_file(): void
    {
        Mail::fake();
        $job = $this->createSampleJob('awaiting_client_approval');
        $file = $job->files->first();

        $response = $this->postJson("/api/client/tracking/{$job->job_no}/approval", [
            'decision' => 'approved',
            'artwork_file_id' => $file->id,
            'message' => 'Front side approved.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.files.0.approval_status', 'approved');

        $this->assertDatabaseHas('artwork_files', [
            'id' => $file->id,
            'approval_status' => 'approved',
        ]);

        $this->assertDatabaseHas('internal_messages', [
            'job_ticket_id' => $job->id,
            'message' => "[Artwork Approved - {$file->original_name}] Front side approved.",
        ]);
    }

    public function test_case_insensitive_job_number_lookup(): void
    {
        $job = $this->createSampleJob('awaiting_client_approval');

        $response = $this->getJson('/api/client/tracking/' . strtolower($job->job_no));

        $response->assertOk()
            ->assertJsonPath('data.job_no', 'JOB-TEST-001')
            ->assertJsonPath('data.can_approve', true);
    }

    public function test_multi_file_partial_approval_maintains_status_until_all_approved(): void
    {
        Mail::fake();
        $job = $this->createSampleJob('awaiting_client_approval');

        $file2 = ArtworkFile::create([
            'job_ticket_id' => $job->id,
            'file_type' => 'artwork',
            'disk' => 'local',
            'path' => 'artworks/sample-proof-v2.png',
            'original_name' => 'sample-proof-v2.png',
            'mime_type' => 'image/png',
            'size' => 2048,
            'version' => 1,
            'approval_status' => 'pending',
            'notes' => 'Back side design.',
        ]);

        $file1 = $job->files->first();

        // Approve only file 1: job should still remain in awaiting_client_approval
        $res1 = $this->postJson("/api/client/tracking/{$job->job_no}/approval", [
            'decision' => 'approved',
            'artwork_file_id' => $file1->id,
            'message' => 'Front side is good.',
        ]);

        $res1->assertOk()
            ->assertJsonPath('data.overall_status', 'awaiting_client_approval')
            ->assertJsonPath('data.pending_approvals_count', 1);

        $this->assertSame('approved', $file1->fresh()->approval_status);
        $this->assertSame('pending', $file2->fresh()->approval_status);

        // Now approve file 2: all files are approved, so job moves to design_approved
        $res2 = $this->postJson("/api/client/tracking/{$job->job_no}/approval", [
            'decision' => 'approved',
            'artwork_file_id' => $file2->id,
            'message' => 'Back side is good too.',
        ]);

        $res2->assertOk()
            ->assertJsonPath('data.overall_status', 'design_approved')
            ->assertJsonPath('data.pending_approvals_count', 0);

        $this->assertSame('approved', $file2->fresh()->approval_status);
        $this->assertSame('design_approved', $job->fresh()->overall_status);
    }

    public function test_customer_receives_styled_approval_email_when_approval_is_requested(): void
    {
        Mail::fake();
        config(['dutrun.email_notifications' => true]);

        $admin = User::factory()->create([
            'role' => 'superadmin',
            'api_token' => hash('sha256', 'test-token'),
            'api_token_expires_at' => now()->addHour(),
        ]);
        $job = $this->createSampleJob('in_design');

        $response = $this->withHeader('Authorization', 'Bearer test-token')->postJson("/api/jobs/{$job->id}/status", [
            'status' => 'awaiting_client_approval',
            'notes' => 'Please review the updated typography and logo placement.',
        ]);

        $response->assertOk();

        Mail::assertQueued(CustomerArtworkApprovalRequestedMail::class, function (CustomerArtworkApprovalRequestedMail $mail) use ($job) {
            return $mail->customerName === 'John Doe'
                && $mail->jobNo === $job->job_no
                && $mail->designerNotes === 'Please review the updated typography and logo placement.'
                && str_contains($mail->trackingUrl, rawurlencode($job->job_no));
        });
    }

    public function test_artwork_approval_email_renders_html_properly(): void
    {
        $mail = new CustomerArtworkApprovalRequestedMail(
            customerName: 'John Doe',
            jobNo: 'JOB-TEST-001',
            jobTitle: 'Branded Hand Fans',
            trackingUrl: 'https://dutrun.com.ng/?job=JOB-TEST-001#tracking',
            files: [['original_name' => 'proof-v1.png']],
            designerNotes: 'Please review the logo placement.'
        );

        $html = $mail->render();

        $this->assertStringContainsString('Artwork Proof Ready for Review!', $html);
        $this->assertStringContainsString('JOB-TEST-001', $html);
        $this->assertStringContainsString('John Doe', $html);
        $this->assertStringContainsString('Please review the logo placement.', $html);
        $this->assertStringContainsString('https://dutrun.com.ng/?job=JOB-TEST-001#tracking', $html);
    }
}
