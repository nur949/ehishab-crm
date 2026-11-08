{{-- Client name, shop and phone in one table cell. --}}
<div class="cell-main text-break-all">{{ $customer?->business_name ?: $customer?->owner_name ?: 'Unnamed client' }}</div>
<div class="cell-sub text-break-all">
    @if ($customer?->business_name && $customer?->owner_name){{ $customer->owner_name }} · @endif{{ $customer?->phone }}
</div>
