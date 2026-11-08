{{--
    The notes on a sale, kept in sight on every list: what the client said about the install,
    the office note and the latest follow-up. The follow-up shows only where the list loaded it.
--}}
@php
    $followUp = $deal->relationLoaded('latestFollowUp') ? $deal->latestFollowUp : null;
    $short = fn (?string $text) => \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', trim((string) $text)), 160);
@endphp
@if ($deal->install_note || $deal->notes || $followUp)
    <div class="sale-notes">
        @if ($deal->install_note)
            <p class="sale-note is-install" title="{{ $deal->install_note }}"><span class="sale-note-tag">Install</span><span class="sale-note-text">{{ $short($deal->install_note) }}</span></p>
        @endif
        @if ($deal->notes)
            <p class="sale-note" title="{{ $deal->notes }}"><span class="sale-note-tag">Note</span><span class="sale-note-text">{{ $short($deal->notes) }}</span></p>
        @endif
        @if ($followUp)
            <p class="sale-note is-follow" title="{{ dhaka_time($followUp->created_at) }}"><span class="sale-note-tag">{{ $followUp->user?->name ?? 'Update' }}</span><span class="sale-note-text">{{ $short($followUp->body) }} <span class="sale-note-when">{{ $followUp->created_at->diffForHumans(null, true) }} ago</span></span></p>
        @endif
    </div>
@endif
