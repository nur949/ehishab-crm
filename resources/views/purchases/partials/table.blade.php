{{-- Purchases, install by install. Needs $purchases (paginated) and $emptyText. --}}
    <div class="table-responsive">
        <table class="table table-vcenter card-table table-cards purchase-table">
            <thead><tr><th>Purchase</th><th>Supplier</th><th>For</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Owed</th><th class="w-1"><span class="visually-hidden">Actions</span></th></tr></thead>
            <tbody>
            @forelse ($purchases as $p)
                @php $now = $p->payableNow(); @endphp
                <tr class="{{ $now ? 'is-owed' : '' }}">
                    <td class="text-nowrap mo-b">
                        <a href="{{ route('purchases.show', $p) }}" class="row-link fw-semibold">{{ $p->reference }}</a>
                        <div class="cell-sub">{{ $p->purchased_on->format('d M Y') }}@if ($p->invoice_no) · {{ $p->invoice_no }}@endif</div>
                    </td>
                    <td class="mo-a" data-label="Supplier">{{ $p->supplier->name }}</td>
                    <td class="td-full" data-label="For" style="min-width:200px">
                        @if ($p->deal)
                            <span class="cell-main">{{ $p->deal->reference }} · {{ $p->deal->customer?->display_name }}</span>
                            <div class="cell-sub">
                                @if ($p->deal->trashed()) Sale deleted
                                @elseif ($p->deal->status === \App\Enums\DealStatus::Installed) Installed {{ $p->deal->installed_at?->format('d M') }}
                                @else {{ $p->deal->status->label() }} @endif
                                · {{ $p->items->map(fn ($i) => $i->quantity.' x '.$i->name)->implode(', ') }}
                            </div>
                        @else
                            <span class="cell-main">Manual purchase</span>
                            <div class="cell-sub">{{ $p->items->map(fn ($i) => $i->quantity.' x '.$i->name)->implode(', ') }}</div>
                        @endif
                    </td>
                    <td class="num" data-label="Total">{{ money($p->total) }}</td>
                    <td class="num" data-label="Paid">{{ money($p->paid_total) }}</td>
                    <td class="num fw-semibold" data-label="Owed">
                        @if ($p->due > 0)
                            <span class="{{ $now ? 'text-danger' : '' }}">{{ money($p->due) }}</span>
                            @if ($p->deal?->status === \App\Enums\DealStatus::Cancelled)<div class="cell-sub text-danger">Sale cancelled</div>@endif
                        @else
                            <span class="text-secondary">Paid</span>
                        @endif
                    </td>
                    <td class="td-end">
                        <a href="{{ route('purchases.show', $p) }}" class="btn btn-sm {{ $now ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $now ? 'Pay' : 'Open' }}</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty-cell"><div class="empty">{!! icon('truck') !!}<div>{{ $emptyText }}</div></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($purchases->hasPages())
        <div class="card-footer d-flex"><div class="ms-auto">{{ $purchases->onEachSide(1)->links() }}</div></div>
    @endif
