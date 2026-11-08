@extends('layouts.app')
@section('title', 'Clients')

@section('content')
<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" class="d-flex flex-wrap gap-2">
            <div class="input-icon flex-fill" style="max-width:420px">
                <span class="input-icon-addon">{!! icon('search') !!}</span>
                <input type="search" class="form-control" id="q" name="q" value="{{ request('q') }}" data-live autocomplete="off" placeholder="Name, shop, address or phone" aria-label="Search clients">
            </div>
            <button class="btn btn-outline-secondary">Search</button>
            @if (request('q'))<a href="{{ route('customers.index') }}" class="btn btn-link px-1">Clear</a>@endif
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-hover table-cards">
            <thead><tr><th>Client</th><th>Address</th><th class="num">Sales</th><th class="num">Value</th><th>Last sale</th></tr></thead>
            <tbody>
            @forelse ($customers as $customer)
                <tr>
                    <td style="min-width:200px" class="td-full"><a href="{{ route('customers.show', $customer) }}" class="row-link d-block">@include('partials.client-cell', ['customer' => $customer])</a></td>
                    <td class="cell-sub td-full" style="min-width:200px;max-width:320px">{{ \Illuminate\Support\Str::limit($customer->address, 80) }}</td>
                    <td class="num" data-label="Sales">{{ $customer->deals_count }}</td>
                    <td class="num" data-label="Value">{{ money($customer->revenue ?? 0) }}</td>
                    <td class="text-nowrap text-secondary" data-label="Last sale">{{ $customer->last_sale ? \Illuminate\Support\Carbon::parse($customer->last_sale)->format('d M Y') : '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-cell"><div class="empty">{!! icon('store') !!}<div>No clients found.</div></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($customers->hasPages())
        <div class="card-footer d-flex"><div class="ms-auto">{{ $customers->onEachSide(1)->links() }}</div></div>
    @endif
</div>
@endsection
