{{--
    Answer an install offer (respondToAssignment). The engineer it is offered to
    accepts or declines it; a manager records the answer an engineer gave on the
    phone. Needs assignment.engineer loaded.
--}}
@php
    $mine = $deal->isOfferedTo(auth()->user());
    $who = $deal->offeredTo()?->name ?? 'the engineer';
@endphp
<div class="answer-box">
    <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('deals.assignment', $deal) }}">
        @csrf @method('PUT')
        <input type="hidden" name="decision" value="accept">
        <input type="hidden" name="engineer" value="{{ $deal->assignment?->engineer_id }}">
        <button type="submit" class="btn {{ $mine ? 'btn-primary' : 'btn-outline-secondary' }}">{!! icon('check') !!} {{ $mine ? 'Accept' : 'Accepted on phone' }}</button>
    </form>
    <details class="decline-box">
        <summary class="btn btn-outline-secondary">{{ $mine ? 'Decline' : 'Said no' }}</summary>
        <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('deals.assignment', $deal) }}" class="decline-form">
            @csrf @method('PUT')
            <input type="hidden" name="decision" value="decline">
            <input type="hidden" name="engineer" value="{{ $deal->assignment?->engineer_id }}">
            <label class="form-label" for="reply-{{ $deal->id }}">{{ $mine ? "Why can't you take it?" : "Why can't {$who} take it?" }} <span class="text-danger">*</span></label>
            <textarea class="form-control" id="reply-{{ $deal->id }}" name="reply" rows="2" maxlength="500" required placeholder="Booked in Rajshahi that day"></textarea>
            <button type="submit" class="btn btn-outline-danger mt-2">{{ $mine ? 'Decline install' : 'Save the answer' }}</button>
        </form>
    </details>
</div>
