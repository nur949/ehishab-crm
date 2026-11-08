{{-- Row actions for one sale: "Update" opens the note popup straight away; the status is changed from the status chip. --}}
@php $phone = $deal->customer?->phone; @endphp
<div class="row-actions">
    @if ($canNote)
        <button type="button" class="btn btn-sm btn-outline-secondary" aria-label="Update" title="Add a note" data-label="Add a note" @click="openNote">{!! icon('file-text') !!}<span>Update</span></button>
    @endif
    @if ($phone)
        <a href="tel:{{ $phone }}" class="btn btn-sm btn-outline-secondary" aria-label="Call {{ $phone }}" title="Call {{ $phone }}">{!! icon('phone') !!}<span class="d-md-none">Call</span></a>
        {{-- Hidden on laptop widths so the row fits at 1280px; the sale page always has WhatsApp. --}}
        <a href="{{ whatsapp_url($phone) }}" class="btn btn-sm btn-outline-secondary d-md-none d-xxl-inline-flex" target="_blank" rel="noopener" aria-label="WhatsApp {{ $phone }}" title="WhatsApp {{ $phone }}">{!! icon('whatsapp') !!}<span class="d-md-none">WhatsApp</span></a>
    @endif
</div>
