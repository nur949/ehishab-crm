@extends('layouts.app')
@section('title', auth()->user()->is($seller) ? 'My sales' : $seller->name)
@section('pretitle', $seller->designation ?: $seller->role->label())
@section('actions')
    @include('partials.month-switch', ['period' => $period])
    @can('impersonate', $seller)
        <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('users.impersonate', $seller) }}" data-confirm="Sign in as {{ $seller->name }}? You will see the CRM exactly as they do. Use Back to return." data-confirm-label="Sign in as {{ $seller->name }}">
            @csrf
            <button type="submit" class="btn btn-outline-secondary">{!! icon('eye') !!} Sign in as {{ $seller->name }}</button>
        </form>
    @endcan
    @can('manage-person', $seller)
        <a href="{{ route('users.edit', $seller) }}" class="btn btn-outline-secondary">{!! icon('user') !!} Edit profile</a>
    @endcan
    @if (auth()->user()->is($seller))
        <a href="{{ route('profile') }}" class="btn btn-outline-secondary">{!! icon('user') !!} My details</a>
    @endif
@endsection

@section('content')
@php
    $isManager = auth()->user()->isManager();
    $month = $period->name();
    $salesLink = route('deals.index', array_filter(['seller' => $isManager ? $seller->id : null, ...$period->query()]));
