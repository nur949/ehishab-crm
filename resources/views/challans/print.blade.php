<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Challan | {{ setting('site_name', config('app.name')) }}</title>
    <link rel="icon" type="image/png" href="{{ favicon_url() }}">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/app/app.css') }}?v={{ filemtime(public_path('assets/app/app.css')) }}">
</head>
<body class="invoice-page">
@php
    $company = setting('site_name', config('app.name'));
    $note = $challan?->note ?? setting('challan_note');
@endphp
<div class="invoice-tools">
    <a href="{{ route('challans.index') }}">Back to challans</a>
    <button type="button" data-print>Print</button>
</div>
{{-- Devices and the note only: nothing about the client and no price goes to a supplier. --}}
<main class="invoice">
    <header class="invoice-head">
        <div>
            <img src="{{ logo_url() }}" alt="{{ $company }}" class="invoice-logo">
            <div class="invoice-muted">{{ setting('company_address') }}@if (setting('company_phone')) · {{ setting('company_phone') }}@endif</div>
        </div>
        <div class="invoice-title">
            <h1>Challan</h1>
            @if ($challan)<div>No. C-{{ str_pad((string) $challan->id, 5, '0', STR_PAD_LEFT) }}</div>@endif
            <div class="invoice-muted">Date {{ ($challan?->created_at ?? now())->format('d M Y') }}</div>
        </div>
    </header>

    @if ($challan?->supplier)
        <section class="invoice-to">
            <div class="invoice-label">To</div>
            <div class="invoice-strong">{{ $challan->supplier->name }}</div>
            @if ($challan->supplier->phone)<div>{{ $challan->supplier->phone }}</div>@endif
        </section>
    @endif

    <table class="invoice-table">
        <thead><tr><th style="width:3rem">#</th><th>Device</th><th class="num">Qty</th></tr></thead>
        <tbody>
        @foreach ($deal->items as $item)
            <tr><td>{{ $loop->iteration }}</td><td>{{ $item->name }}</td><td class="num">{{ $item->quantity }}</td></tr>
        @endforeach
        </tbody>
    </table>
    <dl class="invoice-sums">
        <div class="is-total"><dt>Total qty</dt><dd>{{ $deal->items->sum('quantity') }}</dd></div>
    </dl>

    @if ($note)
        <div class="invoice-label">Note</div>
        <p class="invoice-note">{{ $note }}</p>
    @endif

    <div class="challan-sign">
        <div><span></span>Sent by</div>
        <div><span></span>Received by</div>
    </div>
    <footer class="invoice-foot">{{ $company }}. Printed {{ dhaka_time(now()) }}.</footer>
</main>
<script nonce="{{ $cspNonce ?? '' }}">document.querySelector('[data-print]').addEventListener('click', function () { window.print(); });</script>
</body>
</html>
