@extends('layouts.app')
@section('title', 'Installations')
@section('pretitle', 'Schedule')
@section('actions')
    <form method="GET" class="install-filters">
        {{-- Phones draw an empty date box blank, so the chosen day is written out and the native picker sits on top. --}}
        <label class="date-pick form-control" for="day">
            {!! icon('calendar') !!}
            <span>{{ $picked ? $picked->format('D, d M Y') : 'Pick a day' }}</span>
            <input type="date" id="day" name="day" value="{{ $picked?->toDateString() }}" data-autosubmit aria-label="Show one day">
        </label>
        @if ($engineers)
            <label class="visually-hidden" for="engineer">Engineer</label>
            <select class="form-select" id="engineer" name="engineer" data-autosubmit>
                <option value="">All engineers</option>
                @foreach ($engineers as $id => $name)<option value="{{ $id }}" @selected(request('engineer') == $id)>{{ $name }}</option>@endforeach
            </select>
        @endif
    </form>
@endsection

@section('content')
@php
    $empty = [
        'today' => 'Nothing to install today.',
        'upcoming' => 'Nothing scheduled after today.',
        'overdue' => 'No late installs.',
        'assigned' => 'No install has an engineer yet.',
        'pending' => 'No sale is waiting for an install.',
        'installed' => 'Nothing installed yet.',
        'cancelled' => 'Nothing cancelled.',
    ];
