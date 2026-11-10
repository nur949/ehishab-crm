@extends('layouts.app')
@php
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $firstName = \Illuminate\Support\Str::of(auth()->user()->name)->before(' ');
@endphp
@section('title', $greeting.', '.$firstName)
@section('pretitle', now()->format('l, j F'))
@section('head_extra')
    <div class="today-line">
        <a href="{{ route('deals.index', ['status' => 'pending']) }}"><span class="dot blue"></span><strong>{{ $pendingCount }}</strong> pending install</a>
        @if ($jobsToAccept)
            <a href="{{ route('engineers.me') }}"><span class="dot yellow"></span><strong>{{ $jobsToAccept }}</strong> new {{ \Illuminate\Support\Str::plural('install', $jobsToAccept) }} to accept</a>
        @endif
        @if ($awaitingEngineers)
            <a href="{{ route('installations') }}"><span class="dot yellow"></span><strong>{{ $awaitingEngineers }}</strong> waiting for engineers to accept</a>
        @endif
        @if ($declinedJobs)
            <a href="{{ route('installations') }}"><span class="dot red"></span><strong>{{ $declinedJobs }}</strong> declined, {{ $declinedJobs === 1 ? 'needs' : 'need' }} an engineer</a>
        @endif
        @if ($supplierDue > 0)
            <a href="{{ route('purchases.index') }}"><span class="dot red"></span><strong>{{ money($supplierDue) }}</strong> to pay suppliers</a>
        @endif
        @if ($claimsWaiting !== null)
            <a href="{{ route('expenses.index', ['status' => 'submitted']) }}"><span class="dot green"></span><strong>{{ $claimsWaiting }}</strong> cost {{ \Illuminate\Support\Str::plural('claim', $claimsWaiting) }} to check</a>
        @endif
    </div>
@endsection
@section('actions')
    @include('partials.month-switch')
@endsection

@section('content')
@php
    use App\Enums\DealStatus;
    // Rows shown before "Show all": the rest of the month is one tap away.
    $shown = 8;
    $m = $period->query();
    $month = $period->name();
    $sold = fn (DealStatus $s) => (int) ($statusMix[$s->value] ?? 0);
    $list = fn (DealStatus $s) => route('deals.index', $m + ['status' => $s->value]);
    // Pending and owing sales stand out on every dashboard list; engineers see no money, so no due mark.
    $seesMoney = ! auth()->user()->isEngineer();
    $mark = fn ($deal) => trim(($deal->status === DealStatus::Pending ? 'is-pending ' : '').($seesMoney && $deal->owes() ? 'is-due' : ''));
    $saleLabels = ['all' => 'All', 'pending' => 'Pending', 'installed' => 'Installed', 'due' => 'With due'];
    $saleLink = ['all' => [], 'pending' => ['status' => 'pending'], 'installed' => ['status' => 'installed'], 'due' => ['due' => 1]][$saleTab];
@endphp

@include('partials.month-cards')

@php
    $status = fn (DealStatus $s) => (int) ($allTime->{$s->value} ?? 0);
    $listOf = fn (DealStatus $s) => route('deals.index', ['status' => $s->value]);
