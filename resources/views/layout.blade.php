<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('marketplace.name').' — '.config('marketplace.tagline'))</title>
    <meta name="description" content="Discover products from Nigeria and across the world with Veyora Market.">
    <meta name="theme-color" content="#073b2b">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/veyora-market-logo.png') }}">
    @vite(['resources/css/app.css','resources/js/app.js'])
    <style>
.veyora-notification-tools{position:fixed;right:14px;bottom:88px;z-index:70;display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;max-width:min(92vw,390px);padding:8px;border:1px solid #dce3d8;border-radius:12px;background:rgba(250,249,244,.97);box-shadow:0 8px 24px #173e2c18}
.veyora-notification-tools button{min-height:38px;padding:9px 13px;border:1px solid #d8dfd5;border-radius:999px;background:#073b2b;color:#fff;font-size:11px;font-weight:800;cursor:pointer}
.veyora-notification-tools button:disabled{opacity:.75}
.mobile-logout-form{display:inline-flex!important;align-items:center;margin:0}
.mobile-logout-form .mobile-signin{display:inline-flex;align-items:center;justify-content:center;min-height:34px;padding:8px 11px;border:1px solid #cbd8ca;border-radius:999px;background:#e8eee6;color:#073b2b;font-size:10px;font-weight:900;white-space:nowrap}
@media(max-width:767px){.veyora-notification-tools{left:12px;right:12px;bottom:calc(82px + env(safe-area-inset-bottom));justify-content:center;max-width:none}.veyora-notification-tools button{flex:1 1 auto}.mobile-header-actions{gap:10px;min-width:0}}
</style>
    @if(config('onesignal.app_id'))
        <script src="https://cdn.onesignal.com/sdks/web/v16/OneSignalSDK.page.js" defer></script>
        <script>
            window.OneSignalDeferred = window.OneSignalDeferred || [];
            window.OneSignalDeferred.push(async function (OneSignal) {
                await OneSignal.init({
                    appId: @json(config('onesignal.app_id')),
                    serviceWorkerPath: 'OneSignalSDKWorker.js',
                    serviceWorkerParam: { scope: '/' }
                });
                @if(session()->has('supabase.user.id'))
                    await OneSignal.login(@json((string) session('supabase.user.id')));
                @endif
            });
        </script>
    @endif
</head>
<body class="veyora-body min-h-screen antialiased">
@php($role = session('supabase.profile.role'))
<div class="announcement-bar"><div class="announcement-inner"><span><i class="announcement-dot"></i> A world of good finds, in one place</span><a href="https://wa.me/{{ config('marketplace.whatsapp') }}" target="_blank" rel="noopener">Need help? Chat with us <b>↗</b></a></div></div>
<header class="desktop-header">
    <div class="desktop-header-main">
        <a href="{{ route('home') }}" class="brand-link" aria-label="Veyora Market home"><img src="{{ asset('images/veyora-market-logo.png') }}" alt="Veyora Market"></a>
        <form action="{{ route('products.index') }}" method="GET" class="desktop-search"><span class="search-icon">⌕</span><input name="q" value="{{ request('q') }}" placeholder="Search products, categories and finds"><button>Search <span>↗</span></button></form>
        <div class="desktop-actions">
            <a href="{{ route('cart.index') }}" class="header-icon-link" aria-label="Shopping cart"><span class="header-icon">♧</span><span>Cart</span><b>{{ array_sum(array_column(session('cart', []), 'quantity')) }}</b></a>
            @if(session()->has('supabase.user.id'))
                <a href="{{ $role==='admin' ? route('admin.dashboard') : ($role==='supplier' ? route('supplier.dashboard') : route('account')) }}" class="account-link"><span class="account-avatar">{{ strtoupper(substr(session('supabase.profile.full_name') ?: session('supabase.user.email'),0,1)) }}</span><span><small>Welcome back</small><strong>{{ Str::limit(session('supabase.profile.full_name') ?: 'My account', 18) }}</strong></span></a>
                <form method="POST" action="{{ route('logout') }}" class="header-logout-form js-onesignal-logout">@csrf<button type="submit" class="signin-link">Log out</button></form>
            @else
                <a href="{{ route('login') }}" class="signin-link">Sign in</a><a href="{{ route('register') }}" class="join-button">Join Veyora <span>↗</span></a>
            @endif
        </div>
    </div>
    <div class="desktop-nav-row"><nav class="desktop-nav"><a href="{{ route('products.index') }}">Shop all</a><a href="{{ route('products.index',['origin'=>'Nigeria']) }}">Made in Nigeria</a><a href="{{ route('products.index',['origin'=>'international']) }}">Global finds</a><a href="{{ route('products.index') }}#collections">Collections</a></nav><div class="desktop-nav-right">@if(session()->has('supabase') && in_array($role,['supplier','admin']))<a href="{{ route('supplier.dashboard') }}">Supplier hub</a>@endif @if($role==='admin')<a href="{{ route('admin.dashboard') }}">Admin studio</a>@endif <span>SHOP LOCAL. DISCOVER GLOBAL.</span></div></div>
</header>
<header class="mobile-header">
    <div class="mobile-header-top"><a href="{{ route('home') }}" class="mobile-brand"><img src="{{ asset('images/veyora-market-logo.png') }}" alt="Veyora Market"></a><div class="mobile-header-actions"><a href="{{ route('cart.index') }}" class="mobile-cart" aria-label="Cart">♧<b>{{ array_sum(array_column(session('cart', []), 'quantity')) }}</b></a>@if(session()->has('supabase.user.id'))<a class="mobile-profile" href="{{ $role==='admin' ? route('admin.dashboard') : ($role==='supplier' ? route('supplier.dashboard') : route('account')) }}">{{ strtoupper(substr(session('supabase.profile.full_name') ?: session('supabase.user.email'),0,1)) }}</a><form method="POST" action="{{ route('logout') }}" class="mobile-logout-form js-onesignal-logout">@csrf<button type="submit" class="mobile-signin mobile-logout-button">Log out</button></form>@else<a href="{{ route('login') }}" class="mobile-signin">Sign in</a>@endif</div></div>
    <form action="{{ route('products.index') }}" method="GET" class="mobile-search"><span>⌕</span><input name="q" value="{{ request('q') }}" placeholder="What are you looking for?"><button aria-label="Search">↗</button></form>
    <nav class="mobile-quick-links"><a href="{{ route('products.index') }}">Explore all</a><a href="{{ route('products.index',['origin'=>'Nigeria']) }}">Made in Nigeria</a><a href="{{ route('products.index',['origin'=>'international']) }}">Global finds</a></nav>
</header>
<main class="page-shell">
    @if(session('status'))<div class="flash-success"><span>✓</span>{{ session('status') }}</div>@endif
    @if($errors->any())<div class="flash-error"><span>!</span>{{ $errors->first() }}</div>@endif
    @yield('content')
</main>
<footer class="desktop-footer"><div class="footer-main"><div class="footer-brand"><img src="{{ asset('images/veyora-market-logo.png') }}" alt="Veyora Market"><p>Good finds, from closer to home and further afield.</p></div><div><small>EXPLORE</small><a href="{{ route('products.index') }}">Shop all products</a><a href="{{ route('products.index',['origin'=>'Nigeria']) }}">Made in Nigeria</a><a href="{{ route('products.index',['origin'=>'international']) }}">International finds</a></div><div><small>YOUR VEYORA</small><a href="{{ route('account') }}">My account</a><a href="{{ route('cart.index') }}">Shopping cart</a><a href="{{ route('register') }}">Create account</a></div><div><small>WE ARE HERE</small><p>Questions about shopping or an order?</p><a class="footer-whatsapp" href="https://wa.me/{{ config('marketplace.whatsapp') }}" target="_blank" rel="noopener">Talk to our team ↗</a></div></div><div class="footer-bottom"><span>© {{ date('Y') }} {{ config('marketplace.name') }}. All rights reserved.</span><span>{{ config('marketplace.tagline') }}</span></div></footer>
@if(config('onesignal.app_id'))
<div class="veyora-notification-tools" aria-label="Notification preferences">
    <button type="button" id="veyora-install-app" hidden>Install Veyora</button>
    <button type="button" id="veyora-push-optin-launch">Turn on notifications</button>
    @if(session('supabase.user.email'))
    <button type="button" id="veyora-email-optin" data-email="{{ session('supabase.user.email') }}">Subscribe to email updates</button>
    @endif
</div>
@endif
<nav class="mobile-bottom-nav" aria-label="Mobile navigation"><a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'active' : '' }}"><span>⌂</span><small>Home</small></a><a href="{{ route('products.index') }}" class="{{ request()->routeIs('products.*') ? 'active' : '' }}"><span>⌕</span><small>Discover</small></a><a href="{{ route('cart.index') }}" class="{{ request()->routeIs('cart.*') || request()->routeIs('checkout*') ? 'active' : '' }}"><span>♧</span><small>Bag</small></a><a href="{{ session()->has('supabase') ? ($role==='admin' ? route('admin.dashboard') : ($role==='supplier' ? route('supplier.dashboard') : route('account'))) : route('login') }}" class="{{ request()->routeIs('account') || request()->routeIs('supplier.*') || request()->routeIs('admin.*') || request()->routeIs('login') ? 'active' : '' }}"><span>◉</span><small>{{ $role==='admin' ? 'Admin' : ($role==='supplier' ? 'Store' : 'You') }}</small></a></nav>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const button = document.getElementById('veyora-push-optin-launch');
    if (!button) return;
    button.addEventListener('click', function () {
        button.disabled = true;
        button.textContent = 'Opening permission…';
        if (!window.OneSignalDeferred) {
            button.disabled = false;
            button.textContent = 'Try notifications again';
            return;
        }
        window.OneSignalDeferred.push(async function (OneSignal) {
            try {
                await OneSignal.Notifications.requestPermission();
                const permission = window.Notification ? Notification.permission : 'default';
                if (permission === 'granted') {
                    button.textContent = 'Notifications enabled';
                } else if (permission === 'denied') {
                    button.textContent = 'Allow in browser settings';
                } else {
                    button.disabled = false;
                    button.textContent = 'Turn on notifications';
                }
            } catch (error) {
                console.error('Veyora notification permission failed:', error);
                button.disabled = false;
                button.textContent = 'Try notifications again';
            }
        });
    });
});
</script>
</body></html>
