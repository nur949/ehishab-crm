@extends('layouts.app')
@section('title', $supplier->name)
@section('pretitle', $supplier->is_active ? 'Supplier' : 'Supplier, not in use')
@section('actions')
    @if ($supplier->phone)
        <a href="tel:{{ $supplier->phone }}" class="btn btn-outline-secondary">{!! icon('phone') !!} {{ $supplier->phone }}</a>
        <a href="{{ whatsapp_url($supplier->phone) }}" class="btn btn-outline-secondary" target="_blank" rel="noopener">{!! icon('whatsapp') !!} WhatsApp</a>
    @endif
    <a href="{{ route('resource.edit', ['suppliers', $supplier->id]) }}" class="btn btn-outline-secondary">{!! icon('file-text') !!} Edit</a>
    <a href="{{ route('purchases.create', ['supplier' => $supplier->id]) }}" class="btn btn-primary">{!! icon('plus') !!} New purchase</a>
@endsection

@section('content')
@include('suppliers.partials.nav')
<div class="kpis mb-3" x-data="countUp">
    <x-kpi label="Pay now" :value="money($kpis['now'])" :count="$kpis['now']" money hint="Installs done and manual purchases" icon="alert" tone="maroon" />
    <x-kpi label="Total owed" :value="money($kpis['owed'])" :count="$kpis['owed']" money hint="With installs still to come" icon="coins" tone="orange" />
    <x-kpi label="Bought" :value="money($kpis['bought'])" :count="$kpis['bought']" money hint="All purchases" icon="truck" tone="blue" />
    <x-kpi label="Paid" :value="money($kpis['paid'])" :count="$kpis['paid']" money hint="All payments" icon="wallet" tone="green" />
</div>
@if ($supplier->address || $supplier->note)
    <p class="small text-secondary mb-3">{{ $supplier->address }}@if ($supplier->address && $supplier->note) · @endif{{ $supplier->note }}</p>
@endif

@php
    $tabs = ['due' => ['Due', $counts['due']], 'purchases' => ['All purchases', $counts['purchases']], 'payments' => ['Payments', $counts['payments']], 'challans' => ['Challans', $counts['challans']], 'devices' => ['Devices bought', null]];
@endphp
<div class="card">
    <div class="card-body border-bottom">
        <div class="seg">
            @foreach ($tabs as $key => [$label, $count])
                <a href="{{ route('suppliers.show', ['supplier' => $supplier, 'tab' => $key]) }}" class="{{ $tab === $key ? 'active' : '' }}">{{ $label }}@if ($count !== null) <span class="count">{{ $count }}</span>@endif</a>
            @endforeach
        </div>
    </div>

    @if ($purchases)
        @include('purchases.partials.table', ['purchases' => $purchases, 'emptyText' => $tab === 'due' ? 'Nothing is owed to '.$supplier->name.'.' : 'Nothing bought from '.$supplier->name.' yet.'])
    @elseif ($payments)
        <div class="table-responsive">
            <table class="table table-vcenter card-table table-cards">
                <thead><tr><th>Paid on</th><th>For</th><th>Method</th><th>Paid by</th><th class="num">Amount</th></tr></thead>
                <tbody>
                @forelse ($payments as $pay)
                    <tr>
                        <td class="text-nowrap mo-b" data-label="Paid on">{{ day($pay->paid_on) }}</td>
                        <td class="td-full mo-a"><a href="{{ route('purchases.show', $pay->supplier_purchase_id) }}" class="row-link cell-main">{{ $pay->purchase->reference }}</a><div class="cell-sub">{{ $pay->purchase->deal?->reference ?? 'Manual purchase' }}@if ($pay->reference) · {{ $pay->reference }}@endif</div></td>
                        <td class="text-nowrap" data-label="Method">{{ $pay->method->label() }}</td>
                        <td class="text-nowrap text-secondary" data-label="Paid by">{{ $pay->payer?->name ?? '-' }}</td>
                        <td class="num fw-semibold td-end" data-label="Amount">{{ money($pay->amount) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty-cell"><div class="empty">{!! icon('wallet') !!}<div>Nothing paid to {{ $supplier->name }} yet.</div></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($payments->hasPages())<div class="card-footer d-flex"><div class="ms-auto">{{ $payments->onEachSide(1)->links() }}</div></div>@endif
    @elseif ($challans)
        @forelse ($challans as $challan)
            <div class="list-row">
                <div class="grow">
                    @if ($challan->deal)
                        <a href="{{ route('deals.show', $challan->deal) }}" class="title row-link">{{ $challan->deal->customer?->display_name }}</a>
                    @endif
                    <div class="sub">{{ collect($challan->lines)->map(fn ($l) => $l['quantity'].' x '.$l['name'])->implode(', ') }}</div>
                    @if ($challan->note)<div class="review-quote small mt-1">{{ $challan->note }}</div>@endif
                    <div class="sub">{{ $challan->deal?->reference }} · {{ dhaka_time($challan->created_at) }}@if ($challan->sender) · {{ $challan->sender->name }}@endif</div>
                </div>
                <div class="text-end">
                    @if ($challan->received_at)
                        <span class="chip chip-ok">Device received</span>
                        <div class="sub mt-1">{{ $challan->received_at->format('d M') }}</div>
                    @else
                        <span class="chip chip-warn">Challan sent</span>
                    @endif
                </div>
            </div>
        @empty
            <div class="empty">{!! icon('send') !!}<div>No challan sent to {{ $supplier->name }} yet.</div></div>
        @endforelse
        @if ($challans->hasPages())<div class="card-footer d-flex"><div class="ms-auto">{{ $challans->onEachSide(1)->links() }}</div></div>@endif
    @else
        <div class="table-responsive">
            <table class="table table-vcenter card-table table-cards">
                <thead><tr><th>Device</th><th class="num">Qty bought</th><th class="num">Cost</th></tr></thead>
                <tbody>
                @forelse ($devices as $device)
                    <tr>
                        <td class="td-full fw-medium">{{ $device->name }}</td>
                        <td class="num" data-label="Qty bought">{{ number_format($device->qty) }}</td>
                        <td class="num" data-label="Cost">{{ money($device->cost) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="empty-cell"><div class="empty">{!! icon('printer') !!}<div>No device bought from {{ $supplier->name }} yet.</div></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
