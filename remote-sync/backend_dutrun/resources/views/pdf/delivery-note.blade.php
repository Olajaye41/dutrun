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
        .signatures { display: table; width: 100%; margin-top: 70px; }
        .sig { display: table-cell; width: 50%; padding-right: 30px; }
        .line { border-top: 2px solid #ffd400; padding-top: 8px; color: #667085; }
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
            <div class="muted">Design, Branding & Printing Operations</div>
        </div>
        <div class="meta">
            <h2>DELIVERY NOTE</h2>
            <div><strong>{{ $invoice->delivery_no ?: 'DWD-'.$invoice->invoice_no }}</strong></div>
            <div>Invoice: {{ $invoice->invoice_no }}</div>
            @if($invoice->delivery_date)<div>Date: {{ $invoice->delivery_date->format('Y-m-d') }}</div>@endif
            @if($invoice->delivery_method)<div>Method: {{ $invoice->delivery_method }}</div>@endif
        </div>
    </div>

    <div class="box">
        <h2>Customer</h2>
        <div><strong>{{ $customerDisplayName }}</strong></div>
        @if($invoice->customer->phone)<div>{{ $invoice->customer->phone }}</div>@endif
        @if($invoice->customer->address)<div>{{ $invoice->customer->address }}</div>@endif
    </div>

    <table>
        <thead>
            <tr>
                <th>Description</th>
                <th class="num">Qty</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $item)
                <tr>
                    <td>{!! nl2br(e($item->description)) !!}</td>
                    <td class="num">{{ number_format((float) $item->qty, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="signatures">
        <div class="sig"><div class="line">Received By / Date</div></div>
        <div class="sig"><div class="line">Delivered By / Date</div></div>
    </div>
</body>
</html>
