@extends('layouts.app')
@section('title', 'Purchases')
@section('pretitle', 'Devices bought from suppliers')
@section('actions')
    <a href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null]) }}" class="btn btn-outline-secondary" data-no-ajax>{!! icon('download') !!} Export CSV</a>
    <a href="{{ route('purchases.create') }}" class="btn btn-primary">{!! icon('plus') !!} New purchase</a>
@endsection

@section('content')
@include('suppliers.partials.nav')
@php
    $tabs = [
        'pay' => ['Pay now', $counts['pay']],
        'waiting' => ['Waiting for install', $counts['waiting']],
        'paid' => ['Paid', null],
        'all' => ['All purchases', null],
    ];
    $month = now()->format('F');
@endphp
<div class="kpis mb-3" x-data="countUp">
    <x-kpi label="Pay now" :value="money($kpis['now'])" :count="$kpis['now']" money hint="Installs done and manual purchases" icon="alert" tone="maroon" :href="route('purchases.index', array_filter(['tab' => 'pay', 'supplier' => request('supplier')]))" />
    <x-kpi label="Waiting for install" :value="money($kpis['later'])" :count="$kpis['later']" money hint="Paid once the install is done" icon="clock" tone="yellow" :href="route('purchases.index', array_filter(['tab' => 'waiting', 'supplier' => request('supplier')]))" />
    <x-kpi :label="'Bought in '.$month" :value="money($kpis['bought'])" :count="$kpis['bought']" money hint="All purchases this month" icon="truck" tone="blue" />
    <x-kpi :label="'Paid in '.$month" :value="money($kpis['paid'])" :count="$kpis['paid']" money hint="Paid to suppliers this month" icon="wallet" tone="green" />
</div>

<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="{{ $tab }}">
                <div class="col-12 col-md-5">
                    <label class="form-label small text-secondary mb-1" for="q">Search</label>
                    <div class="input-icon">
                        <span class="input-icon-addon">{!! icon('search') !!}</span>
                        <input type="search" class="form-control" id="q" name="q" value="{{ request('q') }}" placeholder="P-00012, invoice, S-00450 or client">
                    </div>
                </div>
            <div class="col-8 col-md-4">
                <label class="form-label small text-secondary mb-1" for="supplier">Supplier</label>
                <select class="form-select" id="supplier" name="supplier" data-autosubmit>
                    <option value="">Every supplier</option>
                    @foreach ($suppliers as $id => $name)<option value="{{ $id }}" @selected(request('supplier') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="col-4 col-md-auto d-flex gap-2">
                <button class="btn btn-outline-secondary">Apply</button>
                @if (request()->hasAny(['q', 'supplier']))<a href="{{ route('purchases.index', ['tab' => $tab]) }}" class="btn btn-link px-1">Clear</a>@endif
            </div>
        </form>
        <div class="seg mt-3">
            @foreach ($tabs as $key => [$label, $count])
                <a href="{{ request()->fullUrlWithQuery(['tab' => $key, 'page' => null]) }}" class="{{ $tab === $key ? 'active' : '' }}">{{ $label }}@if ($count !== null) <span class="count">{{ $count }}</span>@endif</a>
            @endforeach
        </div>
    </div>

    @include('purchases.partials.table', ['purchases' => $purchases, 'emptyText' => match ($tab) { 'pay' => 'Nothing to pay right now.', 'waiting' => 'No package is waiting for its install.', 'paid' => 'No paid purchases yet.', default => 'No purchases yet.' }])
</div>
@endsection
