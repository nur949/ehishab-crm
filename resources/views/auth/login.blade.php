<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script nonce="{{ $cspNonce ?? '' }}">(function(){var m='system';try{m=localStorage.getItem('crm-theme')||'system'}catch(e){}document.documentElement.setAttribute('data-bs-theme',m==='dark'||(m==='system'&&matchMedia('(prefers-color-scheme: dark)').matches)?'dark':'light')})();</script>
    <meta name="robots" content="noindex, nofollow">
    <title>Sign in | {{ setting('site_name', config('app.name')) }}</title>
    <link rel="icon" type="image/png" href="{{ favicon_url() }}">
    <link rel="apple-touch-icon" href="{{ asset('assets/brand/favicon-192.png') }}">
    <meta name="theme-color" content="#9446cf">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0/dist/css/tabler.min.css">
    <link rel="stylesheet" href="{{ asset('assets/app/app.css') }}?v={{ filemtime(public_path('assets/app/app.css')) }}">
</head>
<body>
<main class="auth-wrap">
    <div class="auth-side">
        <div class="d-flex align-items-center gap-2">
            <img src="{{ logo_dark_url() }}" alt="{{ setting('site_name', config('app.name')) }}" class="auth-logo">
        </div>
        <div>
            <h1>Every eHishab sale and install, in one place.</h1>
            <ul>
                <li>{!! icon('check') !!} Pending installs and the latest sales at a glance</li>
                <li>{!! icon('check') !!} Install dates and which engineer is going</li>
                <li>{!! icon('check') !!} Advance, due and maintenance charge per client</li>
            </ul>
        </div>
        <div class="small opacity-50">Developed by Fara IT Fusion Ltd.</div>
    </div>
    <div class="auth-form">
        <div class="inner">
            <div class="d-lg-none mb-4">
                <img src="{{ logo_url() }}" alt="{{ setting('site_name', config('app.name')) }}" class="auth-logo-sm when-light-img">
                <img src="{{ logo_dark_url() }}" alt="" class="auth-logo-sm when-dark-img">
            </div>
            <h1 class="h2 mb-1">Sign in</h1>
            <p class="text-secondary mb-4">Use the email your administrator set up for you.</p>
            @include('partials.alerts')
            <form method="POST" x-data="ajaxForm" x-on:submit="submit" action="{{ route('login') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="email">Email</label>
                    <input type="email" class="form-control" id="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="password">Password</label>
                    <input type="password" class="form-control" id="password" name="password" autocomplete="current-password" required>
                </div>
                <button class="btn btn-primary w-100 justify-content-center">Sign in</button>
                <p class="text-secondary small mt-3 mb-0">Forgot your password? Ask your administrator to set a new one from Team.</p>
            </form>
        </div>
    </div>
</main>
<div class="toasts" id="toasts" aria-live="polite"></div>
<div class="progress-line" aria-hidden="true"></div>
<script defer src="{{ asset('assets/app/ui.js') }}?v={{ filemtime(public_path('assets/app/ui.js')) }}"></script>
<script defer src="https://cdn.jsdelivr.net/npm/@alpinejs/csp@3.14.9/dist/cdn.min.js"></script>
</body>
</html>
