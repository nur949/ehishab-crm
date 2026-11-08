<!doctype html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>ইন্সটলেশন রিভিউ | {{ setting('site_name', config('app.name')) }}</title>
    <link rel="icon" type="image/png" href="{{ favicon_url() }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0/dist/css/tabler.min.css">
    <link rel="stylesheet" href="{{ asset('assets/app/app.css') }}?v={{ filemtime(public_path('assets/app/app.css')) }}">
</head>
<body class="review-page">
<main class="review-wrap">
    <img src="{{ logo_url() }}" alt="{{ setting('site_name', config('app.name')) }}" class="review-logo">
    <section class="review-card">
        <div class="review-done">
            <span class="review-done-icon is-quiet" aria-hidden="true">{!! icon('clock') !!}</span>
            <h1>এই লিংকটি আর চালু নেই।</h1>
            <p>লিংকটি ভুল অথবা পুরনো। আপনার ইঞ্জিনিয়ারের কাছ থেকে নতুন লিংক নিন।</p>
        </div>
    </section>
    <p class="review-foot">Developed by Fara IT Fusion Ltd.</p>
</main>
</body>
</html>
