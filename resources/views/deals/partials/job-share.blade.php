{{--
    "Send to engineer": the install requirement as a WhatsApp message, previewed,
    sent to the engineer's number (or any number typed in), or copied.
    Uses Alpine jobShare in ui.js. jobMessageHtml escapes every line itself.
--}}
@php $crew = $deal->crew(); @endphp
<div x-data="jobShare" class="d-contents">
    <button type="button" class="btn btn-outline-secondary" @click="open">{!! icon('whatsapp') !!} Send to {{ $crew?->name ?? 'engineer' }}</button>
    <dialog class="crm-modal job-modal" aria-labelledby="job-title-{{ $deal->id }}">
        <div class="crm-modal-form">
            <header class="crm-modal-head">
                <div class="min-w-0">
                    <h2 class="crm-modal-title" id="job-title-{{ $deal->id }}">Send install details</h2>
                    <div class="crm-modal-sub">{{ $deal->reference }} · {{ $deal->customer->display_name }}</div>
                </div>
                <button type="button" class="icon-btn" @click="close" aria-label="Close">{!! icon('x') !!}</button>
            </header>
            <div class="crm-modal-body">
                <label class="form-label" for="job-phone-{{ $deal->id }}">WhatsApp number</label>
                <input type="tel" class="form-control" id="job-phone-{{ $deal->id }}" value="{{ $crew?->phone }}" inputmode="tel" placeholder="01XXXXXXXXX" data-job-phone>
                @if ($crew && ! $crew->phone)
                    <div class="form-hint">{{ $crew->name }} has no phone number in the CRM. Type it here, or add it under Team.</div>
                @endif
                <div class="form-label mt-3 mb-1">Message</div>
                <div class="wa-bubble">{!! $deal->jobMessageHtml() !!}</div>
                <textarea class="visually-hidden" aria-hidden="true" tabindex="-1" data-job-text>{{ $deal->jobMessage() }}</textarea>
            </div>
            <footer class="crm-modal-foot">
                <button type="button" class="btn btn-outline-secondary" @click="copy">{!! icon('clipboard') !!} Copy text</button>
                <button type="button" class="btn btn-primary" @click="send">{!! icon('whatsapp') !!} Open WhatsApp</button>
            </footer>
        </div>
    </dialog>
</div>
