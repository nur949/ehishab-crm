{{-- One install on the Installations page. Carries deals/partials/row-data, so "Set date" and "Assign" open the shared status popup. --}}
@php
    use App\Enums\DealStatus;
    $me = auth()->user();
    $date = $deal->install_date;
    $late = $date && $date->lt(today()) && in_array($deal->status, [DealStatus::Scheduled, DealStatus::Pending], true);
    $when = match (true) {
        $deal->status === DealStatus::Installed => $deal->installed_at?->format('D, d M') ?? '-',
        $deal->status === DealStatus::Cancelled => 'Cancelled '.$deal->updated_at->format('d M'),
        $deal->status === DealStatus::InProgress => 'Installing now',
        ! $date => 'No date',
        $date->isToday() => 'Today',
        $date->isTomorrow() => 'Tomorrow',
        default => $date->format('D, d M'),
    };
    $next = $deal->status === DealStatus::Scheduled ? DealStatus::InProgress : DealStatus::Installed;
    $canMove = in_array($deal->status, [DealStatus::Scheduled, DealStatus::InProgress], true) && $me->can('changeStatus', [$deal, $next]);
    $canSchedule = in_array($deal->status, [DealStatus::Pending, DealStatus::Scheduled, DealStatus::OnHold], true) && $me->can('changeStatus', [$deal, DealStatus::Scheduled]);
@endphp
<div class="job {{ $late ? 'is-late' : '' }}" @include('deals.partials.row-data', ['deal' => $deal])>
    <div class="job-when">
        <span class="job-date {{ $late ? 'late' : '' }}">{{ $when }}</span>
        @if ($late)
            <span class="sub text-danger">{{ (int) $date->diffInDays(today()) }} {{ \Illuminate\Support\Str::plural('day', (int) $date->diffInDays(today())) }} late</span>
        @elseif ($deal->status === DealStatus::Pending)
            <span class="sub">Sold {{ $deal->sale_date->format('d M') }}</span>
        @endif
    </div>
    <div class="job-main">
        <a href="{{ route('deals.show', $deal) }}" class="title row-link">{{ $deal->customer->display_name }}</a>
        <div class="sub">{{ $deal->customer->address ?: 'No address' }}@if ($deal->customer->district), {{ $deal->customer->district }}@endif</div>
        <div class="job-meta">
            @if ($deal->customer->phone)<a href="tel:{{ $deal->customer->phone }}" class="phone-link">{!! icon('phone') !!} {{ $deal->customer->phone }}</a>@endif
            @if ($deal->items->isNotEmpty())<span>{{ $deal->items->map(fn ($i) => $i->name.($i->quantity > 1 ? ' x'.$i->quantity : ''))->implode(', ') }}</span>@endif
            <span>Sold {{ $deal->sale_date->format('d M') }} by {{ $deal->seller?->name ?? '-' }}</span>
            <span>{{ money($deal->total) }}@if ($deal->status !== DealStatus::Cancelled) · @if ($deal->due > 0)<span class="text-danger">Due {{ money($deal->due) }}</span>@else Paid @endif @endif</span>
        </div>
        @include('deals.partials.notes', ['deal' => $deal])
        @if ($deal->status === DealStatus::Cancelled && $deal->cancel_reason)<div class="job-note is-cancelled">Cancelled: {{ $deal->cancel_reason }}</div>@endif
    </div>
    <div class="job-who">
        {{-- The chip is the status menu, as on the sales list. --}}
        @include('deals.partials.status-menu', ['deal' => $deal, 'statuses' => collect(DealStatus::cases())->filter(fn ($s) => $me->can('changeStatus', [$deal, $s]))])
        @if ($deal->engineer)
            <span class="sub">{{ $deal->engineer->name }}</span>
        @elseif ($deal->awaitsEngineer())
            <span class="sub">Offered to {{ $deal->offeredTo()?->name }}</span>
            {!! chip($deal->assignment->status) !!}
        @else
            <span class="sub">No engineer</span>
        @endif
    </div>
    <div class="job-actions">
        @can('respondToAssignment', $deal)
            @include('deals.partials.assignment-answer', ['deal' => $deal])
        @endcan
        @if ($canMove)
            <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('deals.status', $deal) }}"
                  @if ($next === DealStatus::Installed) data-confirm="Mark {{ $deal->customer->display_name }} as installed today?" data-confirm-label="Mark installed" @endif>
                @csrf @method('PUT')
                <input type="hidden" name="status" value="{{ $next->value }}">
                @if ($next === DealStatus::Installed)<input type="hidden" name="installed_at" value="{{ today()->toDateString() }}">@endif
                <button type="submit" class="btn btn-sm {{ $next === DealStatus::Installed ? 'btn-primary' : 'btn-outline-secondary' }}">{!! icon($next === DealStatus::Installed ? 'check' : 'play') !!} {{ $next === DealStatus::Installed ? 'Mark installed' : 'Start install' }}</button>
            </form>
        @endif
        @if ($deal->finishesByReview() && $deal->engineer_id === $me->id)
            <a href="{{ route('deals.show', $deal) }}#finish-install" class="btn btn-sm btn-primary">{!! icon('check') !!} Finish install</a>
        @endif
        @if ($deal->status === DealStatus::Cancelled && $me->can('changeStatus', [$deal, DealStatus::Pending]))
            <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('deals.status', $deal) }}" data-confirm="Restore {{ $deal->customer->display_name }}? It goes back to Pending." data-confirm-label="Restore sale">
                @csrf @method('PUT')
                <input type="hidden" name="status" value="pending">
                <input type="hidden" name="note" value="Restored after cancelling.">
                <button type="submit" class="btn btn-sm btn-outline-secondary">{!! icon('refresh') !!} Restore</button>
            </form>
        @endif
        @if ($canSchedule)
            <button type="button" class="btn btn-sm btn-outline-secondary" data-status="scheduled" data-label="{{ $deal->status === DealStatus::Scheduled ? 'Change install date or engineer' : 'Set the install date' }}" @click="openStatus">{!! icon('calendar') !!} {{ $deal->status === DealStatus::Scheduled ? 'Change' : 'Set date' }}</button>
        @endif
        @php $crew = $deal->crew(); @endphp
        @if ($me->runsInstalls() && ! $me->isViewOnly() && $crew?->phone && $deal->status->isOpen())
            <a href="{{ whatsapp_url($crew->phone, $deal->jobMessage()) }}" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" aria-label="Send to {{ $crew->name }} on WhatsApp" title="Send to {{ $crew->name }} on WhatsApp">{!! icon('whatsapp') !!}<span class="d-lg-none">Send to {{ $crew->name }}</span></a>
        @endif
    </div>
</div>