@endphp
<div class="row row-cards">
    {{-- On phones the numbers come first, the profile after them. --}}
    <div class="col-lg-4 order-2 order-lg-1">
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-3">
                    @if ($seller->avatar)
                        <span class="avatar avatar-lg" style="background-image:url({{ media($seller->avatar) }})"></span>
                    @else
                        <span class="avatar avatar-lg">{{ initials($seller->name) }}</span>
                    @endif
                    <div class="min-w-0">
                        <div class="fs-3 fw-semibold text-break-all">{{ $seller->name }}</div>
                        <div class="text-secondary small">{{ $seller->designation ?: $seller->role->label() }}@if ($seller->area) · {{ $seller->area }}@endif</div>
                    </div>
                </div>
                <dl class="facts" style="grid-template-columns:minmax(0,1fr)">
                    <div><dt>Phone</dt><dd>@if ($seller->phone)<a href="tel:{{ $seller->phone }}" class="phone-link">{!! icon('phone') !!} {{ $seller->phone }}</a>@else - @endif</dd></div>
                    <div><dt>Email</dt><dd class="text-break-all">{{ str_ends_with($seller->email, '@staff.local') ? 'No sign in yet' : $seller->email }}</dd></div>
                    <div><dt>Joined</dt><dd>{{ day($seller->joined_on, 'Not set') }}</dd></div>
                </dl>
            </div>
        </div>

        {{-- Salespeople see only their own numbers; the team comparison is for the office. --}}
        @if ($isManager)
        <div class="card">
            <div class="card-header"><h3 class="card-title">Against the team, {{ $month }}</h3></div>
            <div class="card-body">
                <dl class="facts" style="grid-template-columns:minmax(0,1fr)">
                    <div><dt>Place by number of sales</dt><dd>{{ $stats['rank'] ? '#'.$stats['rank'].' of '.$stats['sellers'] : 'No sales in '.$month }}</dd></div>
                    <div><dt>Team average</dt><dd>{{ number_format($stats['team_average'], 1) }} sales per person</dd></div>
                    <div><dt>{{ auth()->user()->is($seller) ? 'You' : $seller->name }}</dt><dd>{{ $stats['sales'] }} {{ \Illuminate\Support\Str::plural('sale', $stats['sales']) }}</dd></div>
                </dl>
            </div>
        </div>
        @endif
    </div>

    <div class="col-lg-8 order-1 order-lg-2">
        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">Performance, {{ $period->label() }}</h3></div>
            <dl class="perf-stats">
                <div><dt>Sales</dt><dd>{{ $stats['sales'] }}</dd><div class="sub">Sold in {{ $month }}</div></div>
                <div><dt>Installed</dt><dd>{{ $stats['installed'] }}</dd><div class="sub">Installed in {{ $month }}</div></div>
                <div><dt>Pending</dt><dd>{{ $stats['pending'] }}</dd><div class="sub">Sold in {{ $month }}, not scheduled</div></div>
                <div><dt>Scheduled</dt><dd>{{ $stats['scheduled'] }}</dd><div class="sub">Sold in {{ $month }}, date set</div></div>
                <div><dt>On hold</dt><dd>{{ $stats['on_hold'] }}</dd><div class="sub">Sold in {{ $month }}</div></div>
                <div><dt>Cancelled</dt><dd>{{ $stats['cancelled'] }}</dd><div class="sub">Sold in {{ $month }}</div></div>
                <div><dt>Sale value</dt><dd>{{ money($stats['value']) }}</dd><div class="sub">{{ $stats['sales'] ? money(round($stats['average'])).' a sale' : 'No sales' }}</div></div>
                <div><dt>Collected</dt><dd>{{ money($stats['collected']) }}</dd><div class="sub">Received in {{ $month }}</div></div>
                <div><dt>Due</dt><dd>{{ money($stats['due_month']) }}</dd><div class="sub">On {{ $month }} sales</div></div>
            </dl>
            <div class="card-body border-bottom small text-secondary">All months: {{ $stats['open'] }} waiting for install, {{ money($stats['due']) }} still to collect.</div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                    <span class="small fw-medium">Last 12 months</span>
                    <div class="chart-legend ms-auto" aria-hidden="true"><span><i class="s1"></i>Sales</span><span><i class="s2"></i>Installed</span></div>
                </div>
                @include('partials.trend-chart', [
                    'rows' => $trend,
                    'series' => ['sales' => 'Sales', 'installs' => 'Installed'],
                    'current' => $period->key(),
                    'label' => 'Sales and installs of '.$seller->name.' per month',
                ])
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">Monthly report</h3></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table table-cards month-report">
                    <thead><tr><th>Month</th><th class="num">Sales</th><th class="num">Installed</th><th class="num">Pending</th><th class="num">On hold</th><th class="num">Cancelled</th><th class="num">Sale value</th><th class="num">Due</th></tr></thead>
                    <tbody>
                    @foreach (array_reverse($trend) as $row)
                        {{-- Months with nothing in them only push the real ones apart. --}}
                        @continue(! $row['sales'] && ! $row['installs'] && $row['key'] !== $period->key())
                        <tr class="{{ $row['key'] === $period->key() ? 'fw-semibold' : '' }}">
                            <td class="td-full text-nowrap"><a href="{{ route('sellers.show', ['user' => $seller, 'month' => $row['key']]) }}" class="row-link" @if ($row['key'] === $period->key()) aria-current="true" @endif>{{ $row['label'] }} {{ $row['year'] }}</a></td>
                            <td class="num" data-label="Sales">{{ $row['sales'] }}</td>
                            <td class="num" data-label="Installed">{{ $row['installs'] }}</td>
                            <td class="num" data-label="Pending">{{ $row['pending'] }}</td>
                            <td class="num" data-label="On hold">{{ $row['on_hold'] }}</td>
                            <td class="num" data-label="Cancelled">{{ $row['cancelled'] }}</td>
                            <td class="num" data-label="Sale value">{{ money($row['value']) }}</td>
                            <td class="num {{ $row['due'] > 0 ? 'text-danger' : '' }}" data-label="Due">{{ money($row['due']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <h3 class="card-title">Sales in {{ $month }}</h3>
                <span class="ms-auto small text-secondary">{{ $stats['sales'] }}</span>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table table-cards">
                    <thead><tr><th>Sold</th><th>Client</th><th class="num">Value</th><th class="num">Due</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse ($sales as $deal)
                        <tr>
                            <td class="text-nowrap" data-label="Sold">{{ $deal->sale_date->format('d M') }}</td>
                            <td style="min-width:180px" class="td-full mo-a"><a href="{{ route('deals.show', $deal) }}" class="row-link">@include('partials.client-cell', ['customer' => $deal->customer])</a>@include('deals.partials.notes', ['deal' => $deal])</td>
                            <td class="num" data-label="Value">{{ money($deal->total) }}</td>
                            <td class="num {{ $deal->due > 0 && $deal->status !== \App\Enums\DealStatus::Cancelled ? 'text-danger' : '' }}" data-label="Due">{{ $deal->status === \App\Enums\DealStatus::Cancelled ? '-' : money($deal->due) }}</td>
                            <td data-label="Status">{!! $deal->statusChip() !!}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty-cell"><div class="empty">{!! icon('receipt') !!}<div>No sales in {{ $month }}.</div></div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if ($stats['sales'] > $sales->count())
                <div class="card-footer small"><a href="{{ $salesLink }}">See all {{ $stats['sales'] }} in Sales</a></div>
            @endif
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Sold, waiting for install</h3>
                <span class="ms-auto small text-secondary">{{ $stats['open'] }}</span>
            </div>
            @forelse ($waiting as $deal)
                <div class="list-row">
                    <div class="date-tag pt-1" style="width:5.5rem">Sold {{ $deal->sale_date->format('d M') }}</div>
                    <div class="grow">
                        <a href="{{ route('deals.show', $deal) }}" class="title row-link">{{ $deal->customer->display_name }}</a>
                        <div class="sub">{{ $deal->install_date ? 'Install '.$deal->install_date->format('D, d M') : 'No install date' }} · {{ $deal->engineer?->name ?? ($deal->offeredTo() ? 'Offered to '.$deal->offeredTo()->name.', waiting' : 'No engineer') }}</div>
                        @include('deals.partials.notes', ['deal' => $deal])
                    </div>
                    <div class="text-end">{!! $deal->statusChip() !!}</div>
                </div>
            @empty
                <div class="empty">{!! icon('check-circle') !!}<div>Every sale is installed.</div></div>
            @endforelse
            @if ($stats['open'] > $waiting->count())
                <div class="card-footer small"><a href="{{ route('deals.index', array_filter(['status' => 'open', 'seller' => $isManager ? $seller->id : null])) }}">See all {{ $stats['open'] }} in Sales</a></div>
            @endif
        </div>
    </div>
</div>
@endsection
