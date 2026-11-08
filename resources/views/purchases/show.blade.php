@extends('layouts.app')
@section('title', 'Purchase '.$purchase->reference)
@section('pretitle', $purchase->supplier->name)
@section('actions')
    <a href="{{ route('purchases.edit', $purchase) }}" class="btn btn-outline-secondary">{!! icon('file-text') !!} Edit</a>
    @if ($purchase->payments->isEmpty())
        <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('purchases.destroy', $purchase) }}" data-confirm="Delete purchase {{ $purchase->reference }}?" data-confirm-label="Delete purchase">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-outline-danger">{!! icon('trash') !!} Delete</button>
        </form>
    @endif
@endsection

@section('content')
@php
    $deal = $purchase->deal;
    $now = $purchase->payableNow();
    $methods = \App\Enums\PaymentMethod::options();
@endphp
<div class="row row-cards">
    <div class="col-lg-7">
        <div class="card mb-3">
            <dl class="purchase-sums">
                <div><dt>Total</dt><dd>{{ money($purchase->total) }}</dd></div>
                <div><dt>Paid</dt><dd>{{ money($purchase->paid_total) }}</dd></div>
                <div class="{{ $now ? 'is-owed' : '' }}"><dt>Owed</dt><dd>{{ $purchase->due > 0 ? money($purchase->due) : 'Paid' }}</dd></div>
            </dl>
            <div class="card-body">
                <dl class="purchase-facts">
                    <div><dt>Supplier</dt><dd>{{ $purchase->supplier->name }}@if ($purchase->supplier->phone) · <a href="tel:{{ $purchase->supplier->phone }}">{{ $purchase->supplier->phone }}</a>@endif</dd></div>
                    <div><dt>Bought on</dt><dd>{{ day($purchase->purchased_on) }}@if ($purchase->invoice_no) · invoice {{ $purchase->invoice_no }}@endif</dd></div>
                    <div>
                        <dt>For</dt>
                        <dd>
                            @if ($deal)
                                @if ($deal->trashed()){{ $deal->reference }} (sale deleted)
                                @else<a href="{{ route('deals.show', $deal) }}">{{ $deal->reference }} · {{ $deal->customer?->display_name }}</a> · {{ $deal->status->label() }}@endif
                            @else
                                Manual purchase
                            @endif
                        </dd>
                    </div>
                    <div><dt>When to pay</dt><dd>
                        @if ($now === null) Fully paid.
                        @elseif ($now && $deal?->status === \App\Enums\DealStatus::Cancelled) The sale was cancelled. Pay, or return the devices and edit the purchase.
                        @elseif ($now && $deal) The install is done. Pay now.
                        @elseif ($now) Owed now.
                        @else After the install is done. @endif
                    </dd></div>
                    @if ($purchase->note)<div><dt>Note</dt><dd>{{ $purchase->note }}</dd></div>@endif
                </dl>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table table-cards">
                    <thead><tr><th>Device</th><th class="num">Qty</th><th class="num">Price for one</th><th class="num">Amount</th></tr></thead>
                    <tbody>
                    @foreach ($purchase->items as $item)
                        <tr>
                            <td class="td-full fw-medium">{{ $item->name }}</td>
                            <td class="num" data-label="Qty">{{ $item->quantity }}</td>
                            <td class="num" data-label="Price for one">{{ money($item->unit_cost) }}</td>
                            <td class="num fw-semibold" data-label="Amount">{{ money($item->line_total) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($deal && ! $deal->trashed() && (float) $deal->hardware_total > 0)
                @php $margin = (float) $deal->hardware_total - (float) $purchase->total; @endphp
                <div class="card-body border-top small">
                    Sold to the client for {{ money($deal->hardware_total) }}, bought for {{ money($purchase->total) }}:
                    <strong class="{{ $margin < 0 ? 'text-danger' : '' }}">{{ $margin < 0 ? 'loss' : 'margin' }} {{ money(abs($margin)) }}</strong> on devices.
                </div>
            @endif
        </div>
    </div>

    <div class="col-lg-5">
        @if ($purchase->due > 0)
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Pay {{ $purchase->supplier->name }}</h3></div>
                <div class="card-body">
                    <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('purchases.pay', $purchase) }}" class="row g-3">
                        @csrf
                        <div class="col-6">
                            <label class="form-label" for="amount">Amount</label>
                            <input type="number" class="form-control" id="amount" name="amount" value="{{ (float) $purchase->due }}" min="1" max="{{ (float) $purchase->due }}" step="1" inputmode="numeric" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="paid_on">Paid on</label>
                            <input type="date" class="form-control" id="paid_on" name="paid_on" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="method">Method</label>
                            <select class="form-select" id="method" name="method">
                                @foreach ($methods as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="reference">Transaction ID</label>
                            <input class="form-control" id="reference" name="reference" maxlength="100" placeholder="bKash TrxID">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="pay_note">Note</label>
                            <input class="form-control" id="pay_note" name="note" maxlength="255">
                        </div>
                        <div class="col-12"><button type="submit" class="btn btn-primary w-100 justify-content-center">Save payment</button></div>
                    </form>
                </div>
            </div>
        @endif

        <div class="card">
            <div class="card-header"><h3 class="card-title">Payments</h3><span class="ms-auto small text-secondary">{{ $purchase->payments->count() }}</span></div>
            @forelse ($purchase->payments->sortByDesc('paid_on') as $pay)
                <div class="list-row">
                    <div class="grow">
                        <div class="title">{{ money($pay->amount) }} <span class="text-secondary fw-normal">· {{ $pay->method->label() }}</span></div>
                        <div class="sub">{{ day($pay->paid_on) }}@if ($pay->reference) · {{ $pay->reference }}@endif · {{ $pay->payer?->name ?? '-' }}</div>
                        @if ($pay->note)<div class="sub">{{ $pay->note }}</div>@endif
                    </div>
                    <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('purchases.payments.destroy', $pay) }}" data-confirm="Remove this payment of {{ money($pay->amount) }}?" data-confirm-label="Remove payment">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger btn-icon" aria-label="Remove payment">{!! icon('trash') !!}</button>
                    </form>
                </div>
            @empty
                <div class="empty">{!! icon('wallet') !!}<div>Nothing paid yet.</div></div>
            @endforelse
        </div>
        <p class="small text-secondary mt-3">Recorded by {{ $purchase->creator?->name ?? '-' }} on {{ dhaka_time($purchase->created_at) }}.</p>
    </div>
</div>
@endsection
