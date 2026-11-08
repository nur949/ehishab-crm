<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Invoice {{ $deal->reference }} | {{ setting('site_name', config('app.name')) }}</title>
    <link rel="icon" type="image/png" href="{{ favicon_url() }}">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/app/app.css') }}?v={{ filemtime(public_path('assets/app/app.css')) }}">
</head>
<body class="invoice-page">
@php
    $c = $deal->customer;
    $company = setting('site_name', config('app.name'));
@endphp
<div class="invoice-tools">
    <a href="{{ route('deals.show', $deal) }}">Back to the sale</a>
    <button type="button" data-print>Print</button>
</div>
<main class="invoice">
    <header class="invoice-head">
        <div>
            <img src="{{ logo_url() }}" alt="{{ $company }}" class="invoice-logo">
            <div class="invoice-muted">{{ setting('company_address') }}@if (setting('company_phone')) · {{ setting('company_phone') }}@endif</div>
        </div>
        <div class="invoice-title">
            <h1>Invoice</h1>
            <div>{{ $deal->reference }}</div>
            <div class="invoice-muted">Sale date {{ $deal->sale_date->format('d M Y') }}</div>
        </div>
    </header>

    <section class="invoice-to">
        <div class="invoice-label">Bill to</div>
        <div class="invoice-strong">{{ $c->display_name }}</div>
        @if ($c->business_name && $c->owner_name)<div>{{ $c->owner_name }}</div>@endif
        <div>{{ $c->phone }}</div>
        @if ($c->address || $c->district)<div>{{ collect([$c->address, $c->district])->filter()->implode(', ') }}</div>@endif
    </section>

    <table class="invoice-table">
        <thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Price</th><th class="num">Amount</th></tr></thead>
        <tbody>
            <tr><td>eHishab software{{ $deal->branches > 1 ? ', '.$deal->branches.' branches' : '' }}</td><td class="num">1</td><td class="num">{{ money($deal->software_price) }}</td><td class="num">{{ money($deal->software_price) }}</td></tr>
            @foreach ($deal->items as $item)
                <tr><td>{{ $item->name }}</td><td class="num">{{ $item->quantity }}</td><td class="num">{{ money($item->unit_price) }}</td><td class="num">{{ money($item->line_total) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <dl class="invoice-sums">
        @if ((float) $deal->discount > 0)<div><dt>Discount</dt><dd>- {{ money($deal->discount) }}</dd></div>@endif
        <div class="is-total"><dt>Total</dt><dd>{{ money($deal->total) }}</dd></div>
        <div><dt>Paid</dt><dd>{{ money($deal->paid_total) }}</dd></div>
        <div class="is-due"><dt>Due</dt><dd>{{ money($deal->due) }}</dd></div>
    </dl>

    @if ($payments->isNotEmpty())
        <h2 class="invoice-label">Payments received</h2>
        <table class="invoice-table">
            <thead><tr><th>Date</th><th>Type</th><th>Method</th><th class="num">Amount</th></tr></thead>
            <tbody>
            @foreach ($payments as $p)
                <tr><td>{{ $p->paid_on->format('d M Y') }}</td><td>{{ $p->type->label() }}</td><td>{{ $p->method->label() }}@if ($p->reference) · {{ $p->reference }}@endif</td><td class="num">{{ money($p->amount) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @if ((float) $deal->maintenance_fee > 0)
        <p class="invoice-muted">Maintenance charge: {{ money($deal->maintenance_fee) }} {{ strtolower($deal->billing_cycle->label()) }}.</p>
    @endif
    <footer class="invoice-foot">Thank you for choosing {{ $company }}. Printed {{ dhaka_time(now()) }}.</footer>
</main>
<script nonce="{{ $cspNonce ?? '' }}">document.querySelector('[data-print]').addEventListener('click', function () { window.print(); });</script>
</body>
</html>
