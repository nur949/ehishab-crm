@extends('layouts.app')
@section('title', auth()->user()->is($engineer) ? 'My work' : $engineer->name)
@section('pretitle', $engineer->role->label())
@section('actions')
    @can('impersonate', $engineer)
        <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('users.impersonate', $engineer) }}" data-confirm="Sign in as {{ $engineer->name }}? You will see the CRM exactly as they do. Use Back to return." data-confirm-label="Sign in as {{ $engineer->name }}">
            @csrf
            <button type="submit" class="btn btn-outline-secondary">{!! icon('eye') !!} Sign in as {{ $engineer->name }}</button>
        </form>
    @endcan
    @can('team')
        <a href="{{ route('users.edit', $engineer) }}" class="btn btn-outline-secondary">{!! icon('user') !!} Edit profile</a>
        @unless (auth()->user()->is($engineer) || $engineer->removed_at)
            <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('users.destroy', $engineer) }}"
                  data-confirm="Delete {{ $engineer->name }}? They can no longer sign in and leave every list. Installs they did keep their name." data-confirm-label="Delete engineer">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-outline-danger">{!! icon('trash') !!} Delete</button>
            </form>
        @endunless
    @endcan
    @if (auth()->user()->is($engineer))
        <a href="{{ route('profile') }}" class="btn btn-outline-secondary">{!! icon('user') !!} My details</a>
    @endif
@endsection

