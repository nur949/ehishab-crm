{{-- The engineer's last step: the client scans or opens the link, and their review submits the install. --}}
<script defer src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js" integrity="sha384-8FWZA6BGMXhsfO+BLtrJK0We6gg5o1JyO8xQm6peWDEUs17ACA5ziE/NIAkl9z2k" crossorigin="anonymous" nonce="{{ $cspNonce ?? '' }}"></script>
<div class="card mb-3 finish-card" id="finish-install" x-data="finishInstall" data-url="{{ $review->url() }}" data-check="{{ route('deals.review-status', $deal, false) }}" data-text="{{ $review->shareText() }}">
    <div class="finish-qr" data-qr role="img" aria-label="QR code of the review link"></div>
    <div class="finish-body">
        @if ($deal->finishesByReview())
            <h2 class="finish-title">Finish this install</h2>
            <p class="finish-text">Ask {{ $deal->customer->display_name }} to scan this with their phone camera, or send them the link. The install is submitted as soon as they give their review.</p>
        @else
            <h2 class="finish-title">Get the client's feedback</h2>
            <p class="finish-text">Ask {{ $deal->customer->display_name }} to scan this with their phone camera, or send them the link. They rate each question out of 5 stars, in Bangla.</p>
        @endif
        <div class="finish-actions">
            <button type="button" class="btn btn-primary" @click="share">{!! icon('send') !!} Share link</button>
            @if ($deal->customer->phone)
                <a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="{{ whatsapp_url($deal->customer->phone, $review->shareText()) }}">{!! icon('whatsapp') !!} WhatsApp</a>
            @endif
            <button type="button" class="btn btn-outline-secondary" @click="copy">{!! icon('clipboard') !!} Copy</button>
        </div>
        <label class="visually-hidden" for="finish-link">Review link</label>
        <input class="form-control finish-link" id="finish-link" value="{{ $review->url() }}" readonly data-copy-text>
        <p class="finish-wait" aria-live="polite"><span class="dot yellow" aria-hidden="true"></span> Waiting for the client's review.</p>
        @if ($deal->finishesByReview())
            <p class="form-hint mb-0">{{ auth()->user()->runsInstalls() ? 'Client cannot review? Set the status to Installed yourself.' : 'Client cannot review? Ask the office to mark it installed.' }}</p>
        @endif
    </div>
</div>
