{{-- What the devices of this sale cost from suppliers, and what is still owed. --}}
@php $bought = (float) $purchases->sum('total'); @endphp
<div class="card mt-3">
    <div class="card-header flex-wrap gap-2">
        <h3 class="card-title">Device purchase</h3>
        <a href="{{ route('purchases.create', ['deal' => $deal->id]) }}" class="btn btn-sm btn-outline-secondary ms-auto">{!! icon('plus') !!} Record purchase</a>
    </div>
    @forelse ($purchases as $p)
        <div class="list-row">
            <div class="grow">
                <a href="{{ route('purchases.show', $p) }}" class="title row-link">{{ $p->reference }} · {{ $p->supplier->name }}</a>
                <div class="sub">Bought {{ day($p->purchased_on) }} for {{ money($p->total) }}</div>
            </div>
            <div class="text-end">
                @if ($p->due > 0)
                    <span class="date-tag {{ $deal->status->isOpen() ? '' : 'late' }}">Owed {{ money($p->due) }}</span>
                @else
                    <span class="date-tag">Paid</span>
                @endif
            </div>
        </div>
    @empty
        <div class="card-body small text-secondary">No supplier purchase recorded for this sale.@if ((float) $deal->hardware_total > 0) Devices sold for {{ money($deal->hardware_total) }}.@endif</div>
    @endforelse
    @if ($purchases->isNotEmpty() && (float) $deal->hardware_total > 0)
        @php $margin = (float) $deal->hardware_total - $bought; @endphp
        <div class="card-body border-top small">
            Devices sold for {{ money($deal->hardware_total) }}, bought for {{ money($bought) }}:
            <strong class="{{ $margin < 0 ? 'text-danger' : '' }}">{{ $margin < 0 ? 'loss' : 'margin' }} {{ money(abs($margin)) }}</strong>.
        </div>
    @endif
</div>
