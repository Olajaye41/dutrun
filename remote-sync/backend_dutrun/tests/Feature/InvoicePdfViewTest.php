<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use Illuminate\Support\Collection;
use Tests\TestCase;

class InvoicePdfViewTest extends TestCase
{
    public function test_invoice_pdf_uses_company_name_when_customer_has_one(): void
    {
        $customer = new Customer([
            'name' => 'Jane Customer',
            'company_name' => 'Acme Print Works Ltd',
            'email' => 'jane@example.com',
        ]);

        $invoice = new Invoice([
            'invoice_no' => 'INV-1001',
            'invoice_date' => '2026-07-17',
            'subtotal' => 12000,
            'tax' => 7.5,
            'discount' => 0,
            'shipping' => 0,
            'total' => 12900,
            'received' => 0,
            'balance' => 12900,
            'template' => 'dutrunprint',
        ]);

        $invoice->setRelation('customer', $customer);
        $invoice->setRelation('items', new Collection());

        $html = view('pdf.invoice', ['invoice' => $invoice])->render();

        $this->assertStringContainsString('Acme Print Works Ltd', $html);
        $this->assertStringNotContainsString('<strong>Jane Customer</strong>', $html);
    }

    public function test_dutrun_print_invoice_uses_the_print_logo_not_the_wave_logo(): void
    {
        $customer = new Customer(['name' => 'Jane Customer']);
        $invoice = new Invoice([
            'invoice_no' => 'INV-1002',
            'invoice_date' => '2026-07-17',
            'template' => 'dutrunprint',
        ]);

        $invoice->setRelation('customer', $customer);
        $invoice->setRelation('items', new Collection());

        $html = view('pdf.invoice', ['invoice' => $invoice])->render();
        $printLogo = base64_encode(file_get_contents(public_path('dutrun-logo.webp')));
        $waveLogo = base64_encode(file_get_contents(public_path('dutrun-wave-logo.png')));

        $this->assertStringContainsString('data:image/webp;base64,'.$printLogo, $html);
        $this->assertStringNotContainsString($waveLogo, $html);
        $this->assertStringNotContainsString('Design, Branding & Printing Operations', $html);
    }

    public function test_delivery_note_pdf_uses_company_name_when_customer_has_one(): void
    {
        $customer = new Customer([
            'name' => 'Jane Customer',
            'company_name' => 'Acme Print Works Ltd',
            'phone' => '+2348012345678',
        ]);

        $invoice = new Invoice([
            'invoice_no' => 'INV-1001',
            'delivery_no' => 'DN-1001',
            'delivery_date' => '2026-07-17',
        ]);

        $invoice->setRelation('customer', $customer);
        $invoice->setRelation('items', new Collection());

        $html = view('pdf.delivery-note', ['invoice' => $invoice])->render();

        $this->assertStringContainsString('Acme Print Works Ltd', $html);
        $this->assertStringNotContainsString('<strong>Jane Customer</strong>', $html);
    }

    public function test_dutrun_print_delivery_note_uses_the_print_logo_not_the_wave_logo(): void
    {
        $customer = new Customer(['name' => 'Jane Customer']);
        $invoice = new Invoice([
            'invoice_no' => 'INV-1003',
            'delivery_no' => 'DN-1003',
            'delivery_date' => '2026-07-17',
            'template' => 'dutrunprint',
        ]);

        $invoice->setRelation('customer', $customer);
        $invoice->setRelation('items', new Collection());

        $html = view('pdf.delivery-note', ['invoice' => $invoice])->render();
        $printLogo = base64_encode(file_get_contents(public_path('dutrun-logo.webp')));
        $waveLogo = base64_encode(file_get_contents(public_path('dutrun-wave-logo.png')));

        $this->assertStringContainsString('data:image/webp;base64,'.$printLogo, $html);
        $this->assertStringNotContainsString($waveLogo, $html);
    }
}
