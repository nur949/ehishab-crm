@extends('layouts.app')
@section('title', 'Suppliers')
@section('pretitle', 'Who you buy devices from, and what you owe them')
@section('actions')
    @include('partials.month-switch')
    <a href="{{ route('purchases.create') }}" class="btn btn-outline-secondary">{!! icon('plus') !!} New purchase</a>
    <a href="{{ route('resource.create', 'suppliers') }}" class="btn btn-primary">{!! icon('plus') !!} Add supplier</a>
@endsection

@section('content')
@include('suppliers.partials.nav')
@php $month = $period->name(); @endphp
<div class="kpis mb-4" x-data="countUp">
    <x-kpi label="Pay now" :value="money($kpis['now'])" :count="$kpis['now']" money hint="Installs done and manual purchases" icon="alert" tone="maroon" :href="route('purchases.index')" />
    <x-kpi label="Waiting for install" :value="money($kpis['later'])" :count="$kpis['later']" money hint="Paid once the install is done" icon="clock" tone="yellow" :href="route('purchases.index', ['tab' => 'waiting'])" />
    <x-kpi :label="'Bought in '.$month" :value="money($kpis['bought'])" :count="$kpis['bought']" money hint="Every purchase that month" icon="truck" tone="blue" :href="route('purchases.index', ['tab' => 'all'])" />
    <x-kpi :label="'Paid in '.$month" :value="money($kpis['paid'])" :count="$kpis['paid']" money hint="Paid to suppliers that month" icon="wallet" tone="green" />
</div>

<div class="row row-cards">
    <div class="col-12">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Supplier by supplier</h3><span class="ms-auto small text-secondary">{{ $suppliers->count() }}</span></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table table-cards">
                    <thead><tr><th>Supplier</th><th>Phone</th><th class="num">Purchases</th><th class="num">Bought</th><th class="num">Paid</th><th class="num">Pay now</th><th class="num">Total owed</th></tr></thead>
                    <tbody>
                    @forelse ($suppliers as $s)
                        @php $owed = max(0, (float) $s->bought - (float) $s->paid); $now = (float) ($payNow[$s->id] ?? 0); @endphp
                        <tr class="{{ $s->is_active ? '' : 'text-secondary' }}">
                            <td class="td-full" style="min-width:190px">
                                <a href="{{ route('suppliers.show', $s) }}" class="row-link cell-main">{{ $s->name }}</a>
                                <div class="cell-sub">{{ $s->last_bought ? 'Last bought '.\Illuminate\Support\Carbon::parse($s->last_bought)->format('d M Y') : 'Nothing bought yet' }}@unless ($s->is_active) · not in use @endunless</div>
                            </td>
                            <td class="text-nowrap" data-label="Phone">
                                @if ($s->phone)<a href="tel:{{ $s->phone }}" class="phone-link">{!! icon('phone') !!} {{ $s->phone }}</a>@else<span class="text-danger">No phone</span>@endif
                            </td>
                            <td class="num" data-label="Purchases">{{ $s->purchases_count }}</td>
                            <td class="num" data-label="Bought">{{ money($s->bought ?? 0) }}</td>
                            <td class="num" data-label="Paid">{{ money($s->paid ?? 0) }}</td>
                            <td class="num fw-semibold {{ $now > 0 ? 'text-danger' : '' }}" data-label="Pay now">{{ money($now) }}</td>
                            <td class="num fw-semibold" data-label="Total owed">{{ money($owed) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="empty-cell"><div class="empty">{!! icon('truck') !!}<div>No supplier yet. <a href="{{ route('resource.create', 'suppliers') }}">Add the first one</a> with their WhatsApp number.</div></div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header"><h3 class="card-title">Oldest to pay</h3><a href="{{ route('purchases.index') }}" class="ms-auto small">All to pay</a></div>
            @forelse ($oldestOwed as $p)
                <div class="list-row">
                    <div class="grow">
                        <a href="{{ route('purchases.show', $p) }}" class="title row-link">{{ $p->supplier->name }}, {{ money($p->due) }}</a>
                        <div class="sub">{{ $p->reference }} · bought {{ $p->purchased_on->format('d M') }} · {{ $p->deal ? $p->deal->reference.' '.$p->deal->customer?->display_name : 'Manual purchase' }}</div>
                    </div>
                    <div class="text-end"><a href="{{ route('purchases.show', $p) }}" class="btn btn-sm btn-primary">Pay</a></div>
                </div>
            @empty
                <div class="empty">{!! icon('check-circle') !!}<div>Nothing to pay right now.</div></div>
            @endforelse
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><h3 class="card-title">Challan</h3></div>
            <div class="card-body">
                <div class="supplier-big">{{ $kpis['to_send'] }}</div>
                <p class="text-secondary">{{ \Illuminate\Support\Str::plural('install', $kpis['to_send']) }} with devices and no challan sent yet.</p>
                <p class="text-secondary"><a href="{{ route('challans.index', ['tab' => 'sent']) }}"><strong>{{ $kpis['waiting_devices'] }}</strong> sent, waiting for the devices</a></p>
                <a href="{{ route('challans.index') }}" class="btn btn-outline-secondary">{!! icon('send') !!} Open challans</a>
            </div>
        </div>
    </div>
</div>
@endsection
