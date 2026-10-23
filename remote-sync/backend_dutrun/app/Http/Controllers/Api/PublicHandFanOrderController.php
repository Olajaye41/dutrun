<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\CustomerPaymentSuccessfulMail;
use App\Mail\OperationalNotificationMail;
use App\Models\ArtworkFile;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\JobAssignment;
use App\Models\JobItem;
use App\Models\JobStageLog;
use App\Models\JobTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PublicHandFanOrderController extends Controller
{
    private const SALES_STAGE_PROBABILITIES = [
        'closed' => 100,
    ];

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatedOrderData($request);
        $pricing = $this->calculatePricing($data);

        $this->assertClientPaymentMatchesOrder($data, $pricing['total']);
        $verificationPayload = $this->verifyPaystackPayment($data, $pricing['total']);

        $result = DB::transaction(function () use ($request, $data, $pricing, $verificationPayload): array {
            $existingPayment = InvoicePayment::query()
                ->where('reference', $data['transaction_ref'])
                ->lockForUpdate()
                ->first();

            if ($existingPayment) {
                return $this->existingOrderPayload($existingPayment);
            }

            $customer = $this->saveCustomer($data, $pricing['total']);
            $invoice = $this->savePaidInvoice($customer, $data, $pricing, $verificationPayload);
            $payment = $this->savePayment($invoice, $data, $pricing['total'], $verificationPayload);
            $job = $this->saveJob($customer, $invoice, $data, $pricing);

            $this->saveJobItem($job, $data, $pricing);
            $this->saveUploadedFiles($request, $job, $data);
            $this->assignDepartments($job, $data['design_option']);
            $this->logJobCreation($job, $data);

            return [
                'created' => true,
                'customer' => $customer,
                'invoice' => $invoice,
                'payment' => $payment,
                'job' => $job->fresh('assignments.department', 'files'),
                'gateway_transaction_id' => $data['gateway_transaction_id'] ?? $data['transaction_ref'],
            ];
        });

        if ($result['created']) {
            $this->queueInfoPaidOrderEmail($result);
            $this->queueCustomerPaymentSuccessEmail($result);
        }

        return response()->json(['data' => $this->responsePayload($result)], $result['created'] ? 201 : 200);
    }

    private function validatedOrderData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', 'max:191'],
            'phone' => ['required', 'string', 'max:50'],
            'delivery_address' => ['required', 'string'],
            'shape' => ['required', 'string', 'max:120'],
            'quantity' => ['required', 'integer', 'min:100'],
            'printing_option' => ['required', Rule::in(['single', 'double'])],
            'printing_label' => ['nullable', 'string', 'max:120'],
            'finishing_option' => ['nullable', Rule::in(['matte', 'gloss', 'none'])],
            'finishing_label' => ['nullable', 'string', 'max:120'],
            'delivery_region' => ['required', Rule::in(['abuja', 'outside_abuja', 'outside_nigeria'])],
            'delivery_label' => ['nullable', 'string', 'max:160'],
            'design_option' => ['required', Rule::in(['submitted', 'requested'])],
            'design_description' => ['nullable', 'required_if:design_option,requested', 'string'],
            'transaction_ref' => ['required', 'string', 'max:120'],
            'gateway_transaction_id' => ['nullable', 'string', 'max:120'],
            'gateway_status' => ['nullable', 'string', 'max:60'],
            'gateway_amount' => ['nullable', 'numeric', 'min:0'],
            'gateway_payload' => ['nullable', 'json'],
            'client_subtotal' => ['nullable', 'numeric', 'min:0'],
            'client_delivery_fee' => ['nullable', 'numeric', 'min:0'],
            'client_total' => ['nullable', 'numeric', 'min:0'],
            'artwork_files' => ['nullable', 'required_if:design_option,submitted', 'array', 'min:1'],
            'artwork_files.*' => ['required', 'file', 'max:51200', 'extensions:pdf,jpg,jpeg,png,webp,svg,ai,psd,eps,doc,docx'],
            'design_attachments' => ['nullable', 'array'],
            'design_attachments.*' => ['required', 'file', 'max:10240', 'extensions:pdf,jpg,jpeg,png,webp,svg,ai,psd,eps,doc,docx'],
        ]);

        $data['finishing_option'] ??= 'none';
        $data['finishing_label'] ??= 'None';

        return $data;
    }

    private function calculatePricing(array $data): array
    {
        $quantity = (int) $data['quantity'];
        $baseRate = $quantity >= 500 ? 850 : 900;

        $unitPrice = $baseRate;
        $subtotal = $unitPrice * $quantity;
        $deliveryFee = match ($data['delivery_region']) {
            'outside_abuja' => 7000,
            default => 0,
        };

        return [
            'unit_price' => $unitPrice,
            'subtotal' => $subtotal,
            'delivery_fee' => $deliveryFee,
            'total' => $subtotal + $deliveryFee,
        ];
    }

    private function assertClientPaymentMatchesOrder(array $data, float $expectedTotal): void
    {
        foreach (['client_total', 'gateway_amount'] as $field) {
            if (! array_key_exists($field, $data) || blank($data[$field])) {
                continue;
            }

            abort_if(
                abs(round((float) $data[$field], 2) - round($expectedTotal, 2)) > 1,
                422,
                'The paid amount does not match the current hand-fan order total.'
            );
        }

        $status = strtolower((string) ($data['gateway_status'] ?? 'successful'));
        abort_unless(in_array($status, ['successful', 'success', 'completed'], true), 422, 'Payment was not successful.');
    }

    private function verifyPaystackPayment(array $data, float $expectedTotal): array
    {
        if (! config('dutrun.verify_paystack_payments')) {
            return [];
        }

        $secretKey = (string) config('dutrun.paystack_secret_key');
        $reference = $data['transaction_ref'] ?? $data['gateway_transaction_id'] ?? null;

        abort_if(blank($secretKey), 500, 'Paystack payment verification is enabled but no secret key is configured.');
        abort_if(blank($reference), 422, 'Paystack transaction reference is required for payment verification.');

        $response = Http::withToken($secretKey)
            ->acceptJson()
            ->timeout(12)
            ->get("https://api.paystack.co/transaction/verify/{$reference}");

        abort_unless($response->ok(), 422, 'Unable to verify Paystack payment.');
        abort_unless($response->json('status') === true, 422, 'Unable to verify Paystack payment.');

        $payment = $response->json('data') ?? [];
        abort_unless(strtolower((string) ($payment['status'] ?? '')) === 'success', 422, 'Paystack payment is not successful.');
        abort_unless(($payment['currency'] ?? null) === 'NGN', 422, 'Paystack payment currency is invalid.');
        
        $paidAmountInNgn = round(((float) ($payment['amount'] ?? 0)) / 100, 2);
        abort_if(abs($paidAmountInNgn - round($expectedTotal, 2)) > 1, 422, 'Paystack payment amount is invalid.');

        if (! blank($payment['reference'] ?? null)) {
            abort_unless(
                $payment['reference'] === $data['transaction_ref'] ||
                $payment['reference'] === ($data['gateway_transaction_id'] ?? null),
                422,
                'Paystack payment reference does not match this order.'
            );
        }

        return $payment;
    }

    private function saveCustomer(array $data, float $total): Customer
    {
        $customer = Customer::query()
            ->where('email', $data['email'])
            ->orWhere('phone', $data['phone'])
            ->first() ?? new Customer();

        $customer->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'address' => $data['delivery_address'],
            'sales_stage' => 'closed',
            'sales_stage_started_at' => now(),
            'sales_stage_changed_at' => now(),
            'sales_stage_changed_by' => null,
            'sales_source' => 'hand-fans-page',
            'sales_contact_name' => $data['name'],
            'sales_deal_value' => $total,
            'sales_probability' => self::SALES_STAGE_PROBABILITIES['closed'],
            'sales_last_activity_at' => now(),
            'sales_closed_outcome' => 'won',
            'sales_contract_signed_at' => now(),
            'sales_final_value' => $total,
            'sales_products_services' => 'Custom Hand Fans',
            'sales_close_notes' => 'Paid public hand-fan order from dutrun.com.ng.',
        ]);
        $customer->save();

        return $customer;
    }

    private function savePaidInvoice(Customer $customer, array $data, array $pricing, array $verificationPayload): Invoice
    {
        $invoice = Invoice::create([
            'invoice_no' => $this->nextInvoiceNumber(),
            'customer_id' => $customer->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->toDateString(),
            'subtotal' => $pricing['subtotal'],
            'tax' => 0,
            'discount' => 0,
            'shipping' => $pricing['delivery_fee'],
            'total' => $pricing['total'],
            'received' => $pricing['total'],
            'balance' => 0,
            'notes' => $this->paymentNotes($data, $verificationPayload),
            'status' => 'PAID',
            'template' => 'dutrunprint',
            'delivery_method' => $data['delivery_label'] ?? $data['delivery_region'],
        ]);

        $invoice->items()->create([
            'description' => $this->invoiceItemDescription($data),
            'qty' => $data['quantity'],
            'unit_price' => $pricing['unit_price'],
            'amount' => $pricing['subtotal'],
        ]);

        return $invoice->load('items');
    }

    private function savePayment(Invoice $invoice, array $data, float $total, array $verificationPayload): InvoicePayment
    {
        return InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'amount' => $total,
            'method' => 'Paystack',
            'reference' => $data['transaction_ref'],
            'note' => $this->paymentSummaryNote($data, $verificationPayload),
            'paid_at' => now(),
            'recorded_by' => null,
        ]);
    }

    private function saveJob(Customer $customer, Invoice $invoice, array $data, array $pricing): JobTicket
    {
        $designSubmitted = $data['design_option'] === 'submitted';

        return JobTicket::create([
            'job_no' => $this->nextJobNumber(),
            'customer_id' => $customer->id,
            'invoice_id' => $invoice->id,
            'created_by' => null,
            'title' => "Custom Hand Fans - {$data['shape']}",
            'description' => $this->jobDescription($data, $pricing),
            'job_type' => 'Custom Hand Fans',
            'priority' => 'normal',
            'current_stage' => $designSubmitted ? 'printing' : 'design',
            'overall_status' => $designSubmitted ? 'in_printing' : 'in_design',
            'payment_status' => 'paid',
            'deadline_at' => now()->addDays(4),
            'estimated_amount' => $pricing['total'],
            'final_amount' => $pricing['total'],
            'source' => 'hand-fans-page',
            'tracking_token' => Str::random(48),
            'tracking_token_expires_at' => now()->addDays(max(1, (int) config('dutrun.client_tracking_ttl_days', 90))),
        ]);
    }

    private function saveJobItem(JobTicket $job, array $data, array $pricing): void
    {
        JobItem::create([
            'job_ticket_id' => $job->id,
            'description' => "Custom Hand Fans - {$data['shape']}",
            'quantity' => $data['quantity'],
            'unit' => 'pcs',
            'specifications' => $this->jobSpecifications($data),
            'estimated_cost' => 0,
            'unit_price' => $pricing['unit_price'],
            'total_price' => $pricing['subtotal'],
        ]);
    }

    private function saveUploadedFiles(Request $request, JobTicket $job, array $data): void
    {
        $fileGroups = $data['design_option'] === 'submitted'
            ? [['files' => $this->uploadedFiles($request, 'artwork_files'), 'type' => 'artwork', 'notes' => 'Customer-submitted production artwork.']]
            : [['files' => $this->uploadedFiles($request, 'design_attachments'), 'type' => 'design_reference', 'notes' => $data['design_description'] ?? 'Customer design reference.']];

        $version = ((int) $job->files()->max('version')) + 1;

        foreach ($fileGroups as $group) {
            foreach ($group['files'] as $file) {
                $path = $file->store("job-files/{$job->job_no}");

                ArtworkFile::create([
                    'job_ticket_id' => $job->id,
                    'uploaded_by' => null,
                    'file_type' => $group['type'],
                    'disk' => 'local',
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getClientMimeType(),
                    'size' => $file->getSize(),
                    'version' => $version++,
                    'approval_status' => 'pending',
                    'notes' => $group['notes'],
                ]);
            }
        }
    }

    /**
     * @return array<int, UploadedFile>
     */
    private function uploadedFiles(Request $request, string $key): array
    {
        $files = $request->file($key, []);

        if ($files instanceof UploadedFile) {
            return [$files];
        }

        return is_array($files) ? array_values(array_filter($files)) : [];
    }

    private function assignDepartments(JobTicket $job, string $designOption): void
    {
        $slugs = $designOption === 'submitted'
            ? ['printing', 'branding_finishing', 'delivery']
            : ['design', 'printing', 'branding_finishing', 'delivery'];

        $departments = Department::query()
            ->where('is_active', true)
            ->whereIn('slug', $slugs)
            ->get()
            ->keyBy('slug');

        $missing = collect($slugs)->reject(fn (string $slug): bool => $departments->has($slug));
        abort_if($missing->isNotEmpty(), 422, 'Required departments are missing: '.$missing->implode(', '));

        foreach ($slugs as $slug) {
            JobAssignment::create([
                'job_ticket_id' => $job->id,
                'department_id' => $departments[$slug]->id,
                'user_id' => null,
                'assigned_by' => null,
                'assigned_at' => now(),
                'role_on_job' => $this->roleOnJobForDepartment($slug, $designOption),
                'status' => 'assigned',
            ]);
        }
    }

    private function roleOnJobForDepartment(string $slug, string $designOption): string
    {
        return match ($slug) {
            'design' => 'design_requested_with_customer_brief',
            'printing' => $designOption === 'submitted' ? 'print_with_submitted_design' : 'print_after_design_approval',
            'branding_finishing' => 'branding_and_finishing',
            'delivery' => 'delivery_after_finishing',
            default => 'hand_fan_order',
        };
    }

    private function logJobCreation(JobTicket $job, array $data): void
    {
        JobStageLog::create([
            'job_ticket_id' => $job->id,
            'from_stage' => null,
            'to_stage' => $job->current_stage,
            'from_status' => null,
            'to_status' => $job->overall_status,
            'changed_by' => null,
            'department_id' => $this->departmentIdForStage($job->current_stage),
            'notes' => $data['design_option'] === 'submitted'
                ? 'Paid public hand-fan order routed to printing with submitted artwork.'
                : 'Paid public hand-fan order routed to design with customer brief and references.',
        ]);
    }

    private function departmentIdForStage(?string $stage): ?int
    {
        $slug = match ($stage) {
            'design' => 'design',
            'printing' => 'printing',
            'branding_finishing' => 'branding_finishing',
            'delivery' => 'delivery',
            default => null,
        };

        return $slug ? Department::query()->where('slug', $slug)->value('id') : null;
    }

    private function existingOrderPayload(InvoicePayment $payment): array
    {
        $invoice = Invoice::query()->with('customer')->findOrFail($payment->invoice_id);
        $job = JobTicket::query()
            ->with('assignments.department', 'files')
            ->where('invoice_id', $invoice->id)
            ->firstOrFail();

        return [
            'created' => false,
            'customer' => $invoice->customer,
            'invoice' => $invoice,
            'payment' => $payment,
            'job' => $job,
        ];
    }

    private function queueInfoPaidOrderEmail(array $result): void
    {
        if (! config('dutrun.email_notifications', true)) {
            return;
        }

        /** @var Customer $customer */
        $customer = $result['customer'];
        /** @var Invoice $invoice */
        $invoice = $result['invoice'];
        /** @var InvoicePayment $payment */
        $payment = $result['payment'];
        /** @var JobTicket $job */
        $job = $result['job'];

        $body = implode("\n", [
            'Customer: '.$customer->name,
            'Customer email: '.$customer->email,
            'Phone: '.$customer->phone,
            'Delivery address: '.$customer->address,
            '',
            'Invoice: '.$invoice->invoice_no,
            'Payment reference: '.$payment->reference,
            'Payment method: '.$payment->method,
            'Amount paid: NGN '.number_format((float) $payment->amount, 2),
            'Paid at: '.($payment->paid_at?->format('F j, Y g:i A') ?? 'N/A'),
            '',
            'Job number: '.$job->job_no,
            'Job status: '.$job->overall_status,
            'Current stage: '.$job->current_stage,
            '',
            'Order details:',
            $job->description ?: 'No additional order details.',
            '',
            'Uploaded files:',
            $job->files->isNotEmpty()
                ? $job->files->map(fn (ArtworkFile $file): string => '- '.$file->original_name.' ('.$file->file_type.')')->implode("\n")
                : 'None',
        ]);

        $fileAttachments = $job->files
            ->map(fn (ArtworkFile $file): array => [
                'disk' => $file->disk ?: 'local',
                'path' => $file->path,
                'name' => $file->original_name,
                'mime' => $file->mime_type,
            ])
            ->values()
            ->all();

        try {
            Mail::to('info@dutrun.com.ng')->queue(new OperationalNotificationMail(
                "Paid hand-fan order received: {$job->job_no}",
                $body,
                $job->job_no,
                fileAttachments: $fileAttachments,
            ));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function queueCustomerPaymentSuccessEmail(array $result): void
    {
        if (! config('dutrun.email_notifications', true)) {
            return;
        }

        /** @var Customer $customer */
        $customer = $result['customer'];
        if (blank($customer->email)) {
            return;
        }

        /** @var JobTicket $job */
        $job = $result['job'];
        $transactionId = (string) ($result['gateway_transaction_id'] ?? $result['payment']->reference);
        $whatsappNumber = preg_replace('/\D+/', '', (string) config('dutrun.whatsapp_number', '2347074290975'));
        $whatsappMessage = sprintf(
            'Hello Dutrun Prints, I have successfully paid for my order. Transaction ID: %s. Job Number: %s.',
            $transactionId,
            $job->job_no,
        );
        $whatsappUrl = 'https://wa.me/'.($whatsappNumber ?: '2347074290975').'?text='.rawurlencode($whatsappMessage);

        try {
            Mail::to($customer->email)->queue(new CustomerPaymentSuccessfulMail(
                customerName: $customer->name ?: 'Customer',
                transactionId: $transactionId ?: 'Recorded',
                jobNo: $job->job_no,
                whatsappUrl: $whatsappUrl,
            ));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function responsePayload(array $result): array
    {
        /** @var JobTicket $job */
        $job = $result['job'];
        /** @var Invoice $invoice */
        $invoice = $result['invoice'];
        /** @var InvoicePayment $payment */
        $payment = $result['payment'];
        /** @var Customer $customer */
        $customer = $result['customer'];

        return [
            'created' => $result['created'],
            'customer_id' => $customer->id,
            'invoice_id' => $invoice->id,
            'invoice_no' => $invoice->invoice_no,
            'payment_id' => $payment->id,
            'job_id' => $job->id,
            'job_no' => $job->job_no,
            'status' => $job->overall_status,
            'current_stage' => $job->current_stage,
            'tracking_url' => $this->trackingUrl($job),
            'assigned_departments' => $job->assignments
                ->map(fn (JobAssignment $assignment): ?string => $assignment->department?->slug)
                ->filter()
                ->values()
                ->all(),
            'uploaded_files_count' => $job->files->count(),
        ];
    }

    private function trackingUrl(JobTicket $job): string
    {
        $trackingBaseUrl = rtrim((string) config('dutrun.client_portal_url', 'https://dutrun.com.ng'), '/');

        return sprintf('%s/?job=%s#tracking', $trackingBaseUrl, rawurlencode($job->job_no));
    }

    private function invoiceItemDescription(array $data): string
    {
        return sprintf(
            '%s custom hand fans (%s, %s, %s)',
            number_format((int) $data['quantity']),
            $data['shape'],
            $data['printing_label'] ?? $data['printing_option'],
            $data['finishing_label'] ?? $data['finishing_option']
        );
    }

    private function jobDescription(array $data, array $pricing): string
    {
        $lines = [
            'Paid public order from hand-fans page.',
            "Payment reference: {$data['transaction_ref']}",
            'Gateway transaction ID: '.($data['gateway_transaction_id'] ?? 'N/A'),
            "Shape: {$data['shape']}",
            "Quantity: {$data['quantity']} pcs",
            'Printing: '.($data['printing_label'] ?? $data['printing_option']),
            'Finishing: '.($data['finishing_label'] ?? $data['finishing_option']),
            'Delivery: '.($data['delivery_label'] ?? $data['delivery_region']),
            "Delivery address: {$data['delivery_address']}",
            'Subtotal: NGN '.number_format($pricing['subtotal'], 2),
            'Delivery fee: NGN '.number_format($pricing['delivery_fee'], 2),
            'Total paid: NGN '.number_format($pricing['total'], 2),
            $data['design_option'] === 'submitted'
                ? 'Design status: Customer submitted artwork for printing.'
                : 'Design status: Customer requested Dutrun design support.',
        ];

        if ($data['design_option'] === 'requested') {
            $lines[] = 'Design wording/preferences: '.($data['design_description'] ?? 'No design brief provided.');
        }

        return implode("\n", $lines);
    }

    private function jobSpecifications(array $data): string
    {
        return implode("\n", [
            "Shape: {$data['shape']}",
            'Printing: '.($data['printing_label'] ?? $data['printing_option']),
            'Finishing: '.($data['finishing_label'] ?? $data['finishing_option']),
            'Delivery region: '.($data['delivery_label'] ?? $data['delivery_region']),
            'Design option: '.$data['design_option'],
        ]);
    }

    private function paymentNotes(array $data, array $verificationPayload): string
    {
        return implode("\n", [
            "Paystack reference: {$data['transaction_ref']}",
            'Paystack transaction ID: '.($data['gateway_transaction_id'] ?? 'N/A'),
        ]);
    }

    private function paymentSummaryNote(array $data, array $verificationPayload): string
    {
        $notes = [
            "Paystack ref: {$data['transaction_ref']}",
            'Transaction ID: '.($data['gateway_transaction_id'] ?? 'N/A'),
            'Status: '.($data['gateway_status'] ?? 'successful'),
        ];

        if (isset($data['gateway_amount'])) {
            $notes[] = 'Amount: NGN '.number_format((float) $data['gateway_amount'], 2);
        }

        if (! empty($verificationPayload)) {
            $notes[] = 'Verified with Paystack API.';
        }

        return Str::limit(implode("\n", $notes), 255, '...');
    }

    private function nextInvoiceNumber(): string
    {
        $prefix = 'DPI'.now()->year.'-';
        $number = Invoice::query()
            ->where('invoice_no', 'like', "{$prefix}%")
            ->lockForUpdate()
            ->pluck('invoice_no')
            ->map(fn (string $invoiceNumber): int => (int) Str::afterLast($invoiceNumber, '-'))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($number + 1), 4, '0', STR_PAD_LEFT);
    }

    private function nextJobNumber(): string
    {
        $prefix = 'JOB'.now()->format('Ymd').'-';
        $last = JobTicket::query()
            ->where('job_no', 'like', "{$prefix}%")
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('job_no');
        $number = $last ? (int) Str::afterLast($last, '-') : 0;

        return $prefix.str_pad((string) ($number + 1), 4, '0', STR_PAD_LEFT);
    }
}