@section('content')
@php $isMe = auth()->user()->is($engineer); @endphp
<div class="row row-cards">
    {{-- On phones the work comes first, the profile and claim form after it. --}}
    <div class="col-lg-4 order-2 order-lg-1">
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-3">
                    @if ($engineer->avatar)
                        <span class="avatar avatar-lg" style="background-image:url({{ media($engineer->avatar) }})"></span>
                    @else
                        <span class="avatar avatar-lg">{{ initials($engineer->name) }}</span>
                    @endif
                    <div class="min-w-0">
                        <div class="fs-3 fw-semibold text-break-all">{{ $engineer->name }}</div>
                        <div class="text-secondary small">{{ $engineer->workLabel() }}</div>
                    </div>
                </div>
                @include('engineers.partials.rating-head')
                <dl class="facts" style="grid-template-columns:minmax(0,1fr)">
                    <div><dt>Phone</dt><dd>@if ($engineer->phone)<a href="tel:{{ $engineer->phone }}" class="phone-link">{!! icon('phone') !!} {{ $engineer->phone }}</a>@else - @endif</dd></div>
                    <div><dt>bKash for cost payments</dt><dd>{{ $engineer->bkash_number ?: 'Not set' }}</dd></div>
                    <div><dt>Emergency contact</dt><dd>{{ $engineer->emergency_contact ?: '-' }}</dd></div>
                    <div><dt>Address</dt><dd>{{ $engineer->address ?: '-' }}</dd></div>
                    <div><dt>NID</dt><dd>{{ filled($engineer->nid_number) ? 'On file, ending '.substr($engineer->nid_number, -4) : 'Not on file' }}</dd></div>
                    <div><dt>Joined</dt><dd>{{ day($engineer->joined_on, 'Not set') }}</dd></div>
                    <div><dt>Email</dt><dd class="text-break-all">{{ str_ends_with($engineer->email, '@staff.local') ? 'No sign in yet' : $engineer->email }}</dd></div>
                </dl>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">{{ $isMe ? 'Claim a cost' : 'Add a cost for '.$engineer->name }}</h3></div>
            <div class="card-body">
                @include('partials.claim-form', ['dealOptions' => $dealOptions, 'forUser' => $engineer])
            </div>
        </div>
    </div>

    <div class="col-lg-8 order-1 order-lg-2">
        @if ($waiting->isNotEmpty())
            <div class="card mb-3 waiting-card">
                <div class="card-header">
                    <h3 class="card-title">{{ $isMe ? 'New installs for you' : 'Waiting for '.$engineer->name.' to accept' }}</h3>
                    <span class="ms-auto small text-secondary">{{ $waiting->count() }}</span>
                </div>
                @foreach ($waiting as $deal)
                    <div class="list-row">
                        <div class="date-tag pt-1" style="width:5.5rem">{{ $deal->install_date ? ($deal->install_date->isToday() ? 'Today' : $deal->install_date->format('D, d M')) : 'No date' }}</div>
                        <div class="grow">
                            <a href="{{ route('deals.show', $deal) }}" class="title row-link">{{ $deal->customer->display_name }}</a>
                            <div class="sub">{{ $deal->customer->address }}@if ($deal->customer->district), {{ $deal->customer->district }}@endif</div>
                            <div class="sub">
                                <a href="tel:{{ $deal->customer->phone }}" class="phone-link small">{{ $deal->customer->phone }}</a>
                                @if ($deal->items->isNotEmpty()) · {{ $deal->items->pluck('name')->implode(', ') }}@endif
                            </div>
                            @include('deals.partials.notes', ['deal' => $deal])
                            <div class="sub">Offered by {{ $deal->assignment->assigner?->name ?? 'the office' }} {{ $deal->assignment->created_at->diffForHumans() }}@if ($deal->assignment->note): {{ $deal->assignment->note }}@endif</div>
                        </div>
                        <div class="text-end">
                            @can('respondToAssignment', $deal)
                                @include('deals.partials.assignment-answer', ['deal' => $deal])
                            @else
                                {!! chip($deal->assignment->status) !!}
                            @endcan
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        @php
            $answered = $stats['accepted_90'] + $stats['declined_90'];
            $acceptRate = $answered ? round($stats['accepted_90'] / $answered * 100) : null;
        @endphp
        <div class="kpis mb-3" x-data="countUp">
            <x-kpi label="Waiting to accept" :value="$stats['waiting_accept']" :count="$stats['waiting_accept']" hint="Offered, not answered yet" icon="clock" tone="yellow" />
            <x-kpi label="Open jobs" :value="$stats['open_jobs']" :count="$stats['open_jobs']" hint="Scheduled or installing" icon="calendar" tone="blue" />
            <x-kpi label="Installed this month" :value="$stats['installed_month']" :count="$stats['installed_month']" :hint="$stats['installed_total'].' in total'" icon="wrench" tone="violet" />
            <x-kpi label="Accepted" :value="$answered ? $stats['accepted_90'].' / '.$answered : '-'" :hint="$answered ? 'Last 90 days, '.$stats['declined_90'].' declined' : 'No answers in 90 days'" icon="check-circle" tone="green" :meter="$acceptRate" />
            <x-kpi label="Cost this month" :value="money($stats['cost_month'])" :count="$stats['cost_month']" money hint="Approved and paid" icon="coins" tone="orange" />
            <x-kpi label="Claims waiting" :value="money($stats['waiting'])" :count="$stats['waiting']" money hint="Not checked yet" icon="clock" tone="maroon" />
            <x-kpi label="Approved, not paid" :value="money($stats['unpaid'])" :count="$stats['unpaid']" money hint="To be sent by bKash" icon="wallet" tone="aqua" />
            <x-kpi label="Paid in total" :value="money($stats['paid_total'])" :count="$stats['paid_total']" money hint="All approved claims paid" icon="cash" tone="green" />
        </div>

        @if ($holds->isNotEmpty() || auth()->user()->runsInstalls())
            <div class="card mb-3">
                <div class="card-header">
                    <h3 class="card-title">{{ $isMe ? 'Days kept for you' : 'Days kept for '.$engineer->name }}</h3>
                    <span class="ms-auto small text-secondary">{{ $holds->count() }}</span>
                </div>
                @foreach ($holds as $hold)
                    <div class="list-row">
                        <div class="date-tag pt-1" style="width:5.5rem">{{ $hold->day->isToday() ? 'Today' : $hold->day->format('D, d M') }}</div>
                        <div class="grow">
                            <div class="title">{{ $hold->note ?: 'Client to be decided' }}</div>
                            <div class="sub">Kept by {{ $hold->creator?->name ?? 'the office' }} {{ $hold->created_at->diffForHumans() }}</div>
                        </div>
                        @if (auth()->user()->runsInstalls())
                            <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('holds.destroy', $hold) }}" data-confirm="Free {{ $hold->day->format('D, d M') }} for {{ $engineer->name }}?" data-confirm-label="Free the day">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-secondary">{!! icon('x') !!} Free</button>
                            </form>
                        @endif
                    </div>
                @endforeach
                @if ($holds->isEmpty())
                    <div class="list-row"><div class="grow sub">No days kept yet.</div></div>
                @endif
                @if (auth()->user()->runsInstalls() && $engineer->isEngineer())
                    <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('holds.store', $engineer) }}" class="hold-form" data-reset>
                        @csrf
                        <div>
                            <label class="form-label" for="hold-day">Keep a day</label>
                            <input type="date" class="form-control" id="hold-day" name="day" min="{{ today()->toDateString() }}" required>
                        </div>
                        <div class="grow">
                            <label class="form-label" for="hold-note">For</label>
                            <input class="form-control" id="hold-note" name="note" maxlength="160" placeholder="Rajshahi client, details to follow">
                        </div>
                        <button type="submit" class="btn btn-primary">{!! icon('calendar') !!} Keep the day</button>
                    </form>
                @endif
            </div>
        @endif

        @php $perf = $performance; @endphp
        <div class="card mb-3">
            <div class="card-header flex-wrap gap-2">
                <h3 class="card-title">Performance, {{ $period->label() }}</h3>
                <div class="ms-auto">@include('partials.month-switch', ['period' => $period, 'inCard' => true])</div>
            </div>
            <dl class="perf-stats">
                <div><dt>Installs</dt><dd>{{ $perf['installs'] }}</dd><div class="sub">{{ money($perf['value']) }} of sales</div></div>
                <div><dt>On the planned day</dt><dd>{{ $perf['on_time_rate'] === null ? '-' : $perf['on_time_rate'].'%' }}</dd><div class="sub">{{ $perf['planned'] ? $perf['on_time'].' of '.$perf['planned'].' with a date' : 'No planned dates' }}</div></div>
                <div><dt>Client waited</dt><dd>{{ $perf['wait_days'] === null ? '-' : $perf['wait_days'].' days' }}</dd><div class="sub">Sale to install, on average</div></div>
                <div><dt>Install cost</dt><dd>{{ money($perf['cost']) }}</dd><div class="sub">Approved and paid claims</div></div>
                <div><dt>Cost per install</dt><dd>{{ $perf['cost_per_install'] === null ? '-' : money($perf['cost_per_install']) }}</dd><div class="sub">Cost over installs in {{ $period->name() }}</div></div>
                <div><dt>Installs given</dt><dd>{{ $perf['accepted'] + $perf['declined'] }}</dd><div class="sub">{{ $perf['accepted'] }} accepted, {{ $perf['declined'] }} declined</div></div>
                <div><dt>Client rating</dt><dd>{{ $perf['rating'] === null ? '-' : number_format($perf['rating'], 1).' / 5' }}</dd><div class="sub">{{ $perf['reviews'] ? $perf['reviews'].' '.\Illuminate\Support\Str::plural('review', $perf['reviews']).' in '.$period->name() : 'No reviews in '.$period->name() }}</div></div>
            </dl>
            <div class="card-body">
                <div class="small fw-medium mb-2">Installs, last 12 months</div>
                @include('partials.trend-chart', [
                    'rows' => $trend,
                    'series' => ['installs' => 'Installs'],
                    'current' => $period->key(),
                    'label' => 'Installs by '.$engineer->name.' per month',
                    'columns' => ['late' => ['After the planned day', 'number'], 'cost' => ['Install cost', 'money']],
                ])
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header flex-wrap gap-2">
                <h3 class="card-title">Client reviews</h3>
                @if ($ratings['count'])
                    <span class="ms-auto d-inline-flex align-items-center gap-2">@include('reviews.partials.stars', ['value' => $ratings['stars']]) <strong>{{ number_format($ratings['stars'], 1) }}</strong> <span class="small text-secondary">from {{ $ratings['count'] }} {{ \Illuminate\Support\Str::plural('client', $ratings['count']) }}</span></span>
                @endif
            </div>
            @if ($ratings['count'])
                <dl class="review-scores">
                    @foreach (\App\Models\InstallReview::QUESTIONS as $key => [$label])
                        @continue($ratings['by_question'][$key] === null)
                        <div><dt>{{ $label }}</dt><dd>@include('reviews.partials.stars', ['value' => $ratings['by_question'][$key]]) <span class="num">{{ number_format($ratings['by_question'][$key], 1) }}</span></dd></div>
                    @endforeach
                </dl>
                @foreach ($ratings['latest'] as $r)
                    <div class="list-row">
                        <div class="grow">
                            <a href="{{ route('deals.show', $r->deal_id) }}" class="title row-link">{{ $r->deal?->customer?->display_name ?? 'Sale' }}</a>
                            @if ($r->comment)<div class="review-quote small" lang="bn">{{ $r->comment }}</div>@endif
                            <div class="sub">{{ dhaka_time($r->submitted_at) }}</div>
                        </div>
                        <span class="d-inline-flex align-items-center gap-1 text-nowrap">@include('reviews.partials.stars', ['value' => $r->average()]) <span class="num small">{{ number_format($r->average(), 1) }}</span></span>
                    </div>
                @endforeach
            @else
                <div class="empty">{!! icon('star') !!}<div>No client has reviewed {{ $isMe ? 'your' : $engineer->name."'s" }} installs yet. Clients review when an install is finished.</div></div>
            @endif
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <h3 class="card-title">Assigned installs</h3>
                <span class="ms-auto small text-secondary">{{ $jobs->count() }}</span>
            </div>
            @forelse ($jobs as $deal)
                <div class="list-row">
                    <div class="date-tag pt-1" style="width:5.5rem">
                        <span class="{{ $deal->install_date?->lt(today()) && $deal->status->isOpen() ? 'late' : '' }}">{{ $deal->install_date ? ($deal->install_date->isToday() ? 'Today' : $deal->install_date->format('D, d M')) : 'No date' }}</span>
                    </div>
                    <div class="grow">
                        <a href="{{ route('deals.show', $deal) }}" class="title row-link">{{ $deal->customer->display_name }}</a>
                        <div class="sub">{{ $deal->customer->address }}@if ($deal->customer->district), {{ $deal->customer->district }}@endif</div>
                        <div class="sub">
                            <a href="tel:{{ $deal->customer->phone }}" class="phone-link small">{{ $deal->customer->phone }}</a>
                            @if ($deal->items->isNotEmpty()) · {{ $deal->items->pluck('name')->implode(', ') }}@endif
                        </div>
                        @include('deals.partials.notes', ['deal' => $deal])
                    </div>
                    <div class="text-end">
                        {!! $deal->statusChip() !!}
                        @php $nextStep = $deal->status === \App\Enums\DealStatus::InProgress ? \App\Enums\DealStatus::Installed : \App\Enums\DealStatus::InProgress; @endphp
                        @if (in_array($deal->status, [\App\Enums\DealStatus::Scheduled, \App\Enums\DealStatus::InProgress], true))
                            @can('changeStatus', [$deal, $nextStep])
                                <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('deals.status', $deal) }}" class="mt-2"
                                      @if ($nextStep === \App\Enums\DealStatus::Installed) data-confirm="Mark {{ $deal->customer->display_name }} as installed today?" data-confirm-label="Mark installed" @endif>
                                    @csrf @method('PUT')
                                    <input type="hidden" name="status" value="{{ $nextStep->value }}">
                                    @if ($nextStep === \App\Enums\DealStatus::Installed)<input type="hidden" name="installed_at" value="{{ today()->toDateString() }}">@endif
                                    <button type="submit" class="btn btn-sm {{ $nextStep === \App\Enums\DealStatus::Installed ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $nextStep === \App\Enums\DealStatus::Installed ? 'Mark installed' : 'Start install' }}</button>
                                </form>
                            @endcan
                        @endif
                    </div>
                </div>
            @empty
                <div class="empty">{!! icon('calendar') !!}<div>No installs assigned right now.</div></div>
            @endforelse
        </div>

        <div class="card mb-3">
            <div class="card-header">
                <h3 class="card-title">Cost claims</h3>
            </div>
            @include('partials.claims-list', ['claims' => $claims, 'showEngineer' => false])
            @if ($claims->hasPages())
                <div class="card-footer d-flex"><div class="ms-auto">{{ $claims->onEachSide(1)->links() }}</div></div>
            @endif
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Recently installed</h3></div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table table-cards">
                    <thead><tr><th>Installed</th><th>Client</th><th class="num">Install cost</th></tr></thead>
                    <tbody>
                    @forelse ($recent as $deal)
                        <tr>
                            <td class="text-nowrap" data-label="Installed">{{ day($deal->installed_at) }}</td>
                            <td style="min-width:180px" class="td-full mo-a"><a href="{{ route('deals.show', $deal) }}" class="row-link">@include('partials.client-cell', ['customer' => $deal->customer])</a></td>
                            <td class="num td-end" data-label="Install cost">{{ $deal->cost ? money($deal->cost) : '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-secondary">No installs yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
