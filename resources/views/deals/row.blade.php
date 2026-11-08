{{-- One sale in the sales list. Status and notes open the shared popups in deals/partials/sale-modals. --}}
@php
    use App\Enums\DealStatus;
    $me = auth()->user();
    $statuses = collect(DealStatus::cases())->filter(fn ($s) => $me->can('changeStatus', [$deal, $s]));
    $canNote = $me->can('followUp', $deal);
    $c = $deal->customer;
    $district = \App\Support\Districts::of($c);
    $cancelled = $deal->status === DealStatus::Cancelled;
    $paid = $deal->total > 0 ? min(100, round($deal->paid_total / $deal->total * 100)) : 100;
    $late = $deal->install_date && ! $deal->installed_at && $deal->install_date->lt(today()) && $deal->status->isOpen();
    // This year's dates without the year keep the columns narrow; the full date is in the tooltip.
    $short = fn ($date) => $date->format($date->isCurrentYear() ? 'd M' : 'd M Y');
@endphp
<tr class="sale-row st-{{ $deal->status->tone() }}" @include('deals.partials.row-data', ['deal' => $deal])>
    <td class="text-nowrap mo-b">
        <a href="{{ route('deals.show', $deal) }}" class="sale-ref row-link">{{ $deal->reference }}</a>
        <div class="cell-sub" title="{{ day($deal->sale_date) }}">{{ $short($deal->sale_date) }}</div>
    </td>
    <td style="min-width:180px;max-width:340px" class="td-full mo-a">
        <a href="{{ route('deals.show', $deal) }}" class="row-link d-block">
            <span class="cell-main d-block text-break-all">{{ $c?->business_name ?: $c?->owner_name ?: 'Unnamed client' }}</span>
            <span class="sale-who">
                @if ($c?->business_name && $c?->owner_name)<span>{{ $c->owner_name }}</span>@endif
                @if ($c?->phone)<span class="sale-phone">{!! icon('phone') !!}{{ $c->phone }}</span>@endif
            </span>
        </a>
        @include('deals.partials.notes', ['deal' => $deal])
    </td>
    <td class="col-place" data-label="Location">
        @if ($district)<span class="place-tag">{!! icon('map-pin') !!}{{ $district }}</span>@endif
        <div class="cell-sub sale-address">{{ $c?->address ?: ($district ? '' : 'No address') }}</div>
    </td>
    <td class="text-nowrap mo-z col-seller" data-label="Sold by">
        @if ($deal->seller)
            <span class="seller-tag"><span class="avatar avatar-xs">{{ initials($deal->seller->name) }}</span>{{ $deal->seller->name }}</span>
        @else
            <span class="text-secondary">-</span>
        @endif
    </td>
    <td class="num" data-label="Total">
        <div>{{ money($deal->total) }}</div>
        @unless ($cancelled)
            <div class="paid-meter" role="img" aria-label="{{ $paid }}% paid" title="{{ $paid }}% paid"><span style="width: {{ $paid }}%"></span></div>
            {{-- Shown where the Due column is left out to fit the table. --}}
            <div class="due-inline {{ $deal->due > 0 ? 'text-danger' : '' }}">{{ $deal->due > 0 ? 'Due '.money($deal->due) : 'Paid' }}</div>
        @endunless
    </td>
    <td data-label="Due" class="num col-due">
        @if ($cancelled)
            <span class="text-secondary">-</span>
        @elseif ($deal->due > 0)
            <span class="text-danger fw-medium">{{ money($deal->due) }}</span>
        @else
            <span class="paid-tag">{!! icon('check') !!}Paid</span>
        @endif
    </td>
    <td class="text-nowrap" data-label="Install">
        @if ($deal->installed_at)
            <div class="install-when" title="Installed {{ day($deal->installed_at) }}">{!! icon('check-circle') !!}{{ $short($deal->installed_at) }}</div>
        @elseif ($deal->install_date)
            <div class="install-when {{ $late ? 'is-late' : '' }}" title="{{ day($deal->install_date) }}">{!! icon('calendar') !!}{{ $short($deal->install_date) }}@if ($late)<span class="late-tag">late</span>@endif</div>
        @else
            <div class="install-when is-unset">{!! icon('calendar') !!}Not set</div>
        @endif
        @if ($deal->engineer)
            <div class="install-who">{!! icon('wrench') !!}{{ $deal->engineer->name }}</div>
        @elseif ($deal->awaitsEngineer())
            <div class="install-who">{!! icon('wrench') !!}{{ $deal->offeredTo()?->name }} <span class="wait-dot" title="Offered, waiting for the engineer to accept">waiting</span></div>
        @endif
    </td>
    <td class="td-end mo-b">@include('deals.partials.status-menu', ['deal' => $deal, 'statuses' => $statuses])</td>
    <td class="text-nowrap td-actions">@include('deals.partials.actions-menu', ['deal' => $deal, 'canNote' => $canNote])</td>
</tr>
