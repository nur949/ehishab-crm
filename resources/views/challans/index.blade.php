@extends('layouts.app')
@section('title', 'Supplier challan')
@section('pretitle', 'Device lists per install, sent on WhatsApp')
@section('content')
@include('suppliers.partials.nav')
@if ($suppliers->isEmpty())
    <div class="card mb-3"><div class="card-body">No supplier yet. <a href="{{ route('resource.create', 'suppliers') }}">Add a supplier with their WhatsApp number</a> to send a challan.</div></div>
@else
    <ul class="supplier-strip mb-3" aria-label="Suppliers">
        @foreach ($suppliers as $supplier)
            <li>
                <span class="fw-medium">{{ $supplier->name }}</span>
                @if ($supplier->phone)
                    <a href="tel:{{ $supplier->phone }}" class="phone-link">{!! icon('phone') !!} {{ $supplier->phone }}</a>
                @else
                    <span class="text-danger">No phone, cannot get a challan</span>
                @endif
            </li>
        @endforeach
    </ul>
@endif

<div class="card">
    <div class="card-body border-bottom">
        <form method="GET" class="mb-3">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label class="visually-hidden" for="q">Search</label>
            <div class="input-icon challan-search">
                <span class="input-icon-addon">{!! icon('search') !!}</span>
                <input type="search" class="form-control" id="q" name="q" value="{{ request('q') }}" data-live autocomplete="off" placeholder="Client, shop, phone or S-00012">
            </div>
        </form>
        <div class="seg">
            <a href="{{ request()->fullUrlWithQuery(['tab' => null, 'page' => null]) }}" class="{{ $tab === 'send' ? 'active' : '' }}">To send <span class="count">{{ $counts['send'] }}</span></a>
            <a href="{{ request()->fullUrlWithQuery(['tab' => 'sent', 'page' => null]) }}" class="{{ $tab === 'sent' ? 'active' : '' }}">Sent <span class="count">{{ $counts['sent'] }}</span></a>
            <a href="{{ request()->fullUrlWithQuery(['tab' => 'received', 'page' => null]) }}" class="{{ $tab === 'received' ? 'active' : '' }}">Received <span class="count">{{ $counts['received'] }}</span></a>
            <a href="{{ request()->fullUrlWithQuery(['tab' => 'all', 'page' => null]) }}" class="{{ $tab === 'all' ? 'active' : '' }}">All with devices</a>
        </div>
    </div>

    @forelse ($deals as $deal)
        @php
            $last = $deal->challan;
            $chosen = $last?->supplier_id ?? $deal->purchases->first()?->supplier_id ?? $lastSupplier;
            $place = $deal->customer->address ?: $deal->customer->district;
        @endphp
        <article class="challan" x-data="challanSend" data-record="{{ route('challans.store', $deal, false) }}" data-status="{{ route('challans.status', $deal, false) }}" data-message="{{ \App\Models\DeviceChallan::message($deal) }}">
            <div class="challan-who">
                <a href="{{ route('deals.show', $deal) }}" class="title row-link">{{ $deal->customer->display_name }}</a>
                <div class="sub">{{ $deal->reference }}@if ($place) · {{ $place }}@endif</div>
                <div class="challan-when">
                    {!! $deal->statusChip() !!}
                    @if ($last?->received_at)
                        <span class="chip chip-ok">Device received</span>
                    @elseif ($last)
                        <span class="chip chip-warn">Challan sent</span>
                    @else
                        <span class="chip chip-muted">Not sent</span>
                    @endif
                    <span class="sub">{{ $deal->install_date ? 'Install '.$deal->install_date->format('d M') : 'No install date' }}@if ($deal->engineer) · {{ $deal->engineer->name }}@endif</span>
                </div>
            </div>

            <table class="challan-items">
                <thead><tr><th scope="col">Device</th><th scope="col" class="num">Qty</th></tr></thead>
                <tbody>
                @foreach ($deal->items as $item)
                    <tr><td>{{ $item->name }}</td><td class="num">{{ $item->quantity }}</td></tr>
                @endforeach
                </tbody>
            </table>

            <div class="challan-send">
                @if ($deal->status->isOpen())
                <label class="form-label small text-secondary mb-1" for="supplier-{{ $deal->id }}">Send to</label>
                <select class="form-select" id="supplier-{{ $deal->id }}" data-supplier>
                    <option value="">Pick a supplier</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" data-phone="{{ $supplier->phone }}" @selected($chosen === $supplier->id)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
                <label class="form-label small text-secondary mb-1 mt-2" for="status-{{ $deal->id }}">Status</label>
                <select class="form-select" id="status-{{ $deal->id }}" data-challan-status @change="changeStatus">
                    <option value="not_sent" @selected(! $last)>Not sent</option>
                    <option value="sent" @selected($last && ! $last->received_at)>Challan sent</option>
                    <option value="received" @selected($last?->received_at)>Device received</option>
                </select>
                <label class="form-label small text-secondary mb-1 mt-2" for="note-{{ $deal->id }}">Note or instruction for the supplier</label>
                <textarea class="form-control" id="note-{{ $deal->id }}" rows="2" maxlength="1000" placeholder="Deliver by Sunday. Send with the engineer." data-challan-note @input="preview">{{ $last?->note ?? setting('challan_note') }}</textarea>
                <button type="button" class="btn {{ $last ? 'btn-outline-secondary' : 'btn-primary' }} w-100 justify-content-center mt-2" @click="send" :disabled="busy">{!! icon('whatsapp') !!} {{ $last ? 'Send again' : 'Send on WhatsApp' }}</button>
                @endif
                @if ($last)
                    <p class="challan-sent">Sent to {{ $last->supplier->name }}, {{ dhaka_time($last->created_at) }}@if ($last->sender) by {{ $last->sender->name }}@endif</p>
                    @if ($last->received_at)
                        <p class="challan-sent">Received {{ dhaka_time($last->received_at) }}@if ($last->receiver) by {{ $last->receiver->name }}@endif</p>
                    @endif
                @endif
                {{-- Bought on due: the package waits here until it is paid, usually after the install. --}}
                <div class="challan-bought">
                    @forelse ($deal->purchases as $purchase)
                        <div class="challan-bought-row">
                            <a href="{{ route('purchases.show', $purchase) }}" class="row-link">{{ $purchase->supplier->name }}, {{ money($purchase->total) }}</a>
                            @if ($purchase->due > 0)
                                <span class="text-danger fw-medium">Due {{ money($purchase->due) }}</span>
                                <a href="{{ route('purchases.show', $purchase) }}" class="btn btn-sm {{ $deal->status === \App\Enums\DealStatus::Installed ? 'btn-primary' : 'btn-outline-secondary' }}">Pay</a>
                            @else
                                <span class="text-secondary">Paid</span>
                            @endif
                        </div>
                    @empty
                        <a class="small" href="{{ route('purchases.create', array_filter(['deal' => $deal->id, 'supplier' => $last?->supplier_id])) }}">Record purchase on due</a>
                    @endforelse
                </div>
                @if ($deal->status->isOpen())
                <a href="{{ route('challans.print', $deal) }}" class="btn btn-sm btn-outline-secondary mt-2" target="_blank" rel="noopener" data-no-ajax>{!! icon('printer') !!} Print challan</a>
                <details class="challan-preview">
                    <summary class="small text-secondary">See the message</summary>
                    <label class="visually-hidden" for="challan-text-{{ $deal->id }}">Challan message</label>
                    <textarea class="form-control mt-2" id="challan-text-{{ $deal->id }}" rows="12" readonly data-challan-text></textarea>
                </details>
                @endif
            </div>
        </article>
    @empty
        <div class="empty">{!! icon('truck') !!}<div>{{ match ($tab) { 'send' => 'Every open install with devices has had its challan.', 'sent' => 'No install is waiting for its devices.', 'received' => 'No devices marked as received yet.', default => 'No sale has devices.' } }}</div></div>
    @endforelse
    @if ($deals->hasPages())
        <div class="card-footer d-flex"><div class="ms-auto">{{ $deals->onEachSide(1)->links() }}</div></div>
    @endif
</div>
@endsection
