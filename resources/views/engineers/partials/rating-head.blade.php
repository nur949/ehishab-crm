{{-- Client rating out of 5 under the engineer's name, and the incentive for the month shown. --}}
@php
    $month = $period->name();
    $stars = \App\Support\Incentive::MAX_STARS;
    $bar = 'Incentive at '.number_format($incentive['threshold'], 1).' and above'.($incentive['min_reviews'] > 1 ? ', from '.$incentive['min_reviews'].' reviews' : '').'.';
@endphp
<div class="rating-head">
    <div class="rating-score">
        <span class="rating-num">{{ $ratings['stars'] === null ? '-' : number_format($ratings['stars'], 1) }}</span><span class="rating-of">/ {{ $stars }}</span>
    </div>
    <div class="min-w-0">
        @include('reviews.partials.stars', ['value' => $ratings['stars'] ?? 0])
        <div class="small text-secondary">{{ $ratings['count'] ? 'Client rating from '.$ratings['count'].' '.\Illuminate\Support\Str::plural('review', $ratings['count']) : 'No client reviews yet' }}</div>
    </div>
</div>
<div class="incentive-line {{ $incentive['earned'] ? 'is-earned' : '' }}">
    <span aria-hidden="true">{!! icon($incentive['earned'] ? 'award' : 'target') !!}</span>
    <span>
        @if ($incentive['earned'])
            <strong>Incentive earned for {{ $month }}@if ($incentive['amount']): {{ money($incentive['amount']) }}@endif</strong>
            <span class="d-block">{{ number_format($incentive['rating'], 1) }} / {{ $stars }} from {{ $incentive['reviews'] }} {{ \Illuminate\Support\Str::plural('review', $incentive['reviews']) }}.</span>
        @elseif ($incentive['rating'] !== null)
            <strong>{{ $month }}: {{ number_format($incentive['rating'], 1) }} / {{ $stars }}</strong>
            <span class="d-block">{{ $bar }}@if ($incentive['reviews'] < $incentive['min_reviews']) {{ $incentive['reviews'] }} so far.@endif</span>
        @else
            <strong>No reviews in {{ $month }} yet</strong>
            <span class="d-block">{{ $bar }}</span>
        @endif
    </span>
</div>
