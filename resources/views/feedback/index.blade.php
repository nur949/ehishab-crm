@extends('layouts.app')
@section('title', 'Feedback')
@section('pretitle', auth()->user()->runsInstalls() ? 'What clients say about installs' : 'What your clients say')

@section('content')
@php $count = (int) $summary->n; @endphp
<div class="kpis mb-3" x-data="countUp">
    <x-kpi label="Waiting for feedback" :value="number_format($waitingCount)" :count="$waitingCount" hint="Installs with no review yet" icon="clock" tone="yellow" :href="route('feedback.index', request()->except(['tab', 'page']))" />
    <x-kpi label="Feedback given" :value="number_format($count)" :count="$count" :hint="$period ? 'In '.$period->label() : 'All months'" icon="check-circle" tone="green" :href="route('feedback.index', ['tab' => 'given'] + request()->except(['tab', 'page']))" />
    <x-kpi label="Average rating" :value="$count ? number_format($summary->stars, 1).' / 5' : '-'" :hint="$count ? 'All questions together' : 'No reviews yet'" icon="star" tone="violet" />
</div>

@if ($count)
    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">Rating on each question</h3></div>
        <dl class="review-scores">
            @foreach (\App\Models\InstallReview::QUESTIONS as $key => [$label])
                @continue($summary->{$key} === null)
                <div><dt>{{ $label }}</dt><dd>@include('reviews.partials.stars', ['value' => (float) $summary->{$key}]) <span class="num">{{ number_format($summary->{$key}, 1) }}</span></dd></div>
            @endforeach
        </dl>
    </div>
@endif

<div class="card">
    <div class="card-body border-bottom">
        @if ($engineers || $tab === 'given')
            <form method="GET" class="row g-2 align-items-end mb-3">
                <input type="hidden" name="tab" value="{{ $tab }}">
                @if ($engineers)
                    <div class="col-12 col-md-4">
                        <label class="form-label small text-secondary mb-1" for="engineer">Engineer</label>
                        <select class="form-select" id="engineer" name="engineer" data-autosubmit>
                            <option value="">Every engineer</option>
                            @foreach ($engineers as $id => $name)<option value="{{ $id }}" @selected(request('engineer') == $id)>{{ $name }}</option>@endforeach
                        </select>
                    </div>
                @endif
                @include('partials.period-fields', ['period' => $period, 'label' => 'Month of the review'])
                @if (request()->hasAny(['engineer', 'month', 'from', 'to']))
                    <div class="col-auto"><a href="{{ route('feedback.index', ['tab' => $tab]) }}" class="btn btn-link px-1">Clear</a></div>
                @endif
            </form>
        @endif
        <div class="seg">
            <a href="{{ request()->fullUrlWithQuery(['tab' => null, 'page' => null]) }}" class="{{ $tab === 'waiting' ? 'active' : '' }}">Waiting <span class="count">{{ $waitingCount }}</span></a>
            <a href="{{ request()->fullUrlWithQuery(['tab' => 'given', 'page' => null]) }}" class="{{ $tab === 'given' ? 'active' : '' }}">Given <span class="count">{{ $count }}</span></a>
        </div>
    </div>

    @if ($tab === 'waiting')
        @forelse ($waiting as $deal)
            <div class="list-row">
                <div class="grow">
                    <a href="{{ route('deals.show', $deal) }}" class="title row-link">{{ $deal->customer->display_name }}</a>
                    <div class="sub">{{ $deal->customer->address ?: 'No address' }}@if ($deal->customer->district), {{ $deal->customer->district }}@endif</div>
                    <div class="sub">
                        {{ $deal->status === \App\Enums\DealStatus::InProgress ? 'Installing now' : 'Installed '.$deal->installed_at?->format('d M') }}
                        @if ($engineers) · {{ $deal->engineer?->name ?? '-' }}@endif
                    </div>
                </div>
                <div class="text-end">
                    <a href="{{ route('feedback.show', $deal) }}" class="btn btn-sm btn-primary">{!! icon('send') !!} Get feedback</a>
                </div>
            </div>
        @empty
            <div class="empty">{!! icon('check-circle') !!}<div>No install is waiting for feedback.</div></div>
        @endforelse
        @if ($waiting->hasPages())
            <div class="card-footer d-flex"><div class="ms-auto">{{ $waiting->onEachSide(1)->links() }}</div></div>
        @endif
    @else
        @forelse ($reviews as $review)
            <div class="list-row">
                <div class="grow">
                    <a href="{{ auth()->user()->isViewOnly() ? route('deals.show', $review->deal_id) : route('feedback.show', $review->deal_id) }}" class="title row-link">{{ $review->deal->customer->display_name }}</a>
                    @if ($review->comment)<div class="review-quote small" lang="bn">{{ $review->comment }}</div>@endif
                    <div class="sub">{{ dhaka_time($review->submitted_at) }} · {{ $review->deal->reference }}@if ($engineers) · {{ $review->engineer?->name ?? '-' }}@endif</div>
                </div>
                <span class="d-inline-flex align-items-center gap-1 text-nowrap">@include('reviews.partials.stars', ['value' => $review->average()]) <span class="num small">{{ number_format($review->average(), 1) }}</span></span>
            </div>
        @empty
            <div class="empty">{!! icon('star') !!}<div>No feedback yet.</div></div>
        @endforelse
        @if ($reviews->hasPages())
            <div class="card-footer d-flex"><div class="ms-auto">{{ $reviews->onEachSide(1)->links() }}</div></div>
        @endif
    @endif
</div>
@endsection
