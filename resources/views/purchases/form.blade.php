@extends('layouts.app')
@section('title', $purchase->exists ? 'Edit purchase '.$purchase->reference : 'New purchase')
@section('pretitle', 'Purchases')
@section('actions')
    <a href="{{ $purchase->exists ? route('purchases.show', $purchase) : route('purchases.index') }}" class="btn btn-outline-secondary">{!! icon('arrow-left') !!} Back</a>
@endsection

@section('content')
@php
    $rows = old('items', $items);
    $methods = \App\Enums\PaymentMethod::options();
@endphp
<form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ $purchase->exists ? route('purchases.update', $purchase) : route('purchases.store') }}" novalidate>
    @csrf
    @if ($purchase->exists) @method('PUT') @endif
    <div class="row row-cards purchase-form" x-data="purchaseForm">
        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Purchase</h3></div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label required" for="supplier_id">Supplier</label>
                            <select class="form-select" id="supplier_id" name="supplier_id" required>
                                <option value="">Pick a supplier</option>
                                @foreach ($suppliers as $id => $name)<option value="{{ $id }}" @selected(old('supplier_id', $purchase->supplier_id) == $id)>{{ $name }}</option>@endforeach
                            </select>
                            @if ($suppliers->isEmpty())
                                <div class="form-hint"><a href="{{ route('resource.create', 'suppliers') }}">Add a supplier first</a>.</div>
                            @endif
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required" for="purchased_on">Bought on</label>
                            <input type="date" class="form-control" id="purchased_on" name="purchased_on" value="{{ old('purchased_on', $purchase->purchased_on?->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label" for="deal_id">For which install</label>
                            <select class="form-select" id="deal_id" name="deal_id">
                                <option value="">Manual purchase, not for one sale</option>
                                @foreach ($deals as $id => $label)<option value="{{ $id }}" @selected(old('deal_id', $purchase->deal_id) == $id)>{{ $label }}</option>@endforeach
                            </select>
                            <div class="form-hint">A package bought for one install shows as owed once that install is done.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="invoice_no">Supplier invoice no.</label>
                            <input class="form-control" id="invoice_no" name="invoice_no" value="{{ old('invoice_no', $purchase->invoice_no) }}" maxlength="60">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="note">Note</label>
                            <input class="form-control" id="note" name="note" value="{{ old('note', $purchase->note) }}" maxlength="500" placeholder="Pay after install, as agreed">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title">Devices bought</h3></div>
                <div class="card-body">
                    <div class="purchase-line purchase-line-head" aria-hidden="true"><span>Device</span><span>Qty</span><span>Buying price</span><span></span></div>
                    <div data-line-rows>
                        @foreach ($rows as $i => $row)
                            @include('purchases.partials.line', ['i' => $i, 'row' => $row])
                        @endforeach
                    </div>
                    <template data-line-template>@include('purchases.partials.line', ['i' => '__i__', 'row' => []])</template>
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="addLine">{!! icon('plus') !!} Add device</button>
                        <div class="ms-auto claim-total">Total <strong x-text="totalText">Tk 0</strong></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            @unless ($purchase->exists)
                <div class="card mb-3">
                    <div class="card-header"><h3 class="card-title">Paid now</h3></div>
                    <div class="card-body">
                        <p class="form-hint mt-0 mb-3">Bought on due? Leave this empty and pay later from the purchase.</p>
                        <div class="row g-3">
                            <div class="col-6">
                                <label class="form-label" for="paid_now">Amount</label>
                                <input type="number" class="form-control" id="paid_now" name="paid_now" value="{{ old('paid_now') }}" min="0" step="1" inputmode="numeric" placeholder="Tk 0">
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="paid_method">Method</label>
                                <select class="form-select" id="paid_method" name="paid_method">
                                    @foreach ($methods as $v => $l)<option value="{{ $v }}" @selected(old('paid_method', 'cash') === $v)>{{ $l }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            @else
                <div class="card mb-3">
                    <div class="card-body small text-secondary">Paid so far {{ money($purchase->paid_total) }}. Payments are added and removed on the purchase page.</div>
                </div>
            @endunless
            <button type="submit" class="btn btn-primary w-100 justify-content-center">Save purchase</button>
        </div>
    </div>
</form>
@endsection
