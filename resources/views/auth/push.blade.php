<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>Turn on notifications | {{ setting('site_name', config('app.name')) }}</title>
    <link rel="icon" type="image/png" href="{{ favicon_url() }}">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0/dist/css/tabler.min.css">
    <link rel="stylesheet" href="{{ asset('assets/app/app.css') }}?v={{ filemtime(public_path('assets/app/app.css')) }}">
</head>
<body class="review-page">
<main class="review-wrap" x-data="pushGate" data-key="{{ $publicKey }}" data-subscribe="{{ route('push.subscribe', [], false) }}" data-unsupported="{{ route('push.unsupported', [], false) }}">
    <img src="{{ logo_url() }}" alt="{{ setting('site_name', config('app.name')) }}" class="review-logo">

    <section class="review-card push-gate">
        <span class="push-gate-icon" aria-hidden="true">{!! icon('bell') !!}</span>

        <div x-show="isAsking">
            <h1>Turn on notifications</h1>
            <p>New installs, offers, payments and every update reach this device, even when the CRM is closed. The CRM opens once they are on.</p>
            <p class="push-gate-bn" lang="bn">নোটিফিকেশন চালু না করলে সফটওয়্যার ব্যবহার করা যাবে না। নিচের বাটনে চাপ দিয়ে Allow দিন।</p>
            <button type="button" class="btn btn-primary w-100 justify-content-center review-submit" @click="enable" :disabled="busy">{!! icon('bell') !!} Turn on notifications</button>
        </div>

        <div x-show="isDismissed" x-cloak>
            <h1>Press Allow to continue</h1>
            <p>The browser asked, and it was closed without an answer. Press the button and choose Allow.</p>
            <p class="push-gate-bn" lang="bn">আবার চাপ দিয়ে Allow দিন।</p>
            <button type="button" class="btn btn-primary w-100 justify-content-center review-submit" @click="enable" :disabled="busy">{!! icon('bell') !!} Try again</button>
        </div>

        <div x-show="isBlocked" x-cloak>
            <h1>Notifications are blocked</h1>
            <p>This browser was told not to allow them, so the CRM cannot ask again. Allow them here:</p>
            <ol class="push-gate-steps">
                <li>Tap the icon to the left of the address, next to <strong>{{ request()->getHost() }}</strong>.</li>
                <li>Open <strong>Permissions</strong> or <strong>Site settings</strong>.</li>
                <li>Set <strong>Notifications</strong> to <strong>Allow</strong>.</li>
            </ol>
            <button type="button" class="btn btn-primary w-100 justify-content-center review-submit" @click="reload">{!! icon('refresh') !!} I allowed them, continue</button>
        </div>

        <div x-show="isUnsupported" x-cloak>
            <h1>This browser cannot get notifications</h1>
            <p>Use Chrome on a computer or an Android phone to get updates. On an iPhone, the CRM cannot notify you in the browser.</p>
            <button type="button" class="btn btn-outline-secondary w-100 justify-content-center review-submit" @click="skip">Continue without notifications</button>
        </div>

        <div x-show="isFailed" x-cloak>
            <h1>Could not turn them on</h1>
            <p>The browser could not reach its notification service. Check the internet and try again. A private or incognito window cannot get notifications.</p>
            <button type="button" class="btn btn-primary w-100 justify-content-center review-submit" @click="enable" :disabled="busy">{!! icon('refresh') !!} Try again</button>
            <button type="button" class="btn btn-link w-100 mt-2" @click="skip">Continue without notifications on this browser</button>
        </div>

        <form method="POST" action="{{ route('logout') }}" data-no-ajax class="push-gate-out">
            @csrf
            <button type="submit" class="btn btn-link btn-sm">Sign out</button>
        </form>
    </section>
    <p class="review-foot">Developed by Fara IT Fusion Ltd.</p>
</main>
<div class="toasts" id="toasts" aria-live="polite"></div>
<script defer src="{{ asset('assets/app/ui.js') }}?v={{ filemtime(public_path('assets/app/ui.js')) }}"></script>
<script defer src="https://cdn.jsdelivr.net/npm/@alpinejs/csp@3.14.9/dist/cdn.min.js"></script>
</body>
</html>