@endphp
<div x-data="salesBoard">
    @if ($declined->isNotEmpty())
        <div class="card declined-card mb-3">
            <div class="card-header">
                <h3 class="card-title">Declined, needs an engineer</h3>
                <span class="ms-auto small text-secondary">{{ $declined->count() }}</span>
            </div>
            @foreach ($declined as $deal)
                <div class="list-row" @include('deals.partials.row-data', ['deal' => $deal])>
                    <div class="grow">
                        <a href="{{ route('deals.show', $deal) }}" class="title row-link">{{ $deal->customer->display_name }}</a>
                        <div class="sub">{{ $deal->assignment->engineer?->name }}: {{ $deal->assignment->reply ?: 'no reason given' }}</div>
                        <div class="sub">{{ $deal->install_date ? 'Install '.$deal->install_date->format('D, d M') : 'No install date' }}</div>
                        @include('deals.partials.notes', ['deal' => $deal])
                    </div>
                    @unless (auth()->user()->isViewOnly())
                        <button type="button" class="btn btn-sm btn-primary" data-status="assigned" data-label="Give to another engineer" @click="openStatus">{!! icon('user-plus') !!} Assign</button>
                    @endunless
                </div>
            @endforeach
        </div>
    @endif

    @if ($load->isNotEmpty())
        <div class="load-strip mb-3" role="list" aria-label="Engineers with installs this week">
            <span class="load-title">This week</span>
            @foreach ($load as $row)
                <a href="{{ route('installations', ['engineer' => $row['engineer']->id]) }}" class="load-chip" role="listitem" title="Show only {{ $row['engineer']->name }}'s installs">
                    <span class="avatar">{{ initials($row['engineer']->name) }}</span>
                    <span>{{ $row['engineer']->name }}</span>
                    <span class="load-n"><strong>{{ $row['today'] }}</strong> today · <strong>{{ $row['week'] }}</strong> this week</span>
                </a>
            @endforeach
        </div>
    @endif

    @if ($holds->isNotEmpty())
        <div class="hold-strip mb-3" role="list" aria-label="Days kept for engineers">
            <span class="load-title">Days kept</span>
            @foreach ($holds as $hold)
                <a href="{{ route('engineers.show', $hold->engineer_id) }}" class="hold-chip" role="listitem" title="{{ $hold->note ?: 'Client to be decided' }}">
                    {!! icon('calendar') !!}<strong>{{ $hold->day->isToday() ? 'Today' : ($hold->day->isTomorrow() ? 'Tomorrow' : $hold->day->format('D, d M')) }}</strong>
                    <span>{{ $hold->engineer?->name }}@if ($hold->note) · {{ \Illuminate\Support\Str::limit($hold->note, 30) }}@endif</span>
                </a>
            @endforeach
        </div>
    @endif

    @php
        $stripPrev = $stripMonth->start->copy()->subMonthNoOverflow()->format('Y-m');
        $stripNext = $stripMonth->start->copy()->addMonthNoOverflow()->format('Y-m');
        $stripTotal = $days->sum('count');
    @endphp
    <section class="day-board mb-3" x-data="dayStrip" aria-label="Installs by day">
        <div class="day-board-head">
            <nav class="month-switch" aria-label="Month of the day strip">
                <a href="{{ request()->fullUrlWithQuery(['strip' => $stripPrev]) }}" aria-label="Previous month" data-keep-scroll>{!! icon('chevron-left') !!}</a>
                <span class="current">{{ $stripMonth->label() }}</span>
                <a href="{{ request()->fullUrlWithQuery(['strip' => $stripNext]) }}" aria-label="Next month" data-keep-scroll>{!! icon('chevron-right') !!}</a>
            </nav>
            @unless ($stripMonth->start->isSameMonth(today()))
                <a href="{{ request()->fullUrlWithQuery(['strip' => today()->format('Y-m')]) }}" class="small" data-keep-scroll>This month</a>
            @endunless
            <span class="day-board-total small text-secondary">{{ $stripTotal }} {{ \Illuminate\Support\Str::plural('install', $stripTotal) }}</span>
            <div class="day-board-arrows">
                <button type="button" class="icon-btn" @click="back" aria-label="Earlier days">{!! icon('chevron-left') !!}</button>
                <button type="button" class="icon-btn" @click="forward" aria-label="Later days">{!! icon('chevron-right') !!}</button>
            </div>
        </div>
        <nav class="day-strip" aria-label="Days of {{ $stripMonth->label() }}">
            @foreach ($days as $d)
                @php
                    $on = $picked?->isSameDay($d['date']);
                    $past = $d['date']->lt(today());
                @endphp
                <a href="{{ request()->fullUrlWithQuery(['day' => $on ? null : $d['date']->toDateString()]) }}" class="day-cell {{ $on ? 'is-on' : '' }} {{ $d['count'] ? 'has-jobs' : '' }} {{ $d['date']->isToday() ? 'is-today' : '' }} {{ $past ? 'is-past' : '' }}" @if ($on) aria-current="date" @endif>
                    <span class="day-name">{{ $d['date']->isToday() ? 'Today' : ($d['date']->isTomorrow() ? 'Tmrw' : $d['date']->format('D')) }}</span>
                    <span class="day-num">{{ $d['date']->format('d') }}</span>
                    <span class="day-count">{{ $d['count'] ? $d['count'].' '.\Illuminate\Support\Str::plural('install', $d['count']) : ($past ? 'none' : 'free') }}</span>
                </a>
            @endforeach
        </nav>
    </section>

    @if ($dayView)
        <div class="card mb-3 day-view">
            <div class="card-header flex-wrap gap-2">
                <h3 class="card-title">{{ $picked->isToday() ? 'Today, ' : '' }}{{ $picked->format('l, d M Y') }}</h3>
                <span class="small text-secondary">{{ $dayView['jobs']->count() }} {{ \Illuminate\Support\Str::plural('install', $dayView['jobs']->count()) }}</span>
                <a href="{{ request()->fullUrlWithQuery(['day' => null]) }}" class="ms-auto small">Back to all days</a>
            </div>
            <dl class="day-counts">
                @foreach ($dayView['counts'] as $label => $n)
                    <div class="{{ $label === 'No engineer yet' && $n ? 'is-alert' : '' }}"><dt>{{ $label }}</dt><dd>{{ $n }}</dd></div>
                @endforeach
            </dl>
            @forelse ($dayView['jobs'] as $deal)
                @include('queues.partials.job', ['deal' => $deal])
            @empty
                <div class="empty">{!! icon('calendar') !!}<div>No installs on this day.</div></div>
            @endforelse
            @if ($dayView['holds']->isNotEmpty() || $dayView['free']->isNotEmpty())
                <div class="day-people">
                    @if ($dayView['holds']->isNotEmpty())
                        <div><span class="day-people-title">Kept for this day</span>
                            @foreach ($dayView['holds'] as $hold)<a href="{{ route('engineers.show', $hold->engineer_id) }}" class="day-person is-held">{{ $hold->engineer?->name }}@if ($hold->note) · {{ $hold->note }}@endif</a>@endforeach
                        </div>
                    @endif
                    @if ($dayView['free']->isNotEmpty())
                        <div><span class="day-people-title">Free engineers ({{ $dayView['free']->count() }})</span>
                            @foreach ($dayView['free'] as $person)<a href="{{ route('engineers.show', $person) }}" class="day-person">{{ $person->name }}@if ($person->placeLabel()) ({{ $person->placeLabel() }})@endif</a>@endforeach
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @endif

    <div class="card">
        <div x-data="tabs" data-tabs="installs">
            <div class="tab-row tab-row-wrap" role="tablist" aria-label="Installs">
                @foreach ($tabs as $key => [$label, $items])
                    @php $n = $counts[$key] ?? $items->count(); @endphp
                    <button type="button" class="tab-btn {{ $key === $open ? 'is-active' : '' }}" role="tab" id="tab-installs-{{ $key }}" aria-controls="panel-installs-{{ $key }}" aria-selected="{{ $key === $open ? 'true' : 'false' }}" data-tab="{{ $key }}" @click="pick" @keydown="key">
                        {{ $label }} <span class="count {{ $key === 'overdue' && $n ? 'is-late' : '' }}">{{ $n }}</span>
                    </button>
                @endforeach
            </div>
            @foreach ($tabs as $key => [$label, $items])
                <div role="tabpanel" id="panel-installs-{{ $key }}" aria-labelledby="tab-installs-{{ $key }}" data-panel="{{ $key }}" tabindex="0" @if ($key !== $open) hidden @endif>
                    @forelse ($items as $deal)
                        @include('queues.partials.job', ['deal' => $deal])
                    @empty
                        <div class="empty">{!! icon(match ($key) { 'installed' => 'check-circle', 'cancelled' => 'x', default => 'calendar' }) !!}<div>{{ $empty[$key] }}</div></div>
                    @endforelse
                    @if (isset($counts[$key]) && $counts[$key] > $items->count())
                        <div class="card-footer small">
                            <a href="{{ route('deals.index', array_filter(['status' => $key, 'engineer' => request('engineer')])) }}">See all {{ $counts[$key] }} in Sales</a>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    @include('deals.partials.sale-modals', ['engineers' => $assignOptions])
</div>
@endsection
