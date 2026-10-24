<?php

namespace Tests\Feature;

use App\Models\ArtworkFile;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\JobAssignment;
use App\Models\JobTicket;
use App\Models\User;
use App\Mail\OperationalNotificationMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicHandFanOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_submitted_design_creates_paid_operational_job(): void
    {
        Storage::fake('local');
        Mail::fake();
        config(['dutrun.verify_paystack_payments' => false]);
        $this->seedDepartments();

        $response = $this->post('/api/public/hand-fan-orders', [
            'name' => 'Ada Customer',
            'email' => 'ada@example.com',
            'phone' => '08030000000',
            'delivery_address' => 'Area 3, Garki, Abuja',
            'shape' => 'Rectangle Fan',
            'quantity' => 100,
            'printing_option' => 'single',
            'printing_label' => 'Single Sided',
            'delivery_region' => 'abuja',
            'delivery_label' => 'Abuja Central Area (Free Delivery)',
            'design_option' => 'submitted',
            'transaction_ref' => 'DUT-20260803-ABC123',
            'gateway_transaction_id' => '123456789',
            'gateway_status' => 'successful',
            'gateway_amount' => 100000,
            'gateway_payload' => json_encode([
                'status' => 'success',
                'reference' => 'DUT-20260803-ABC123',
                'transaction' => '123456789',
                'amount' => 10000000, // kobo
                'currency' => 'NGN',
                'customer' => [
                    'email' => 'ada@example.com',
                    'phone' => '08030000000',
                    'first_name' => 'Ada',
                    'last_name' => 'Customer',
                ],
            ]),
            'client_total' => 100000,
            'artwork_files' => [
                UploadedFile::fake()->create('hand-fan-artwork.pdf', 256, 'application/pdf'),
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'in_printing')
            ->assertJsonPath('data.current_stage', 'printing')
            ->assertJsonPath('data.assigned_departments', ['printing', 'branding_finishing', 'delivery'])
            ->assertJsonPath('data.uploaded_files_count', 1);

        $invoice = Invoice::query()->firstOrFail();
        $this->assertSame('PAID', $invoice->status);
        $this->assertSame('100000.00', (string) $invoice->total);
        $this->assertSame('100000.00', (string) $invoice->received);
        $this->assertSame('0.00', (string) $invoice->balance);

        $this->assertDatabaseHas('invoice_payments', [
            'invoice_id' => $invoice->id,
            'reference' => 'DUT-20260803-ABC123',
            'method' => 'Paystack',
        ]);

        $payment = InvoicePayment::query()->firstOrFail();
        $this->assertLessThanOrEqual(255, strlen($payment->note));
        $this->assertSame(
            "Paystack reference: DUT-20260803-ABC123\nPaystack transaction ID: 123456789",
            $invoice->notes,
        );

        $this->assertDatabaseHas('job_tickets', [
            'invoice_id' => $invoice->id,
            'overall_status' => 'in_printing',
            'current_stage' => 'printing',
            'payment_status' => 'paid',
            'source' => 'hand-fans-page',
        ]);

        $this->assertDatabaseHas('artwork_files', [
            'file_type' => 'artwork',
            'original_name' => 'hand-fan-artwork.pdf',
        ]);

        $job = JobTicket::query()->firstOrFail();

        User::query()->create([
            'name' => 'Operations Admin',
            'email' => 'operations-admin@example.com',
            'password' => Hash::make('password'),
            'role' => 'admin',
            'api_token' => hash('sha256', 'operations-admin-token'),
            'api_token_expires_at' => now()->addHour(),
            'is_active' => true,
        ]);

        $this->withHeader('Authorization', 'Bearer operations-admin-token')
            ->getJson('/api/jobs?per_page=80')
            ->assertOk()
            ->assertJsonPath('data.0.id', $job->id)
            ->assertJsonPath('data.0.files.0.original_name', 'hand-fan-artwork.pdf');

        Mail::assertQueued(OperationalNotificationMail::class, function (OperationalNotificationMail $mail) use ($job): bool {
            return $mail->hasTo('info@dutrun.com.ng')
                && $mail->title === "Paid hand-fan order received: {$job->job_no}"
                && $mail->jobNo === $job->job_no
                && str_contains($mail->body, 'Customer: Ada Customer')
                && str_contains($mail->body, 'Invoice: ')
                && str_contains($mail->body, 'Payment reference: DUT-20260803-ABC123')
                && str_contains($mail->body, 'Amount paid: NGN 90,000.00')
                && str_contains($mail->body, 'Quantity: 100 pcs')
                && str_contains($mail->body, 'Uploaded files:')
                && str_contains($mail->body, '- hand-fan-artwork.pdf (artwork)')
                && count($mail->attachments()) === 1
                && $mail->attachments()[0]->as === 'hand-fan-artwork.pdf'
                && $mail->attachments()[0]->mime === 'application/pdf';
        });

        Mail::assertQueued('App\\Mail\\CustomerPaymentSuccessfulMail', function ($mail) use ($job): bool {
            $html = $mail->render();

            return $mail->hasTo('ada@example.com')
                && $mail->customerName === 'Ada Customer'
                && $mail->transactionId === '123456789'
                && $mail->jobNo === $job->job_no
                && str_contains($mail->whatsappUrl, 'wa.me/2347074290975')
                && str_contains($html, 'Payment Successful!')
                && str_contains($html, '123456789')
                && str_contains($html, $job->job_no)
                && str_contains($html, 'Chat on WhatsApp');
        });
    }

    public function test_requested_design_routes_to_design_and_next_departments(): void
    {
        Storage::fake('local');
        config(['dutrun.verify_paystack_payments' => false]);
        $this->seedDepartments();

        $response = $this->post('/api/public/hand-fan-orders', [
            'name' => 'Bola Customer',
            'email' => 'bola@example.com',
            'phone' => '08031111111',
            'delivery_address' => 'Wuse 2, Abuja',
            'shape' => 'Wedding Fan',
            'quantity' => 500,
            'printing_option' => 'double',
            'printing_label' => 'Double Sided',
            'delivery_region' => 'outside_abuja',
            'delivery_label' => 'Outside Abuja (₦7K)',
            'design_option' => 'requested',
            'design_description' => 'Use emerald and gold with the couple names.',
            'transaction_ref' => 'DUT-20260803-DEF456',
            'gateway_transaction_id' => '987654321',
            'gateway_status' => 'successful',
            'gateway_amount' => 507000,
            'client_total' => 507000,
            'design_attachments' => [
                UploadedFile::fake()->image('logo.png'),
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'in_design')
            ->assertJsonPath('data.current_stage', 'design')
            ->assertJsonPath('data.assigned_departments', ['design', 'printing', 'branding_finishing', 'delivery'])
            ->assertJsonPath('data.uploaded_files_count', 1);

        $this->assertDatabaseHas('job_tickets', [
            'overall_status' => 'in_design',
            'current_stage' => 'design',
            'payment_status' => 'paid',
        ]);

        $this->assertDatabaseHas('artwork_files', [
            'file_type' => 'design_reference',
            'original_name' => 'logo.png',
        ]);
    }

    public function test_duplicate_payment_reference_returns_existing_order(): void
    {
        Storage::fake('local');
        Mail::fake();
        config(['dutrun.verify_paystack_payments' => false]);
        $this->seedDepartments();

        $payload = [
            'name' => 'Ada Customer',
            'email' => 'ada@example.com',
            'phone' => '08030000000',
            'delivery_address' => 'Area 3, Garki, Abuja',
            'shape' => 'Rectangle Fan',
            'quantity' => 100,
            'printing_option' => 'single',
            'delivery_region' => 'abuja',
            'design_option' => 'submitted',
            'transaction_ref' => 'DUT-20260803-GHI789',
            'gateway_status' => 'successful',
            'gateway_amount' => 100000,
            'client_total' => 100000,
            'artwork_files' => [
                UploadedFile::fake()->create('hand-fan-artwork.pdf', 256, 'application/pdf'),
            ],
        ];

        $this->post('/api/public/hand-fan-orders', $payload)->assertCreated();

        $payload['artwork_files'] = [
            UploadedFile::fake()->create('hand-fan-artwork-again.pdf', 256, 'application/pdf'),
        ];

        $this->post('/api/public/hand-fan-orders', $payload)
            ->assertOk()
            ->assertJsonPath('data.created', false);

        $this->assertSame(1, Invoice::query()->count());
        $this->assertSame(1, InvoicePayment::query()->count());
        $this->assertSame(1, JobTicket::query()->count());
        $this->assertSame(3, JobAssignment::query()->count());
        $this->assertSame(1, ArtworkFile::query()->count());
        Mail::assertQueuedTimes(OperationalNotificationMail::class, 1);
    }

    public function test_paystack_payment_verification_with_mocked_gateway(): void
    {
        Storage::fake('local');
        Mail::fake();
        config([
            'dutrun.verify_paystack_payments' => true,
            'dutrun.paystack_secret_key' => 'sk_test_fake_paystack_key_123',
        ]);
        $this->seedDepartments();

        Http::fake([
            'https://api.paystack.co/transaction/verify/DUT-20260823-MOCKPAY' => Http::response([
                'status' => true,
                'message' => 'Verification successful',
                'data' => [
                    'id' => 99887766,
                    'status' => 'success',
                    'reference' => 'DUT-20260823-MOCKPAY',
                    'amount' => 10000000, // 100,000 NGN in kobo
                    'currency' => 'NGN',
                    'customer' => [
                        'email' => 'verified@example.com',
                        'phone' => '08039999999',
                    ],
                ],
            ], 200),
        ]);

        $response = $this->post('/api/public/hand-fan-orders', [
            'name' => 'Verified Customer',
            'email' => 'verified@example.com',
            'phone' => '08039999999',
            'delivery_address' => 'Central Business District, Abuja',
            'shape' => 'Circle Fan',
            'quantity' => 100,
            'printing_option' => 'single',
            'delivery_region' => 'abuja',
            'design_option' => 'submitted',
            'transaction_ref' => 'DUT-20260823-MOCKPAY',
            'gateway_transaction_id' => '99887766',
            'gateway_status' => 'success',
            'gateway_amount' => 100000,
            'client_total' => 100000,
            'artwork_files' => [
                UploadedFile::fake()->create('fan-artwork.png', 256, 'image/png'),
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'in_printing');

        $payment = InvoicePayment::query()->where('reference', 'DUT-20260823-MOCKPAY')->firstOrFail();
        $this->assertSame('Paystack', $payment->method);
        $this->assertStringContainsString('Verified with Paystack API', $payment->note);
    }

    private function seedDepartments(): void
    {
        collect([
            ['name' => 'Design Department', 'slug' => 'design'],
            ['name' => 'Printing / Production', 'slug' => 'printing'],
            ['name' => 'Branding / Finishing', 'slug' => 'branding_finishing'],
            ['name' => 'Delivery / Logistics', 'slug' => 'delivery'],
        ])->each(fn (array $department, int $index): Department => Department::updateOrCreate(
            ['slug' => $department['slug']],
            $department + [
                'sort_order' => $index + 1,
                'is_active' => true,
            ],
        ));
    }
}