@endphp
<h2 class="section-h">All months: totals</h2>
<div class="kpis mb-4" x-data="countUp">
    <x-kpi label="Total sales" :value="number_format($allTime->sales)" :count="$allTime->sales" hint="Every sale, all statuses" icon="receipt" tone="green" :href="route('deals.index')" />
    <x-kpi label="Total installed" :value="number_format($status(DealStatus::Installed))" :count="$status(DealStatus::Installed)" hint="Installs finished" icon="check-circle" tone="aqua" :href="$listOf(DealStatus::Installed)" />
    <x-kpi label="Total pending" :value="number_format($status(DealStatus::Pending))" :count="$status(DealStatus::Pending)" hint="No install fixed yet" icon="clock" tone="yellow" :href="$listOf(DealStatus::Pending)" />
    <x-kpi label="Total scheduled" :value="number_format($status(DealStatus::Scheduled))" :count="$status(DealStatus::Scheduled)" hint="Install date set" icon="calendar" tone="violet" :href="$listOf(DealStatus::Scheduled)" />
    <x-kpi label="Installing now" :value="number_format($status(DealStatus::InProgress))" :count="$status(DealStatus::InProgress)" hint="Under way" icon="wrench" tone="blue" :href="$listOf(DealStatus::InProgress)" />
    <x-kpi label="Total on hold" :value="number_format($status(DealStatus::OnHold))" :count="$status(DealStatus::OnHold)" hint="Paused by the client" icon="pause" tone="orange" :href="$listOf(DealStatus::OnHold)" />
    <x-kpi label="Total cancelled" :value="number_format($status(DealStatus::Cancelled))" :count="$status(DealStatus::Cancelled)" hint="Sold, then cancelled" icon="x" tone="maroon" :href="$listOf(DealStatus::Cancelled)" />
    @unless (auth()->user()->isEngineer())
        <x-kpi label="Total sale value" :value="money($allTime->value)" :count="$allTime->value" money hint="Without cancelled sales" icon="chart" tone="blue" :href="route('deals.index')" />
        <x-kpi label="Total collected" :value="money($allTime->paid)" :count="$allTime->paid" money hint="Advance and later payments" icon="wallet" tone="aqua" :href="route('deals.index')" />
        <x-kpi label="Total due" :value="money($allTime->owed)" :count="$allTime->owed" money hint="Still owed by clients" icon="coins" tone="orange" :href="route('deals.index', ['due' => 1])" />
    @endunless
</div>

