@extends('layouts.app')
@section('title', $customer->display_name)
@section('pretitle', 'Client')
@section('actions')
    @can('update', $customer)
        <a href="{{ route('customers.edit', $customer) }}" class="btn btn-outline-secondary">{!! icon('file-text') !!} Edit client</a>
    @endcan
@endsection

@section('content')
<div class="row row-cards">
    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-body">
                <dl class="facts" style="grid-template-columns:minmax(0,1fr)">
                    <div><dt>Owner</dt><dd>{{ $customer->owner_name ?: '-' }}</dd></div>
                    <div><dt>Phone</dt><dd>
                        @foreach ($customer->phones as $phone)
                            <a href="tel:{{ $phone }}" class="phone-link">{!! icon('phone') !!} {{ $phone }}</a>@if (! $loop->last)<br>@endif
                        @endforeach
                    </dd></div>
                    @if ($customer->emergency_contact)<div><dt>Emergency contact</dt><dd>{{ $customer->emergency_contact }}</dd></div>@endif
                    @if ($customer->email)<div><dt>Email</dt><dd><a href="mailto:{{ $customer->email }}">{{ $customer->email }}</a></dd></div>@endif
                    <div><dt>Address</dt><dd>{{ $customer->address ?: '-' }}@if ($customer->district), {{ $customer->district }}@endif</dd></div>
                    @if ($customer->business_type)<div><dt>Business type</dt><dd>{{ $customer->business_type }}</dd></div>@endif
                    @if ($customer->website)<div><dt>Website</dt><dd><a href="{{ $customer->website }}" target="_blank" rel="noopener nofollow">{{ $customer->website }}</a></dd></div>@endif
                </dl>
                @if ($customer->notes)
                    <div class="small text-secondary mt-3" style="white-space:pre-line">{{ $customer->notes }}</div>
                @endif
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3 class="card-title">Papers</h3></div>
            <div class="card-body">
                <ul class="checklist">
                    @foreach ($customer->requirements() as $label => $done)
                        <li><span class="{{ $done ? 'yes' : 'no' }}">{!! icon($done ? 'check-circle' : 'circle') !!}</span> {{ $label }}</li>
                    @endforeach
                </ul>
                <div class="d-flex gap-2 mt-3">
                    @if ($customer->logo_path)<a href="{{ route('customers.file', [$customer, 'logo']) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">Open logo</a>@endif
                    @if ($customer->card_path)<a href="{{ route('customers.file', [$customer, 'card']) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">Open visiting card</a>@endif
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Sales</h3></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table table-cards">
                    <thead><tr><th>Sale</th><th>Devices</th><th class="num">Total</th><th class="num">Due</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($deals as $deal)
                        <tr>
                            <td class="text-nowrap" data-label="Sale"><a href="{{ route('deals.show', $deal) }}" class="cell-main row-link">{{ $deal->reference }}</a><div class="cell-sub">{{ day($deal->sale_date) }} · {{ $deal->seller?->name }}</div></td>
                            <td class="cell-sub td-full" style="min-width:160px" data-label="Devices">{{ $deal->items->pluck('name')->implode(', ') ?: 'Software only' }}</td>
                            <td class="num" data-label="Total">{{ money($deal->total) }}</td>
                            <td class="num" data-label="Due">{{ $deal->due > 0 ? money($deal->due) : '-' }}</td>
                            <td class="td-end" data-label="Status">{!! $deal->statusChip() !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-secondary">No sales you can see.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
