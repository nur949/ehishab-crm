@extends('layouts.app')
@section('title', 'Sales')
@section('pretitle', $installedIn ? 'Installed in '.$installedIn->label() : ($period ? $period->label() : 'All months'))
@section('actions')
    <a href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null]) }}" class="btn btn-outline-secondary" data-no-ajax>{!! icon('download') !!} Export CSV</a>
    @can('create', \App\Models\Deal::class)
        <a href="{{ route('deals.create') }}" class="btn btn-primary hide-sm">{!! icon('plus') !!} New sale</a>
    @endcan
@endsection

@section('content')
@php
    // One Pending: the status. Every sale not installed yet stays reachable as ?status=open from other pages.
    $tabs = ['' => 'All'] + collect(\App\Enums\DealStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all();
    $tabCount = fn ($value) => match ($value) {
        '' => $statusCounts->sum(),
        'open' => $statusCounts->only(array_map(fn ($s) => $s->value, \App\Enums\DealStatus::open()))->sum(),
        default => (int) ($statusCounts[$value] ?? 0),
    };
@endphp
<div x-data="salesBoard">
<div class="card">
    <div class="card-body border-bottom" x-data="filterPanel">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label class="form-label small text-secondary mb-1" for="q">Search</label>
                <div class="d-flex gap-2">
                    <div class="input-icon flex-fill">
                        <span class="input-icon-addon">{!! icon('search') !!}</span>
                        <input type="search" class="form-control" id="q" name="q" value="{{ request('q') }}" data-live autocomplete="off" placeholder="Name, shop, phone or S-00012">
                    </div>
                    <button type="button" class="btn btn-outline-secondary filters-toggle" @click="toggle" aria-controls="sale-filters">{!! icon('sliders') !!} <span x-text="toggleLabel">Filters</span></button>
                </div>
            </div>
            <div class="col-12 col-md-auto row g-2 m-0 p-0 filters-body flex-fill align-items-end" id="sale-filters" :class="panelClass">
            @include('partials.period-fields', ['period' => $period, 'label' => 'Month of sale'])
            @if ($sellers)
                <div class="col-6 col-md-3">
                    <label class="form-label small text-secondary mb-1" for="seller">Sold by</label>
                    <select class="form-select" id="seller" name="seller" data-autosubmit>
                        <option value="">Everyone</option>
                        @foreach ($sellers as $id => $name)<option value="{{ $id }}" @selected(request('seller') == $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                @if ($engineers)
                <div class="col-6 col-md-3">
                    <label class="form-label small text-secondary mb-1" for="engineer">Engineer</label>
                    <select class="form-select" id="engineer" name="engineer" data-autosubmit>
                        <option value="">Everyone</option>
                        @foreach ($engineers as $id => $name)<option value="{{ $id }}" @selected(request('engineer') == $id)>{{ $name }}</option>@endforeach
                    </select>
                </div>
                @endif
            @endif
            <input type="hidden" name="status" value="{{ request('status') }}">
            @if ($installedIn)<input type="hidden" name="installed" value="{{ $installedIn->key() }}">@endif
            <div class="col-6 col-md-auto d-flex gap-2">
                <button class="btn btn-outline-secondary">Apply</button>
                @if (request()->hasAny(['q', 'month', 'from', 'to', 'seller', 'engineer', 'status', 'due', 'installed']))
                    <a href="{{ route('deals.index') }}" class="btn btn-link px-1">Clear</a>
                @endif
            </div>
            </div>
        </form>
        @if (request('status') === 'open')
            <p class="filter-note mt-3 mb-0">Showing every sale not installed yet: pending, scheduled, installing and on hold. <a href="{{ request()->fullUrlWithQuery(['status' => null, 'page' => null]) }}">Show all sales</a></p>
        @endif
        <div class="seg mt-3">
            @foreach ($tabs as $value => $label)
                <a href="{{ request()->fullUrlWithQuery(['status' => $value ?: null, 'page' => null]) }}" class="{{ (string) request('status') === (string) $value ? 'active' : '' }}">{{ $label }} <span class="count">{{ $tabCount($value) }}</span></a>
            @endforeach
            <a href="{{ request()->fullUrlWithQuery(['due' => request('due') ? null : 1, 'page' => null]) }}" class="{{ request('due') ? 'active' : '' }}">With due</a>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-vcenter card-table table-hover table-cards sales-table">
            <thead>
            <tr>
                <th>Sale</th>
                <th>Client</th>
                <th class="col-place">Location</th>
                <th class="col-seller">Sold by</th>
                <th class="num">Total</th>
                <th class="num col-due">Due</th>
                <th>Install</th>
                <th>Status</th>
                <th class="w-1"><span class="visually-hidden">Actions</span></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($deals as $deal)
                @include('deals.row', ['deal' => $deal])
            @empty
                <tr><td colspan="9" class="empty-cell"><div class="empty">{!! icon('receipt') !!}<div>No sales match these filters.</div></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($totals['sales'])
        <dl class="sales-totals">
            <div>
                <dt>Sales</dt><dd>{{ number_format($totals['sales']) }}</dd>
                @if ($totals['cancelled'])<div class="sub">{{ $totals['cancelled'] }} cancelled, not in the money</div>@endif
            </div>
            <div><dt>Total value</dt><dd>{{ money($totals['value']) }}</dd></div>
            <div><dt>Paid</dt><dd>{{ money($totals['paid']) }}</dd></div>
            <div><dt>Due</dt><dd class="{{ $totals['due'] > 0 ? 'text-danger' : '' }}">{{ money($totals['due']) }}</dd></div>
        </dl>
    @endif
    @if ($deals->hasPages())
        <div class="card-footer d-flex flex-wrap gap-2 align-items-center">
            <p class="m-0 text-secondary small">{{ $deals->firstItem() }} to {{ $deals->lastItem() }} of {{ $deals->total() }}</p>
            <div class="ms-auto">{{ $deals->onEachSide(1)->links() }}</div>
        </div>
    @endif
</div>
@include('deals.partials.sale-modals', ['engineers' => $assignOptions])
</div>
@endsection
