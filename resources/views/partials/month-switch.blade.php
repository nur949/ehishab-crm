{{--
    Month stepper with a date range picker; keeps the other query filters. $inCard (a switch inside one
    card, not for the whole page) keeps the page number and the scroll position.
--}}
@php
    $inCard ??= false;
    $keep = $inCard ? [] : ['page' => null];
    $noRange = ['from' => null, 'to' => null];
    $suffix = $inCard ? '-card' : '';
@endphp
<div class="period-switch">
    @if ($period->isRange)
        <nav class="month-switch is-range" aria-label="Date range">
            <span class="current">{{ $period->label() }}</span>
            <a href="{{ request()->fullUrlWithQuery($noRange + ['month' => $period->end->format('Y-m')] + $keep) }}" aria-label="Back to months" title="Back to months" @if ($inCard) data-keep-scroll @endif>{!! icon('x') !!}</a>
        </nav>
    @else
        <nav class="month-switch" aria-label="Month">
            <a href="{{ request()->fullUrlWithQuery(['month' => $period->previous()] + $noRange + $keep) }}" aria-label="Previous month" @if ($inCard) id="month-prev" data-keep-scroll @endif>{!! icon('chevron-left') !!}</a>
            <span class="current">{{ $period->label() }}</span>
            @if ($next = $period->next())
                <a href="{{ request()->fullUrlWithQuery(['month' => $next] + $noRange + $keep) }}" aria-label="Next month" @if ($inCard) id="month-next" data-keep-scroll @endif>{!! icon('chevron-right') !!}</a>
            @else
                <span class="disabled" aria-hidden="true">{!! icon('chevron-right') !!}</span>
            @endif
        </nav>
    @endif
    <details class="range-pick">
        <summary class="btn btn-outline-secondary" title="Pick any dates">{!! icon('calendar') !!}<span>Dates</span></summary>
        <form method="GET" class="range-pop">
            @foreach (request()->except(['month', 'from', 'to', 'page']) as $key => $value)
                @if (is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
            @endforeach
            <x-date-pick name="from" :id="'range-from'.$suffix" placeholder="From" :value="$period->isRange ? $period->start : null" required />
            <x-date-pick name="to" :id="'range-to'.$suffix" placeholder="To" :value="$period->isRange ? $period->end : null" />
            <button type="submit" class="btn btn-primary justify-content-center">Show</button>
        </form>
    </details>
</div>
