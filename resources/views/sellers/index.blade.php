@extends('layouts.app')
@section('title', 'Sales team')
@section('pretitle', $period->label())
@section('actions')
    @include('partials.month-switch', ['period' => $period])
    @can('people')
        <a href="{{ route('users.index') }}" class="btn btn-outline-secondary">{!! icon('users') !!} Manage staff</a>
    @endcan
@endsection

@section('content')
@php
    $month = $period->name();
    $m = $period->query();
    $totals = collect(['sales', 'value', 'collected', 'installed', 'pending', 'scheduled', 'on_hold', 'cancelled', 'due'])
        ->mapWithKeys(fn ($key) => [$key => $team->sum($key) + ($noSeller->{$key} ?? 0)]);
@endphp
<div class="kpis mb-3" x-data="countUp">
    <x-kpi label="Total sales" :value="number_format($totals['sales'])" :count="$totals['sales']" :hint="$team->where('sales', '>', 0)->count().' people sold in '.$month" icon="receipt" tone="violet" :href="route('deals.index', $m)" />
    <x-kpi label="Total installed" :value="number_format($totals['installed'])" :count="$totals['installed']" :hint="'Installed in '.$month" icon="wrench" tone="aqua" :href="route('deals.index', ['installed' => $period->key()])" />
    <x-kpi label="Install pending" :value="number_format($totals['pending'])" :count="$totals['pending']" :hint="'Sold in '.$month.', no install yet'" icon="clock" tone="yellow" :href="route('deals.index', $m + ['status' => 'pending'])" />
    <x-kpi label="Scheduled" :value="number_format($totals['scheduled'])" :count="$totals['scheduled']" :hint="'Sold in '.$month.', date set'" icon="calendar" tone="blue" :href="route('deals.index', $m + ['status' => 'scheduled'])" />
    <x-kpi label="On hold" :value="number_format($totals['on_hold'])" :count="$totals['on_hold']" :hint="'Sold in '.$month" icon="pause" tone="orange" :href="route('deals.index', $m + ['status' => 'on_hold'])" />
    <x-kpi label="Sale value" :value="money($totals['value'])" :count="$totals['value']" money hint="Software and devices" icon="chart" tone="blue" :href="route('deals.index', $m)" />
    <x-kpi label="Collected" :value="money($totals['collected'])" :count="$totals['collected']" money :hint="'Received in '.$month" icon="wallet" tone="green" />
    <x-kpi label="Due" :value="money($totals['due'])" :count="$totals['due']" money :hint="'Still owed on '.$month.' sales'" icon="coins" tone="orange" :href="route('deals.index', $m + ['due' => 1])" />
</div>
@if ($olderOpen)
    <p class="small text-secondary mb-3">
        {{ $olderOpen }} {{ \Illuminate\Support\Str::plural('sale', $olderOpen) }} from before {{ $month }} still {{ $olderOpen === 1 ? 'waits' : 'wait' }} for install.
        <a href="{{ route('deals.index', ['status' => 'open']) }}">See every open sale</a>
    </p>
@endif

<div class="card">
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-cards">
            <thead>
            <tr>
                <th>Salesperson</th>
                <th class="num">Sales</th>
                <th class="num">Installed</th>
                <th class="num">Pending</th>
                <th class="num">Scheduled</th>
                <th class="num">On hold</th>
                <th class="num">Cancelled</th>
                <th class="num">Sale value</th>
                <th class="num">Collected</th>
                <th class="num">Due</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($team as $row)
                <tr class="{{ $row->user->is_active ? '' : 'text-secondary' }}">
                    <td style="min-width:190px" class="td-full">
                        <a href="{{ route('sellers.show', ['user' => $row->user, ...$period->query()]) }}" class="row-link d-flex align-items-center gap-2">
                            @if ($row->user->avatar)
                                <span class="avatar avatar-sm" style="background-image:url({{ media($row->user->avatar) }})"></span>
                            @else
                                <span class="avatar avatar-sm">{{ initials($row->user->name) }}</span>
                            @endif
                            <span class="min-w-0">
                                <span class="cell-main d-block">{{ $row->user->name }}</span>
                                <span class="cell-sub">{{ $row->user->designation ?: $row->user->role->label() }}</span>
                            </span>
                        </a>
                    </td>
                    <td class="num" data-label="Sales">{{ $row->sales }}</td>
                    <td class="num" data-label="Installed">{{ $row->installed }}</td>
                    <td class="num" data-label="Pending">{{ $row->pending }}</td>
                    <td class="num" data-label="Scheduled">{{ $row->scheduled }}</td>
                    <td class="num" data-label="On hold">{{ $row->on_hold }}</td>
                    <td class="num" data-label="Cancelled">{{ $row->cancelled }}</td>
                    <td class="num" data-label="Sale value">{{ money($row->value) }}</td>
                    <td class="num" data-label="Collected">{{ money($row->collected) }}</td>
                    <td class="num {{ $row->due > 0 ? 'text-danger' : '' }}" data-label="Due">{{ money($row->due) }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="empty-cell"><div class="empty">{!! icon('users') !!}<div>Nobody sold anything in {{ $month }}.</div></div></td></tr>
            @endforelse
            @if ($noSeller)
                <tr>
                    <td style="min-width:190px" class="td-full">
                        <span class="cell-main d-block">No seller set</span>
                        <span class="cell-sub">Pick the seller on the sale to count it here</span>
                    </td>
                    <td class="num" data-label="Sales">{{ $noSeller->sales }}</td>
                    <td class="num" data-label="Installed">{{ $noSeller->installed }}</td>
                    <td class="num" data-label="Pending">{{ $noSeller->pending }}</td>
                    <td class="num" data-label="Scheduled">{{ $noSeller->scheduled }}</td>
                    <td class="num" data-label="On hold">{{ $noSeller->on_hold }}</td>
                    <td class="num" data-label="Cancelled">{{ $noSeller->cancelled }}</td>
                    <td class="num" data-label="Sale value">{{ money($noSeller->value) }}</td>
                    <td class="num" data-label="Collected">{{ money($noSeller->collected) }}</td>
                    <td class="num {{ $noSeller->due > 0 ? 'text-danger' : '' }}" data-label="Due">{{ money($noSeller->due) }}</td>
                </tr>
            @endif
            </tbody>
            @if ($team->count() > 1)
                <tfoot><tr class="fw-semibold">
                    <td class="td-full">Total</td>
                    <td class="num" data-label="Sales">{{ $totals['sales'] }}</td>
                    <td class="num" data-label="Installed">{{ $totals['installed'] }}</td>
                    <td class="num" data-label="Pending">{{ $totals['pending'] }}</td>
                    <td class="num" data-label="Scheduled">{{ $totals['scheduled'] }}</td>
                    <td class="num" data-label="On hold">{{ $totals['on_hold'] }}</td>
                    <td class="num" data-label="Cancelled">{{ $totals['cancelled'] }}</td>
                    <td class="num" data-label="Sale value">{{ money($totals['value']) }}</td>
                    <td class="num" data-label="Collected">{{ money($totals['collected']) }}</td>
                    <td class="num" data-label="Due">{{ money($totals['due']) }}</td>
                </tr></tfoot>
            @endif
        </table>
    </div>
</div>
@endsection
