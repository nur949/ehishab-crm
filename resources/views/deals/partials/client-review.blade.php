{{-- After the install: the review link for the client, or what they said. --}}
<div class="card mt-3 review-box">
    <div class="card-header flex-wrap gap-2">
        <h3 class="card-title">Client review</h3>
        @if ($review->submitted_at)
            <span class="ms-auto d-inline-flex align-items-center gap-2">@include('reviews.partials.stars', ['value' => $review->average()]) <strong>{{ number_format($review->average(), 1) }}</strong></span>
        @else
            <span class="ms-auto small text-secondary">Not given yet</span>
        @endif
    </div>
    @if ($review->submitted_at)
        <dl class="review-scores">
            @foreach (\App\Models\InstallReview::QUESTIONS as $key => [$label])
                {{-- Reviews from before a question was added have no answer to it. --}}
                @continue($review->{$key} === null)
                <div><dt>{{ $label }}</dt><dd>@include('reviews.partials.stars', ['value' => $review->{$key}]) <span class="num">{{ $review->{$key} }}</span></dd></div>
            @endforeach
        </dl>
        <div class="card-body">
            @if ($review->comment)
                <blockquote class="review-quote" lang="bn">{{ $review->comment }}</blockquote>
            @endif
            <div class="small text-secondary">Given {{ dhaka_time($review->submitted_at) }}@if ($review->engineer) · install by {{ $review->engineer->name }}@endif</div>
        </div>
    @else
        <div class="card-body" x-data="copyLink">
            <p class="form-hint mt-0 mb-2">Send this link to the client when the install is done. They rate the software, the training and the install, in Bangla, without signing in. The link works once.</p>
            <label class="visually-hidden" for="review-link">Review link</label>
            <div class="review-link-row">
                <input class="form-control" id="review-link" value="{{ $review->url() }}" readonly data-copy-text>
                <button type="button" class="btn btn-outline-secondary" @click="copy">{!! icon('clipboard') !!} Copy</button>
                @if ($deal->customer->phone)
                    <a class="btn btn-primary" target="_blank" rel="noopener"
                       href="{{ whatsapp_url($deal->customer->phone, $review->shareText()) }}">{!! icon('whatsapp') !!} Send on WhatsApp</a>
                @endif
            </div>
        </div>
    @endif
</div>
