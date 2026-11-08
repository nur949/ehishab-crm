<!doctype html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>ইন্সটলেশন রিভিউ | {{ setting('site_name', config('app.name')) }}</title>
    <link rel="icon" type="image/png" href="{{ favicon_url() }}">
    <meta name="theme-color" content="#9446cf">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0/dist/css/tabler.min.css">
    <link rel="stylesheet" href="{{ asset('assets/app/app.css') }}?v={{ filemtime(public_path('assets/app/app.css')) }}">
</head>
<body class="review-page">
@php
    $c = $deal->customer;
    $words = [1 => 'খুব খারাপ', 2 => 'খারাপ', 3 => 'মোটামুটি', 4 => 'ভালো', 5 => 'খুব ভালো'];
@endphp
<main class="review-wrap">
    <img src="{{ logo_url() }}" alt="{{ setting('site_name', config('app.name')) }}" class="review-logo">

    <section class="review-card">
        @if ($review->submitted_at)
            <div class="review-done">
                <span class="review-done-icon" aria-hidden="true">{!! icon('check-circle') !!}</span>
                <h1>ধন্যবাদ, আপনার রিভিউ আমরা পেয়েছি।</h1>
                <p>আপনার মতামত আমাদের সার্ভিস আরও ভালো করতে সাহায্য করবে। কোনো সমস্যা হলে আমাদের সাপোর্ট টিমকে জানাবেন।</p>
            </div>
            <dl class="review-given">
                @foreach (\App\Models\InstallReview::QUESTIONS as $key => [$label, $question])
                    @continue($review->{$key} === null)
                    <div>
                        <dt>{{ $question }}</dt>
                        <dd>@include('reviews.partials.stars', ['value' => $review->{$key}]) <span>{{ $words[$review->{$key}] }}</span></dd>
                    </div>
                @endforeach
                @if ($review->comment)
                    <div><dt>আপনার মতামত</dt><dd class="review-comment">{{ $review->comment }}</dd></div>
                @endif
            </dl>
        @elseif (! $deal->acceptsReview())
            <div class="review-done">
                <span class="review-done-icon is-quiet" aria-hidden="true">{!! icon('clock') !!}</span>
                <h1>এই লিংকটি এখন চালু নেই।</h1>
                <p>ইন্সটলেশন শেষ হলে আপনার ইঞ্জিনিয়ার আবার লিংক দেবেন।</p>
            </div>
        @else
            <h1>আপনার ইন্সটলেশন কেমন হলো?</h1>
            <p class="review-for">
                <strong>{{ $c->display_name }}</strong>
                @if ($deal->installed_at)<span>ইন্সটল হয়েছে {{ $deal->installed_at->format('d/m/Y') }}</span>@endif
                @if ($deal->engineer)<span>ইঞ্জিনিয়ার: {{ $deal->engineer->name }}</span>@endif
            </p>
            <p class="review-hint">প্রতিটি প্রশ্নে ১ থেকে ৫ স্টার দিন। ১ মানে খুব খারাপ, ৫ মানে খুব ভালো।</p>

            @auth
                <div class="review-error" role="alert">এই রিভিউ ক্লায়েন্টের নিজের ফোন থেকে দিতে হবে। লিংকটি ক্লায়েন্টকে পাঠান বা QR স্ক্যান করতে দিন।</div>
            @endauth
            @if ($errors->any())
                <div class="review-error" role="alert">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('reviews.store', $review->token) }}">
                @csrf
                @foreach (\App\Models\InstallReview::QUESTIONS as $key => [$label, $question])
                    <fieldset class="rate @error($key) is-invalid @enderror">
                        <legend>{{ $loop->iteration }}. {{ $question }}</legend>
                        <div class="stars">
                            @for ($i = 1; $i <= 5; $i++)
                                <input type="radio" id="{{ $key }}-{{ $i }}" name="{{ $key }}" value="{{ $i }}" @checked((int) old($key) === $i) required>
                                <label for="{{ $key }}-{{ $i }}" title="{{ $words[$i] }}">{!! icon('star') !!}<span class="visually-hidden">{{ $i }} স্টার, {{ $words[$i] }}</span></label>
                            @endfor
                        </div>
                    </fieldset>
                @endforeach

                <div class="rate">
                    <label class="rate-label" for="comment">{{ count(\App\Models\InstallReview::QUESTIONS) + 1 }}. আপনার মতামত <span class="text-secondary fw-normal">(ইচ্ছা হলে)</span></label>
                    <textarea class="form-control" id="comment" name="comment" rows="4" maxlength="2000" placeholder="কী ভালো লেগেছে, কী আরও ভালো হতে পারে, লিখুন।">{{ old('comment') }}</textarea>
                </div>

                <button type="submit" class="btn btn-primary w-100 justify-content-center review-submit">রিভিউ জমা দিন</button>
            </form>
        @endif
    </section>

    <p class="review-foot">Developed by Fara IT Fusion Ltd.</p>
</main>
</body>
</html>
