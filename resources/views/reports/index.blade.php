@extends('layouts.app')
@section('title', 'Reports')
@section('pretitle', $period->label())
@section('actions')
    @include('partials.month-switch')
    <a href="{{ route('deals.index', [...$period->query(), 'export' => 'csv']) }}" class="btn btn-outline-secondary" data-no-ajax>{!! icon('download') !!} {{ $period->name() }} sales CSV</a>@endsection

@section('content')
@include('partials.month-cards')
@php $installs = auth()->user()->runsInstalls(); @endphp
<div class="row row-cards">
    <div class="{{ $installs ? 'col-lg-7' : 'col-12' }}">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Sales by person</h3></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table table-cards cols-3">
                    <thead><tr><th>Sold by</th><th class="num">Sales</th><th class="num">Of these, installed</th><th class="num">Cancelled</th><th class="num">Value</th><th class="num">Paid on these sales</th></tr></thead>
                    <tbody>
                    @forelse ($bySeller as $row)
                        <tr>
                            <td class="td-full fw-medium">@if ($row->sold_by)<a href="{{ route('sellers.show', ['user' => $row->sold_by, ...$period->query()]) }}" class="row-link">{{ $row->name }}</a>@else{{ $row->name }}@endif</td>
                            <td class="num" data-label="Sales">{{ $row->sales }}</td>
                            <td class="num" data-label="Installed">{{ $row->installed }}</td>
                            <td class="num" data-label="Cancelled">{{ $row->cancelled }}</td>
                            <td class="num" data-label="Value">{{ money($row->revenue) }}</td>
                            <td class="num" data-label="Collected">{{ money($row->paid) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-secondary">No sales in {{ $period->label() }}.</td></tr>
                    @endforelse
                    </tbody>
                    @if ($bySeller->count() > 1)
                        <tfoot><tr class="fw-semibold">
                            <td class="td-full">Total</td><td class="num" data-label="Sales">{{ $bySeller->sum('sales') }}</td><td class="num" data-label="Installed">{{ $bySeller->sum('installed') }}</td><td class="num" data-label="Cancelled">{{ $bySeller->sum('cancelled') }}</td>
                            <td class="num" data-label="Value">{{ money($bySeller->sum('revenue')) }}</td><td class="num" data-label="Collected">{{ money($bySeller->sum('paid')) }}</td>
                        </tr></tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>
    @if ($installs)
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Installs by engineer</h3></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table table-cards cols-3">
                    <thead><tr><th>Engineer</th><th class="num">Installs</th><th class="num">Sale value</th><th class="num">Install cost</th></tr></thead>
                    <tbody>
                    @forelse ($byEngineer as $row)
                        <tr><td class="td-full fw-medium">@if ($row->engineer_id)<a href="{{ route('engineers.show', ['user' => $row->engineer_id, ...$period->query()]) }}" class="row-link">{{ $row->name }}</a>@else{{ $row->name }}@endif</td><td class="num" data-label="Installs">{{ $row->installs }}</td><td class="num" data-label="Sale value">{{ money($row->value) }}</td><td class="num" data-label="Install cost">{{ money($row->cost) }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="text-secondary">No installs in {{ $period->label() }}.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif
    <div class="col-12">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Last 12 months</h3></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table table-cards cols-3">
                    <thead><tr><th>Month</th><th class="num">Sales</th><th class="num">Installed</th><th class="num">Pending</th><th class="num">On hold</th><th class="num">Cancelled</th><th class="num">Sale value</th><th class="num">Collected</th><th class="num">Due</th>@if ($installs)<th class="num">Install cost</th>@endif</tr></thead>
                    <tbody>
                    @foreach ($months as $row)
                        <tr class="{{ $row['key'] === $period->key() ? 'fw-semibold' : '' }}">
                            <td class="td-full"><a href="{{ route('reports', ['month' => $row['key']]) }}" class="row-link fw-medium">{{ $row['label'] }}</a></td>
                            <td class="num" data-label="Sales">{{ $row['sales'] }}</td>
                            <td class="num" data-label="Installed">{{ $row['installs'] }}</td>
                            <td class="num" data-label="Pending">{{ $row['pending'] }}</td>
                            <td class="num" data-label="On hold">{{ $row['on_hold'] }}</td>
                            <td class="num" data-label="Cancelled">{{ $row['cancelled'] }}</td>
                            <td class="num" data-label="Sale value">{{ money($row['revenue']) }}</td>
                            <td class="num" data-label="Collected">{{ money($row['collected']) }}</td>
                            <td class="num {{ $row['due'] > 0 ? 'text-danger' : '' }}" data-label="Due">{{ money($row['due']) }}</td>
                            @if ($installs)<td class="num" data-label="Install cost">{{ money($row['install_cost']) }}</td>@endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
