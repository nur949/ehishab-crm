@extends('layouts.app')
@section('title', auth()->user()->runsInstalls() ? 'Install costs' : 'My cost claims')
@section('pretitle', $period ? $period->label() : 'All months')

@section('content')
@php
    $amount = fn ($s) => (float) ($totals[$s]->amount ?? 0);
    $count = fn ($s) => (int) ($totals[$s]->n ?? 0);
@endphp
<div class="kpis mb-3" x-data="countUp">
    <x-kpi label="Waiting approval" :value="money($amount('submitted'))" :count="$amount('submitted')" money :hint="$count('submitted').' claims'" icon="clock" tone="yellow" />
    <x-kpi label="Approved, not paid" :value="money($amount('approved'))" :count="$amount('approved')" money :hint="$count('approved').' claims'" icon="check-circle" tone="blue" />
    <x-kpi label="Paid" :value="money($amount('paid'))" :count="$amount('paid')" money :hint="$count('paid').' claims'" icon="wallet" tone="aqua" />
    <x-kpi label="Accepted cost by type" icon="chart" tone="violet">
        @forelse ($byCategory as $cat => $sum){{ \App\Enums\ExpenseCategory::labelFor($cat) }} {{ money($sum) }}@if (! $loop->last)<br>@endif @empty Nothing yet @endforelse
    </x-kpi>
</div>

<div class="row row-cards">
    @php $canClaim = auth()->user()->can('create', \App\Models\ExpenseClaim::class); @endphp
    <div class="{{ $canClaim ? 'col-lg-8' : 'col-12' }}">
        <div class="card">
            <div class="card-body border-bottom">
                <form method="GET" class="row g-2 align-items-end">
                    <input type="hidden" name="status" value="{{ request('status') }}">
                    @include('partials.period-fields', ['period' => $period, 'label' => 'Month spent'])
                    @if ($engineers)
                        <div class="col-6 col-md-4">
                            <label class="form-label small text-secondary mb-1" for="engineer">Engineer</label>
                            <select class="form-select" id="engineer" name="engineer" data-autosubmit>
                                <option value="">Everyone</option>
                                @foreach ($engineers as $id => $name)<option value="{{ $id }}" @selected(request('engineer') == $id)>{{ $name }}</option>@endforeach
                            </select>
                        </div>
                    @endif
                    @if (request()->hasAny(['month', 'from', 'to', 'engineer', 'status']))
                        <div class="col-auto"><a href="{{ route('expenses.index') }}" class="btn btn-link px-1">Clear</a></div>
                    @endif
                </form>
                <div class="seg mt-3">
                    <a href="{{ request()->fullUrlWithQuery(['status' => null, 'page' => null]) }}" class="{{ ! $status ? 'active' : '' }}">All</a>
                    @foreach (\App\Enums\ClaimStatus::cases() as $s)
                        <a href="{{ request()->fullUrlWithQuery(['status' => $s->value, 'page' => null]) }}" class="{{ $status === $s ? 'active' : '' }}">{{ $s->label() }} <span class="count">{{ $count($s->value) }}</span></a>
                    @endforeach
                </div>
            </div>
            @include('partials.claims-list', ['claims' => $claims, 'showEngineer' => auth()->user()->runsInstalls()])
            @if ($claims->hasPages())
                <div class="card-footer d-flex"><div class="ms-auto">{{ $claims->onEachSide(1)->links() }}</div></div>
            @endif
        </div>
    </div>
    @if ($canClaim)
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h3 class="card-title">{{ auth()->user()->runsInstalls() ? 'Enter a claim for an engineer' : 'Claim a cost' }}</h3></div>
                <div class="card-body">
                    @if (auth()->user()->runsInstalls())
                        @include('partials.claim-form', ['dealOptions' => [], 'engineerChoices' => $engineers])
                        <p class="form-hint mb-0 mt-2">To link a claim to an install, add it from the engineer's page.</p>
                    @else
                        @include('partials.claim-form', ['dealOptions' => $dealOptions, 'forUser' => auth()->user()])
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
