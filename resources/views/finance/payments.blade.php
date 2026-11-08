@extends('layouts.app')
@section('title', 'Payments')
@section('pretitle', $period->label())
@section('actions')
    @include('partials.month-switch')
    <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn btn-outline-secondary" data-no-ajax>{!! icon('download') !!} Export CSV</a>
@endsection

@section('content')
<div class="kpis mb-3" x-data="countUp">
    @foreach (\App\Enums\PaymentType::recordable() as $type)
        @php $sum = (float) ($totals[$type->value]->total ?? 0); @endphp
        <x-kpi :label="$type->label()" :value="money($sum)" :count="$sum" money :hint="(int) ($totals[$type->value]->n ?? 0).' payments'" icon="cash" :tone="['blue', 'aqua', 'violet'][$loop->index] ?? 'blue'" />
    @endforeach
    <x-kpi label="Total received" :value="money($totals->sum('total'))" :count="$totals->sum('total')" money icon="wallet" tone="green">
        @foreach ($byMethod as $method => $sum){{ \App\Enums\PaymentMethod::labelFor($method) }} {{ money($sum) }}@if (! $loop->last), @endif @endforeach
    </x-kpi>
</div>

<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" class="d-flex flex-wrap gap-2 filter-row">
            @foreach ($period->query() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <select class="form-select w-auto" name="type" data-autosubmit aria-label="Type">
                <option value="">All types</option>
                @foreach (collect(\App\Enums\PaymentType::recordable())->mapWithKeys(fn ($t) => [$t->value => $t->label()]) as $v => $l)<option value="{{ $v }}" @selected(request('type') === $v)>{{ $l }}</option>@endforeach
            </select>
            <select class="form-select w-auto" name="method" data-autosubmit aria-label="Method">
                <option value="">All methods</option>
                @foreach (\App\Enums\PaymentMethod::options() as $v => $l)<option value="{{ $v }}" @selected(request('method') === $v)>{{ $l }}</option>@endforeach
            </select>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-cards">
            <thead><tr><th>Date</th><th>Client</th><th>Type</th><th>Method</th><th>Received by</th><th class="num">Amount</th></tr></thead>
            <tbody>
            @forelse ($payments as $p)
                <tr>
                    <td class="text-nowrap mo-b" data-label="Date">{{ day($p->paid_on) }}</td>
                    <td style="min-width:180px" class="td-full mo-a">
                        <a href="{{ route('deals.show', $p->deal_id) }}" class="row-link cell-main">{{ $p->deal?->customer?->display_name }}</a>
                        <div class="cell-sub">{{ $p->deal?->reference }}@if ($p->reference) · {{ $p->reference }}@endif</div>
                    </td>
                    <td class="text-nowrap" data-label="Type">{{ $p->type->label() }}</td>
                    <td class="text-nowrap" data-label="Method">{{ $p->method->label() }}</td>
                    <td class="text-nowrap text-secondary" data-label="Received by">{{ $p->receiver?->name ?? '-' }}</td>
                    <td class="num td-end mo-b fw-semibold">{{ money($p->amount) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-cell"><div class="empty">{!! icon('wallet') !!}<div>No payments in {{ $period->label() }}.</div></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($payments->hasPages())
        <div class="card-footer d-flex"><div class="ms-auto">{{ $payments->onEachSide(1)->links() }}</div></div>
    @endif
</div>
@endsection
