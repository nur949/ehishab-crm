{{-- Standalone error page: no database calls, so it still renders when the app is down. --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <script nonce="{{ $cspNonce ?? '' }}">try { var m = localStorage.getItem('crm-theme'); if (m === 'dark' || m === 'light') document.documentElement.setAttribute('data-theme', m); } catch (e) {}</script>
    <title>@yield('title') | {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('assets/brand/favicon-64.png') }}">
    <style>
        :root { color-scheme: light dark; --ink: #16191d; --muted: #69717c; --bg: #f5f6f7; --accent: #006937; }
        @media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) { --ink: #e8ebef; --muted: #8d97a3; --bg: #0f1318; --accent: #4ac484; } }
        :root[data-theme="dark"] { --ink: #e8ebef; --muted: #8d97a3; --bg: #0f1318; --accent: #4ac484; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: var(--bg); color: var(--ink); font: 16px/1.55 Inter, "Segoe UI", system-ui, sans-serif; padding: 24px; }
        main { max-width: 32rem; }
        .code { font-size: .85rem; color: var(--muted); letter-spacing: .06em; text-transform: uppercase; margin: 0; }
        h1 { font-size: 1.8rem; line-height: 1.25; margin: .4rem 0 .6rem; }
        p { color: var(--muted); margin: 0 0 1.5rem; }
        a { display: inline-block; background: var(--accent); color: #fff; text-decoration: none; padding: .6rem 1rem; border-radius: 6px; font-weight: 500; }
    </style>
</head>
<body>
<main>
    <img src="{{ asset('assets/brand/favicon-192.png') }}" alt="" width="56" height="56" style="margin-bottom:18px">
    <p class="code">Error @yield('code')</p>
    <h1>@yield('heading')</h1>
    <p>@yield('message')</p>
    <a href="{{ url('/') }}">Back to the dashboard</a>
</main>
</body>
</html>
