<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #111111; font-size: 12px; }
        .top { display: table; width: 100%; margin-bottom: 28px; }
        .brand, .meta { display: table-cell; width: 50%; vertical-align: top; }
        .meta { text-align: right; }
        .brand-mark { display: inline-block; max-width: 190px; max-height: 62px; margin-bottom: 6px; }
        h2 { margin: 0 0 8px; font-size: 15px; color: #111111; }
        .muted { color: #667085; }
        .meta h2 { display: inline-block; background: #111111; color: #ffffff; padding: 7px 12px; }
        .box { border: 1px solid #d7dde7; border-left: 4px solid #ff5a00; padding: 12px; margin-bottom: 18px; background: #fff8f2; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th { background: #ff5a00; color: #ffffff; text-align: left; padding: 9px; }
        td { border-bottom: 1px solid #e4e8ef; padding: 9px; vertical-align: top; }
        tbody tr:nth-child(even) td { background: #fff8f2; }
        .num { text-align: right; white-space: nowrap; }
        .summary-table { width: 100%; border-collapse: collapse; margin-top: 18px; }
        .summary-table td.summary-left,
        .summary-table td.summary-right { border: 0; padding: 0; vertical-align: top; background: transparent !important; }
        .summary-table td.summary-left { width: 55%; padding-right: 28px; }
        .summary-right { width: 45%; }
        .account-details { width: 70%; border-left: 4px solid #ff5a00; background: #fff8f2; padding: 10px 12px; color: #111111; font-size: 11px; line-height: 1.45; }
        .account-details .account-intro { color: #667085; margin-bottom: 6px; }
        .account-details strong { display: block; font-size: 12px; margin-bottom: 2px; }
        .totals { width: 100%; margin: 0; }
        .totals td { border: 0; padding: 5px 0; }
        .totals tr:last-child td { color: #ff5a00; font-weight: bold; }
        .total-row td { background: #111111; color: #ffffff; font-size: 15px; font-weight: bold; border-top: 2px solid #ff5a00; padding: 9px 7px; }
        .footer { margin-top: 40px; color: #667085; font-size: 11px; border-top: 2px solid #ffd400; padding-top: 10px; }
    </style>
</head>
<body>
    @php
        $isDutrunWave = $invoice->template === 'dutrunwave';
        $logoPath = public_path($isDutrunWave ? 'dutrun-wave-logo.png' : 'dutrun-logo.webp');
        if (! file_exists($logoPath)) {
            $logoPath = public_path('dutrun-logo.png');
        }
        $logoMime = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION)) === 'webp' ? 'image/webp' : 'image/png';
        $logoSrc = file_exists($logoPath) ? "data:{$logoMime};base64," . base64_encode(file_get_contents($logoPath)) : null;
        $customerDisplayName = $invoice->customer->company_name ?: $invoice->customer->name;
    @endphp

    <div class="top">
        <div class="brand">
            @if($logoSrc)
                <img class="brand-mark" src="{{ $logoSrc }}" alt="Dutrun Prints">
            @else
                <h1 style="margin: 0; font-size: 28px; color: #ff5a00;">Dutrun Prints</h1>
            @endif
            @if($isDutrunWave)
                <div class="muted">Design, Branding & Printing Operations</div>
            @endif
        </div>
        <div class="meta">
            <h2>INVOICE</h2>
            <div><strong>{{ $invoice->invoice_no }}</strong></div>
            <div>Date: {{ optional($invoice->invoice_date)->format('Y-m-d') }}</div>
            @if($invoice->due_date)<div>Due: {{ $invoice->due_date->format('Y-m-d') }}</div>@endif
        </div>
    </div>

    <div class="box">
        <h2>Bill To</h2>
        <div><strong>{{ $customerDisplayName }}</strong></div>
        @if($invoice->customer->email)<div>{{ $invoice->customer->email }}</div>@endif
        @if($invoice->customer->phone)<div>{{ $invoice->customer->phone }}</div>@endif
        @if($invoice->customer->address)<div>{{ $invoice->customer->address }}</div>@endif
    </div>

    <table>
        <thead>
            <tr>
                <th>Description</th>
                <th class="num">Qty</th>
                <th class="num">Unit Price</th>
                <th class="num">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $item)
                <tr>
                    <td>{!! nl2br(e($item->description)) !!}</td>
                    <td class="num">{{ number_format((float) $item->qty, 2) }}</td>
                    <td class="num">NGN {{ number_format((float) $item->unit_price, 2) }}</td>
                    <td class="num">NGN {{ number_format((float) $item->amount, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @php
        $vatRate = (float) $invoice->tax;
        $vatAmount = round(((float) $invoice->subtotal) * $vatRate / 100, 2);
    @endphp

    <table class="summary-table">
        <tr>
            <td class="summary-left">
                @if(! $isDutrunWave)
                    <div class="account-details">
                        <div class="account-intro">Kindly find the account details below</div>
                        <strong>DUTRUN PRINTS</strong>
                        <div>1309196829</div>
                        <div>Providus Bank</div>
                    </div>
                @endif
            </td>
            <td class="summary-right">
                <table class="totals">
                    <tr><td>Subtotal</td><td class="num">NGN {{ number_format((float) $invoice->subtotal, 2) }}</td></tr>
                    <tr><td>VAT ({{ number_format($vatRate, 2) }}%)</td><td class="num">NGN {{ number_format($vatAmount, 2) }}</td></tr>
                    <tr><td>Discount</td><td class="num">NGN {{ number_format((float) $invoice->discount, 2) }}</td></tr>
                    <tr><td>Shipping</td><td class="num">NGN {{ number_format((float) $invoice->shipping, 2) }}</td></tr>
                    <tr class="total-row"><td>Total</td><td class="num">NGN {{ number_format((float) $invoice->total, 2) }}</td></tr>
                    <tr><td>Received</td><td class="num">NGN {{ number_format((float) $invoice->received, 2) }}</td></tr>
                    <tr><td>Balance</td><td class="num">NGN {{ number_format((float) $invoice->balance, 2) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    @if($invoice->notes)
        <div class="box">
            <h2>Notes</h2>
            <div>{!! nl2br(e($invoice->notes)) !!}</div>
        </div>
    @endif

    <div class="footer">Generated by Dutrun Operations System.</div>
</body>
</html>