<div class="row row-cards">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title">Pending install, {{ $month }}</h3>
                <span class="ms-auto small text-secondary">{{ $pendingInstalls->count() }}</span>
            </div>
            <div class="dash-scroll">
            @forelse ($pendingInstalls as $deal)
                @if ($loop->iteration === $shown + 1)<details class="dash-more"><summary>Show all {{ $pendingInstalls->count() }} pending</summary>@endif
                <div class="list-row {{ $mark($deal) }}">
                    <div class="grow">
                        <a href="{{ route('deals.show', $deal) }}" class="title row-link">{{ $deal->customer->display_name }}</a>
                        <div class="sub">{{ $deal->customer->address }}@if ($deal->customer->district), {{ $deal->customer->district }}@endif</div>
                        <div class="sub">Sold {{ day($deal->sale_date) }} · {{ $deal->seller?->name ?? '-' }}</div>
                        @include('deals.partials.notes', ['deal' => $deal])
                    </div>
                    <span class="date-tag {{ $deal->install_date?->lt(today()) ? 'late' : '' }}">{{ $deal->install_date ? ($deal->install_date->isToday() ? 'Install today' : 'Install '.$deal->install_date->format('d M')) : 'No install date' }}</span>
                </div>
                @if ($loop->last && $pendingInstalls->count() > $shown)</details>@endif
            @empty
                <div class="empty">{!! icon('calendar') !!}<div>No pending install from {{ $month }}.</div></div>
            @endforelse
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title">Sales, {{ $month }}</h3>
                <a href="{{ route('deals.index', $m + $saleLink) }}" class="ms-auto small">{{ $monthSales->count() }} in Sales</a>
            </div>
            <nav class="seg dash-tabs" aria-label="Show sales">
                @foreach ($saleCounts as $key => $count)
                    <a href="{{ request()->fullUrlWithQuery(['sales' => $key === 'all' ? null : $key]) }}" data-keep-scroll class="{{ $saleTab === $key ? 'active' : '' }}" @if ($saleTab === $key) aria-current="true" @endif>{{ $saleLabels[$key] }} <span class="count">{{ $count }}</span></a>
                @endforeach
            </nav>
            <div class="dash-scroll">
            @forelse ($monthSales as $deal)
                @if ($loop->iteration === $shown + 1)<details class="dash-more"><summary>Show all {{ $monthSales->count() }} sales</summary>@endif
                <div class="list-row {{ $mark($deal) }}">
                    <div class="grow">
                        <a href="{{ route('deals.show', $deal) }}" class="title row-link">{{ $deal->customer->display_name }}</a>
                        <div class="sub">{{ $deal->reference }} · Sold {{ day($deal->sale_date) }} · {{ $deal->seller?->name ?? '-' }}@unless (auth()->user()->isEngineer()) · {{ money($deal->total) }}@if ($deal->status !== DealStatus::Cancelled && $deal->due > 0) · <span class="text-danger">Due {{ money($deal->due) }}</span>@endif @endunless</div>
                        @include('deals.partials.notes', ['deal' => $deal])
                    </div>
                    <div class="text-end">
                        {!! $deal->statusChip() !!}
                        @if ($deal->installed_at)
                            <span class="date-tag">Installed {{ $deal->installed_at->format('d M') }}</span>
                        @elseif ($deal->install_date)
                            <span class="date-tag {{ $deal->install_date->lt(today()) && $deal->status->isOpen() ? 'late' : '' }}">Install {{ $deal->install_date->format('d M') }}</span>
                        @else
                            <span class="date-tag">No install date</span>
                        @endif
                    </div>
                </div>
                @if ($loop->last && $monthSales->count() > $shown)</details>@endif
            @empty
                <div class="empty">{!! icon('receipt') !!}<div>{{ $saleTab === 'all' ? 'No sales in '.$month.' yet.' : 'No '.strtolower($saleLabels[$saleTab]).' sales in '.$month.'.' }}</div></div>
            @endforelse
            </div>
        </div>
    </div>

    <div class="{{ $seesMoney ? 'col-lg-7' : 'col-12' }}">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title">Installs, next 7 days</h3>
                <a href="{{ route('installations') }}" class="ms-auto small">Installations</a>
            </div>
            <div class="dash-scroll">
            @foreach ($lateInstalls as $deal)
                <div class="list-row is-late">
                    <div class="grow">
                        <a href="{{ route('deals.show', $deal) }}" class="title row-link">{{ $deal->customer->display_name }}</a>
                        <div class="sub">{{ $deal->customer->address }}@if ($deal->customer->district), {{ $deal->customer->district }}@endif</div>
                        <div class="sub">{{ $deal->engineer?->name ?? ($deal->assignment?->engineer ? 'Offered to '.$deal->assignment->engineer->name : 'No engineer') }}</div>
                    </div>
                    <div class="text-end">{!! $deal->statusChip() !!}<span class="date-tag late">Late, was {{ $deal->install_date->format('d M') }}</span></div>
                </div>
            @endforeach
            @php $byDay = $weekInstalls->groupBy(fn ($deal) => $deal->install_date->toDateString()); @endphp
            @foreach ($byDay as $day => $dayDeals)
                <div class="day-head">{{ \Illuminate\Support\Carbon::parse($day)->isToday() ? 'Today' : (\Illuminate\Support\Carbon::parse($day)->isTomorrow() ? 'Tomorrow' : \Illuminate\Support\Carbon::parse($day)->format('l, d M')) }} <span>{{ $dayDeals->count() }} {{ \Illuminate\Support\Str::plural('install', $dayDeals->count()) }}</span></div>
                @foreach ($dayDeals as $deal)
                    <div class="list-row {{ $mark($deal) }}">
                        <div class="grow">
                            <a href="{{ route('deals.show', $deal) }}" class="title row-link">{{ $deal->customer->display_name }}</a>
                            <div class="sub">{{ $deal->customer->address }}@if ($deal->customer->district), {{ $deal->customer->district }}@endif</div>
                            <div class="sub">{{ $deal->engineer?->name ?? ($deal->assignment?->engineer ? 'Offered to '.$deal->assignment->engineer->name : 'No engineer') }}</div>
                        </div>
                        <div class="text-end">{!! $deal->statusChip() !!}</div>
                    </div>
                @endforeach
            @endforeach
            @if ($lateInstalls->isEmpty() && $weekInstalls->isEmpty())
                <div class="empty">{!! icon('calendar') !!}<div>No installs planned for the next 7 days.</div></div>
            @endif
            </div>
        </div>
    </div>

    @if ($seesMoney)
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title">Biggest dues, all months</h3>
                <a href="{{ route('deals.index', ['due' => 1]) }}" class="ms-auto small">All with due</a>
            </div>
            <div class="dash-scroll">
            @forelse ($topDues as $deal)
                <div class="list-row">
                    <div class="grow">
                        <a href="{{ route('deals.show', $deal) }}" class="title row-link">{{ $deal->customer->display_name }}</a>
                        <div class="sub">{{ $deal->reference }} · Sold {{ day($deal->sale_date) }} · {{ $deal->seller?->name ?? '-' }}</div>
                        <div class="sub">Paid {{ money($deal->paid_total) }} of {{ money($deal->total) }}</div>
                    </div>
                    <span class="num text-danger fw-semibold">{{ money($deal->due) }}</span>
                </div>
            @empty
                <div class="empty">{!! icon('wallet') !!}<div>Nothing owed. Every sale is paid.</div></div>
            @endforelse
            </div>
        </div>
    </div>
    @endif

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header flex-wrap gap-2">
                <h3 class="card-title">Sales and installs, last 12 months</h3>
                <div class="chart-legend ms-auto" aria-hidden="true"><span><i class="s1"></i>Sales</span><span><i class="s2"></i>Installs</span></div>
            </div>
            <div class="card-body">
                @include('partials.trend-chart', ['rows' => $trend, 'series' => ['sales' => 'Sales', 'installs' => 'Installs'], 'current' => $period->key(), 'label' => 'Monthly sales and installs'])
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title">{{ $month }} by status</h3>
                <span class="ms-auto small text-secondary">{{ $kpis['sales'] }} sales</span>
            </div>
            <div class="card-body">
                @foreach (DealStatus::cases() as $status)
                    <a href="{{ $list($status) }}" class="open-row row-link">
                        {!! chip($status) !!}
                        <span class="ms-auto num">{{ $sold($status) }}</span>
                    </a>
                @endforeach
                <a href="{{ route('deals.index', $m) }}" class="open-row open-total row-link">
                    <span>All sales</span>
                    <span class="ms-auto num">{{ number_format($kpis['sales']) }}</span>
                </a>
            </div>
        </div>
    </div>

    @if (auth()->user()->isManager())
        <div class="{{ auth()->user()->runsInstalls() ? 'col-lg-7' : 'col-12' }}">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Sales team, {{ $period->name() }}</h3>
                    <a href="{{ route('sellers.index', $period->query()) }}" class="ms-auto small">All of the team</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table table-cards cols-3">
                        <thead><tr><th>Name</th><th class="num">Sales</th><th class="num">Installed</th><th class="num">Value</th><th style="width:28%"><span class="visually-hidden">Share</span></th></tr></thead>
                        <tbody>
                        @php $top = max(1, (int) $sellers->max('sales')); @endphp
                        @forelse ($sellers as $row)
                            <tr>
                                <td class="td-full fw-medium"><a href="{{ route('sellers.show', ['user' => $row->user, ...$period->query()]) }}" class="row-link">{{ $row->user->name }}</a></td>
                                <td class="num" data-label="Sales">{{ $row->sales }}</td>
                                <td class="num" data-label="Installed">{{ $row->installed }}</td>
                                <td class="num" data-label="Value">{{ money($row->value) }}</td>
                                <td class="td-full"><div class="meter"><span style="width: {{ round($row->sales / $top * 100) }}%"></span></div></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-secondary">No sales yet in {{ $period->name() }}.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @if (auth()->user()->runsInstalls())
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Engineers, {{ $period->name() }}</h3></div>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table table-cards">
                        <thead><tr><th>Name</th><th class="num">Installs</th></tr></thead>
                        <tbody>
                        @forelse ($engineers as $row)
                            <tr><td class="fw-medium">@if ($row->id)<a href="{{ route('engineers.show', ['user' => $row->id, ...$period->query()]) }}" class="row-link">{{ $row->name }}</a>@else{{ $row->name }}@endif</td><td class="num td-end" data-label="Installs">{{ $row->installs }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="text-secondary">No installs recorded in {{ $period->name() }}.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @endif
    @endif
</div>

@endsection
